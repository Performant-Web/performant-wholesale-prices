<?php
/**
 * Multisite: each site keeps its own activation state, roles, settings, prices and price cache (SPEC §11, §12).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Plugin;
use Performant\WholesalePrices\Prices\Cache;
use Performant\WholesalePrices\Prices\Rules;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Visibility\Gate;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Runs on a network only: the `ms-required` group makes WordPress's suite skip it in the single-site run.
 *
 * @group ms-required
 */
class MultisiteTest extends WP_UnitTestCase {

	/**
	 * The second site, created for each test. The first site is the one the test starts on.
	 *
	 * @var int
	 */
	private $second_site;

	/**
	 * Whether Plugin::boot_for() had already run before this test, so tear_down can put that state back.
	 *
	 * @var bool
	 */
	private $was_booted = false;

	public function set_up() {
		parent::set_up();
		$this->was_booted = $this->booted_flag()->getValue( null );
		// The single-site run calls this file directly, so the group alone does not skip it there.
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a network: the multisite PHPUnit run (WP_MULTISITE=1) runs it.' );
		}
		$this->second_site = self::factory()->blog->create();
		// WooCommerce's tables exist only on the main site until its installer runs here, as the bootstrap does.
		$this->on_second_site(
			function () {
				if ( class_exists( 'WC_Install' ) ) {
					\WC_Install::install();
				}
			}
		);
	}

	public function tear_down() {
		$this->booted_flag()->setValue( null, $this->was_booted );
		restore_current_blog();
		parent::tear_down();
	}

	public function test_network_activation_stores_nothing_on_a_second_site() {
		$this->on_second_site(
			function () {
				$before = $this->snapshot();
				$this->assertSame( array(), $before['options'] );
				$this->assertFalse( wp_roles()->is_role( RoleList::DEALER_ROLE ) );

				$this->booted_flag()->setValue( null, false );
				Plugin::boot_for( '11.3.0' );

				$this->assertSame( $before, $this->snapshot() );
				$this->assertFalse( wp_roles()->is_role( RoleList::DEALER_ROLE ) );
			}
		);
	}

	public function test_roles_and_settings_are_per_site() {
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		update_option( Gate::MODE_OPTION, 'logged_in' );

		$this->on_second_site(
			function () {
				add_role( 'wholesale', 'Wholesale' );
				$this->assertSame( array(), RoleList::listed() );
				$this->assertSame( 'everyone', Gate::mode() );
				$this->assertTrue( Gate::can_see_prices( 0 ) );
			}
		);

		$this->assertSame( array( 'wholesale' ), RoleList::listed() );
		$this->assertSame( 'logged_in', Gate::mode() );
	}

	public function test_the_same_user_gets_each_sites_own_price() {
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		$user      = self::factory()->user->create( array( 'role' => 'wholesale' ) );
		$wholesale = $this->product( '100', '80' );
		$on_second = $this->on_second_site(
			function () use ( $user ) {
				add_user_to_blog( get_current_blog_id(), $user, 'customer' );
				return $this->product( '100', null );
			}
		);

		$this->assertSame( '80', perfwhole_get_price( $wholesale, $user )['price'] );
		$this->on_second_site(
			function () use ( $user, $on_second ) {
				$this->assertSame( array(), RoleList::user_roles( $user ) );
				$this->assertSame( '100', perfwhole_get_price( $on_second, $user )['price'] );
			}
		);
	}

	public function test_the_dealer_role_button_creates_the_role_on_one_site_only() {
		$this->assertTrue( RoleList::add_dealer_role() );
		$this->assertTrue( wp_roles()->is_role( RoleList::DEALER_ROLE ) );

		$this->on_second_site(
			function () {
				$this->assertFalse( wp_roles()->is_role( RoleList::DEALER_ROLE ) );
				$this->assertSame( array(), RoleList::listed() );
			}
		);
	}

	public function test_a_variable_price_range_stored_on_one_site_is_not_read_on_another() {
		add_role( 'wholesale', 'Wholesale' );
		$first_id = $this->product( '100', '80' );
		Cache::range( wc_get_product( $first_id ), array( 'wholesale' ), fn() => array( 'min' => '80' ) );
		$this->assertIsArray( get_transient( 'perfwhole_vp_' . $first_id ), 'The range was not stored on the first site.' );

		$this->on_second_site(
			function () use ( $first_id ) {
				$this->assertFalse( get_transient( 'perfwhole_vp_' . $first_id ) );
				$computed = 0;
				$range    = Cache::range(
					wc_get_product( $this->product( '100', null ) ),
					array( 'wholesale' ),
					function () use ( &$computed ) {
						++$computed;
						return array( 'min' => '100' );
					}
				);
				$this->assertSame( 1, $computed );
				$this->assertSame( '100', $range['min'] );
			}
		);
	}

	public function test_uninstall_removes_percent_rules_on_each_site_by_its_own_box() {
		$first_category = $this->percent_data();
		$second         = $this->on_second_site(
			function () {
				update_option( 'perfwhole_keep_data', 'yes' );
				return $this->percent_data();
			}
		);

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- the constant WordPress defines for uninstall.php.
			define( 'WP_UNINSTALL_PLUGIN', 'performant-wholesale-prices-for-woocommerce/performant-wholesale-prices-for-woocommerce.php' );
		}
		include dirname( __DIR__, 2 ) . '/uninstall.php';
		wp_cache_flush();

		$this->assertFalse( get_option( Rules::OPTION_GLOBAL ), 'The first site had the box off.' );
		$this->assertSame( '', get_term_meta( $first_category, Rules::META_CATEGORY, true ) );
		$this->assertFalse( get_transient( 'perfwhole_import_1' ) );
		$this->on_second_site(
			function () use ( $second ) {
				$this->assertSame( array( 'wholesale' => '10' ), get_option( Rules::OPTION_GLOBAL ), 'The second site ticked the box.' );
				$this->assertSame( array( 'wholesale' => '15' ), get_term_meta( $second, Rules::META_CATEGORY, true ) );
				$this->assertIsArray( get_transient( 'perfwhole_import_1' ) );
			}
		);
	}

	/**
	 * A global percent, a category percent and an import transient on the current site.
	 *
	 * @return int The category's term id.
	 */
	private function percent_data(): int {
		$category = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		Rules::save_global( array( 'wholesale' => '10' ) );
		Rules::save_category( $category, array( 'wholesale' => '15' ) );
		set_transient( 'perfwhole_import_1', array( 'rows' => array() ), HOUR_IN_SECONDS );
		return $category;
	}

	/**
	 * Run a callback on the second site and come back to the first.
	 *
	 * @param callable $callback Work to run on the second site.
	 * @return mixed What the callback returned.
	 */
	private function on_second_site( callable $callback ) {
		switch_to_blog( $this->second_site );
		try {
			return $callback();
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * A simple product on the current site, with a wholesale price when one is given.
	 *
	 * @param string      $regular   Regular price.
	 * @param string|null $wholesale Role price for the wholesale role, or null for none.
	 * @return int Product id.
	 */
	private function product( string $regular, ?string $wholesale ): int {
		$product = new WC_Product_Simple();
		$product->set_status( 'publish' );
		$product->set_regular_price( $regular );
		$product->save();
		if ( null !== $wholesale ) {
			Store::save_prices( $product->get_id(), array( 'wholesale' => $wholesale ) );
		}
		return $product->get_id();
	}

	/**
	 * The boot flag, the same reflection LifecycleTest uses.
	 *
	 * @return \ReflectionProperty
	 */
	private function booted_flag() {
		$booted = new \ReflectionProperty( Plugin::class, 'booted' );
		$booted->setAccessible( true );
		return $booted;
	}

	/**
	 * Roles and perfwhole_ options of the current site.
	 *
	 * @return array
	 */
	private function snapshot() {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return array(
			'roles'   => array_keys( wp_roles()->roles ),
			'options' => $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'perfwhole_' ) . '%' ) ),
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}
