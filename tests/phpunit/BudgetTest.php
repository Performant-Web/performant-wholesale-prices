<?php
/**
 * Query budget of a shop page (SPEC §10 rows 2 and 3).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Display;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * 24 simple products on the shop page.
 */
class BudgetTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		for ( $i = 0; $i < 24; $i++ ) {
			$product = new WC_Product_Simple();
			$product->set_status( 'publish' );
			$product->set_regular_price( '100' );
			$product->save();
			Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		}
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		Display::register();
		delete_option( RoleList::OPTION );
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	/**
	 * Queries used to render the shop page with a cold cache.
	 */
	private function shop_queries(): int {
		global $wpdb;
		wp_cache_flush();
		$before = $wpdb->num_queries;
		$this->go_to( '/?post_type=product' );
		WC()->include_template_functions();
		wc_set_loop_prop( 'total', $GLOBALS['wp_query']->found_posts );
		wc_set_loop_prop( 'is_paginated', false );
		ob_start();
		woocommerce_content();
		ob_end_clean();
		return $wpdb->num_queries - $before;
	}

	/**
	 * Take our hooks off.
	 */
	private function unhook(): void {
		foreach ( array( 'woocommerce_product_get_price', 'woocommerce_product_variation_get_price', 'woocommerce_product_get_sale_price', 'woocommerce_product_variation_get_sale_price', 'woocommerce_product_is_on_sale' ) as $hook ) {
			remove_all_filters( $hook, 10 );
		}
	}

	public function test_visitor_adds_no_queries() {
		Display::register();
		$with = $this->shop_queries();
		$this->unhook();
		$without = $this->shop_queries();
		$this->assertSame( $without, $with );
	}

	public function test_dealer_adds_at_most_two_queries() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		$this->unhook();
		$without = $this->shop_queries();
		Display::register();
		$with = $this->shop_queries();
		$this->assertLessThanOrEqual( $without + 2, $with );
	}
}
