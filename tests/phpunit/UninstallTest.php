<?php
/**
 * Uninstall removes our options, prices and cached ranges, and keeps them when asked (SPEC §14).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Rules;
use Performant\WholesalePrices\Prices\Store;
use WP_UnitTestCase;

/**
 * Runs uninstall.php against a site that holds data of ours.
 */
class UninstallTest extends WP_UnitTestCase {

	/**
	 * Put data of every kind in the site and return the product that holds the meta.
	 */
	private function store_data(): int {
		update_option( 'perfwhole_roles', array( 'wholesaler' ) );
		update_option( 'perfwhole_visibility', 'logged_in' );
		update_option( 'perfwhole_dealer_coupons', 'no' );
		set_transient( 'perfwhole_vp_1', array( 'x' ), HOUR_IN_SECONDS );
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		update_post_meta( $product, Store::META_PRICES, array( 'wholesaler' => '8.00' ) );
		update_post_meta( $product, Store::META_BREAKS, array( 'wholesaler' => array( array( 12, '7.00' ) ) ) );
		update_post_meta( $product, Store::META_LIST_PRICE, '10.00' );
		return $product;
	}

	/**
	 * Put the v0.3 percent rules and an import transient in the site; return the category that holds a percent.
	 */
	private function store_percent_data(): int {
		$category = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		Rules::save_global( array( 'wholesaler' => '10' ) );
		Rules::save_category( $category, array( 'wholesaler' => '15' ) );
		set_transient( 'perfwhole_import_1', array( 'rows' => array() ), HOUR_IN_SECONDS );
		return $category;
	}

	/**
	 * Run uninstall.php as WordPress does.
	 */
	private function uninstall(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- the constant WordPress defines for uninstall.php.
			define( 'WP_UNINSTALL_PLUGIN', 'performant-wholesale-prices-for-woocommerce/performant-wholesale-prices-for-woocommerce.php' );
		}
		include dirname( __DIR__, 2 ) . '/uninstall.php';
		// Uninstall is a request of its own: what the next request reads comes from the database.
		wp_cache_flush();
	}

	public function test_uninstall_removes_options_prices_and_cached_ranges() {
		$product = $this->store_data();

		$this->uninstall();

		$this->assertFalse( get_option( 'perfwhole_roles' ) );
		$this->assertFalse( get_option( 'perfwhole_visibility' ) );
		$this->assertFalse( get_option( 'perfwhole_dealer_coupons' ) );
		$this->assertFalse( get_transient( 'perfwhole_vp_1' ) );
		foreach ( array( Store::META_PRICES, Store::META_BREAKS, Store::META_LIST_PRICE ) as $key ) {
			$this->assertSame( '', get_post_meta( $product, $key, true ), $key );
		}
		$this->assertNotNull( get_post( $product ), 'The product itself is never touched.' );
	}

	public function test_uninstall_keeps_everything_when_keep_data_is_ticked() {
		$product = $this->store_data();
		update_option( 'perfwhole_keep_data', 'yes' );

		$this->uninstall();

		$this->assertSame( array( 'wholesaler' ), get_option( 'perfwhole_roles' ) );
		$this->assertSame( 'logged_in', get_option( 'perfwhole_visibility' ) );
		$this->assertSame( '10.00', get_post_meta( $product, Store::META_LIST_PRICE, true ) );
	}

	public function test_uninstall_removes_the_percent_rules_and_the_import_transient() {
		$category = $this->store_percent_data();

		$this->uninstall();

		$this->assertFalse( get_option( Rules::OPTION_GLOBAL ) );
		$this->assertFalse( get_option( Rules::OPTION_CATEGORIES ) );
		$this->assertSame( '', get_term_meta( $category, Rules::META_CATEGORY, true ) );
		$this->assertFalse( get_transient( 'perfwhole_import_1' ) );
		$this->assertSame( array(), $this->import_rows(), 'No import transient or timeout row is left.' );
		$this->assertInstanceOf( \WP_Term::class, get_term( $category, 'product_cat' ), 'The category itself is never touched.' );
	}

	public function test_uninstall_keeps_the_percent_rules_when_keep_data_is_ticked() {
		$category = $this->store_percent_data();
		update_option( 'perfwhole_keep_data', 'yes' );

		$this->uninstall();

		$this->assertSame( array( 'wholesaler' => '10' ), get_option( Rules::OPTION_GLOBAL ) );
		$this->assertSame( array( $category ), get_option( Rules::OPTION_CATEGORIES ) );
		$this->assertSame( array( 'wholesaler' => '15' ), get_term_meta( $category, Rules::META_CATEGORY, true ) );
		$this->assertIsArray( get_transient( 'perfwhole_import_1' ) );
	}

	/**
	 * The perfwhole_import_ transient and timeout rows on the current site.
	 *
	 * @return string[]
	 */
	private function import_rows(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reads the rows uninstall deletes with SQL.
		return $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", '%' . $wpdb->esc_like( 'perfwhole_import_' ) . '%' ) );
	}
}
