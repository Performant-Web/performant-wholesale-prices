<?php
/**
 * Lifecycle: booting on a fresh site stores nothing (SPEC §14, F1 criterion 1); uninstall removes what we
 * stored, or keeps it with the box ticked, and never touches the store's prices or the Dealer role.
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Plugin;
use WP_UnitTestCase;

/**
 * Covers that the requirement gate and boot create no role, option or meta, and what uninstall.php removes.
 */
class LifecycleTest extends WP_UnitTestCase {

	/**
	 * Whether Plugin::boot() had already run before this test, so tear_down can put that state back.
	 *
	 * @var bool
	 */
	private $was_booted = false;

	public function setUp(): void {
		parent::setUp();
		$this->was_booted = $this->booted_flag()->getValue( null );
	}

	public function tear_down() {
		remove_role( 'perfwhole_dealer' );
		remove_action( 'admin_notices', array( \Performant\WholesalePrices\Requirements::class, 'render_wc_notice' ) );
		// Later tests in this process must see the boot state they would see without this class.
		$this->booted_flag()->setValue( null, $this->was_booted );
		parent::tear_down();
	}

	public function test_boot_on_a_fresh_site_stores_nothing() {
		$before = $this->fresh_snapshot();
		$this->assert_snapshot_sees_a_write( $before );
		$this->reset_boot();

		Plugin::boot_for( '11.3.0' );

		$this->assertSame( $before, $this->snapshot() );
	}

	public function test_boot_without_woocommerce_stores_nothing() {
		$before = $this->fresh_snapshot();
		$this->assert_snapshot_sees_a_write( $before );
		$this->reset_boot();

		Plugin::boot_for( null );

		$this->assertSame( $before, $this->snapshot() );
	}

	public function test_uninstall_removes_everything_of_ours_and_nothing_else() {
		$product = $this->store_everything( 'no' );

		$this->uninstall();

		$after = $this->snapshot();
		$this->assertSame( array(), $after['options'], 'No perfwhole_ option, setting or transient is left.' );
		$this->assertSame( array(), $after['meta'], 'No _perfwhole_ meta is left.' );
		$this->assertSame( array(), $this->transient_rows(), 'No perfwhole_vp_ transient or timeout is left.' );
		$this->assertSame( '20', get_post_meta( $product, '_regular_price', true ) );
		$this->assertSame( '18', get_post_meta( $product, '_price', true ) );
		$this->assertTrue( wp_roles()->is_role( 'perfwhole_dealer' ), 'The Dealer role is kept: users may hold it.' );
	}

	public function test_uninstall_with_keep_data_removes_only_the_box() {
		$this->store_everything( 'yes' );
		$before = $this->snapshot();
		$rows   = $this->transient_rows();

		$this->uninstall();

		$after = $this->snapshot();
		$this->assertSame( array_values( array_diff( $before['options'], array( 'perfwhole_keep_data' ) ) ), $after['options'] );
		$this->assertSame( $before['meta'], $after['meta'] );
		$this->assertSame( $rows, $this->transient_rows() );
		$this->assertTrue( wp_roles()->is_role( 'perfwhole_dealer' ) );
	}

