<?php
/**
 * Uninstall removes our options, prices and cached ranges, and keeps them when asked (SPEC §14).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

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
}