	public function test_uninstall_on_a_network_follows_each_sites_own_box() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: bin/check runs the suite on a network too.' );
		}
		$other = self::factory()->blog->create();
		switch_to_blog( $other );
		$this->store_everything( 'yes' );
		$other_before = $this->snapshot();
		restore_current_blog();
		$this->store_everything( 'no' );

		$this->uninstall();

		$main = $this->snapshot();
		$this->assertSame( array(), $main['options'], 'The main site, box not ticked: nothing is left.' );
		$this->assertSame( array(), $main['meta'] );
		switch_to_blog( $other );
		$other_after = $this->snapshot();
		restore_current_blog();
		$this->assertSame( array_values( array_diff( $other_before['options'], array( 'perfwhole_keep_data' ) ) ), $other_after['options'], 'The other site, box ticked: only the box goes.' );
		$this->assertSame( $other_before['meta'], $other_after['meta'] );
	}

	/**
	 * Store every kind of data the plugin keeps, on the current site: options, a product's role prices, breaks
	 * and list price, a price-range transient, and the Dealer role.
	 *
	 * @param string $keep The Keep data on uninstall box, yes or no.
	 * @return int The product's ID; its _regular_price is 20 and _price 18.
	 */
	private function store_everything( string $keep ): int {
		if ( ! wp_roles()->is_role( 'perfwhole_dealer' ) ) {
			add_role( 'perfwhole_dealer', 'Dealer', array( 'read' => true ) );
		}
		update_option( 'perfwhole_roles', array( 'perfwhole_dealer' ) );
		update_option( 'perfwhole_visibility', 'roles' );
		update_option( 'perfwhole_visibility_roles', array( 'perfwhole_dealer' ) );
		update_option( 'perfwhole_login_text', 'Log in' );
		update_option( 'perfwhole_denied_text', 'Not for you' );
		update_option( 'perfwhole_dealer_coupons', 'no' );
		update_option( 'perfwhole_keep_data', $keep );
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		update_post_meta( $product, '_regular_price', '20' );
		update_post_meta( $product, '_price', '18' );
		update_post_meta( $product, '_perfwhole_prices', array( 'perfwhole_dealer' => '12' ) );
		update_post_meta( $product, '_perfwhole_breaks', array( 'perfwhole_dealer' => array( array( 10, '10' ) ) ) );
		update_post_meta( $product, '_perfwhole_list_price', '25' );
		set_transient( 'perfwhole_vp_' . $product, array( 'min' => '12' ), DAY_IN_SECONDS );
		$this->assertCount( 2, $this->transient_rows(), 'The transient and its timeout are in the table.' );
		return $product;
	}

	/**
	 * Run uninstall.php as WordPress does when the plugin is deleted.
	 */
	private function uninstall() {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress reads this exact name.
			define( 'WP_UNINSTALL_PLUGIN', 'performant-wholesale-prices-for-woocommerce/performant-wholesale-prices-for-woocommerce.php' );
		}
		include dirname( __DIR__, 2 ) . '/uninstall.php';
	}

	/**
	 * The perfwhole_vp_ transient and timeout rows on the current site.
	 *
	 * @return array
	 */
	private function transient_rows() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name", '%' . $wpdb->esc_like( 'perfwhole_vp_' ) . '%' ) );
	}

	/**
	 * The snapshot before boot, which must hold no perfwhole_ option or meta. Otherwise a write made while the
	 * test bootstrap loads would sit in the baseline and hide from the before-equals-after comparison.
	 *
	 * @return array
	 */
	private function fresh_snapshot() {
		$before = $this->snapshot();
		$this->assertSame( array(), $before['options'], 'A perfwhole_ option exists before boot.' );
		$this->assertSame( array(), $before['meta'], 'A _perfwhole_ meta key exists before boot.' );
		return $before;
	}

	/**
	 * Proves the snapshot would see a stored option, so "before equals after" means nothing was stored.
	 *
	 * @param array $before Snapshot taken before the canary write.
	 */
	private function assert_snapshot_sees_a_write( array $before ) {
		update_option( 'perfwhole_canary', 'yes' );
		$this->assertNotSame( $before, $this->snapshot() );
		delete_option( 'perfwhole_canary' );
	}

	private function reset_boot() {
		$this->booted_flag()->setValue( null, false );
	}

	/**
	 * The static flag that makes Plugin::boot_for() run once.
	 *
	 * @return \ReflectionProperty
	 */
	private function booted_flag() {
		$booted = new \ReflectionProperty( Plugin::class, 'booted' );
		$booted->setAccessible( true );
		return $booted;
	}

	/**
	 * Roles, perfwhole_ options and _perfwhole_ post meta, as sets.
	 *
	 * @return array
	 */
	private function snapshot() {
		global $wpdb;
		// Direct queries on purpose: the test must see every row, not what the options or meta caches hold.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$snapshot = array(
			'roles'   => array_keys( wp_roles()->roles ),
			'options' => $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'perfwhole_' ) . '%' ) ),
			'meta'    => $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_perfwhole_' ) . '%' ) ),
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $snapshot;
	}
}
