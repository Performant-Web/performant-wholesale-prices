<?php
/**
 * Showing a dealer price writes nothing (SPEC Must never 1, L8).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\CartPricing;
use Performant\WholesalePrices\Prices\Display;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Transfer\Importer;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Price meta and the lookup table are the same after rendering as a dealer.
 */
class NoWriteTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		Display::register();
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		delete_option( RoleList::OPTION );
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	/**
	 * Price meta and lookup rows of the given products.
	 *
	 * @param int[] $ids Product ids.
	 */
	private function snapshot( array $ids ): array {
		global $wpdb;
		$out = array();
		foreach ( $ids as $id ) {
			$out[ $id ] = array(
				get_post_meta( $id, '_price', true ),
				get_post_meta( $id, '_regular_price', true ),
				get_post_meta( $id, '_sale_price', true ),
				$wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wc_product_meta_lookup WHERE product_id = %d", $id ), ARRAY_A ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			);
		}
		return $out;
	}

	public function test_rendering_as_a_dealer_changes_no_price_data() {
		$ids = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$product = new WC_Product_Simple();
			$product->set_status( 'publish' );
			$product->set_regular_price( '100' );
			$product->set_sale_price( '85' );
			$product->save();
			Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
			$ids[] = $product->get_id();
		}
		$before = $this->snapshot( $ids );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		foreach ( $ids as $id ) {
			$view = wc_get_product( $id );
			$view->get_price_html();
		}
		$this->go_to( '/?post_type=product' );
		WC()->include_template_functions();
		wc_set_loop_prop( 'total', $GLOBALS['wp_query']->found_posts );
		wc_set_loop_prop( 'is_paginated', false );
		ob_start();
		woocommerce_content();
		ob_end_clean();

		$this->assertSame( $before, $this->snapshot( $ids ) );
	}

	public function test_rendering_a_variable_product_as_a_dealer_changes_no_price_data() {
		$parent = new WC_Product_Variable();
		$parent->set_status( 'publish' );
		$parent->save();
		$ids = array( $parent->get_id() );
		foreach ( array( '100', '90' ) as $regular ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $parent->get_id() );
			$variation->set_regular_price( $regular );
			$variation->set_status( 'publish' );
			$variation->save();
			Store::save_prices( $variation->get_id(), array( 'wholesale' => '80' ) );
			$ids[] = $variation->get_id();
		}
		WC_Product_Variable::sync( $parent->get_id() );
		$before = $this->snapshot( $ids );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		$view = wc_get_product( $parent->get_id() );
		$view->get_price_html();
		$view->get_available_variations();

		$this->assertSame( $before, $this->snapshot( $ids ) );
	}

	public function test_cart_and_order_change_no_price_data() {
		CartPricing::register();
		$product = new WC_Product_Simple();
		$product->set_status( 'publish' );
		$product->set_regular_price( '100' );
		$product->set_sale_price( '85' );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		$before = $this->snapshot( array( $product->get_id() ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		WC()->initialize_session();
		WC()->initialize_cart();
		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $product->get_id(), 3 );
		WC()->cart->calculate_totals();
		$order = wc_create_order();
		WC()->checkout()->set_data_from_cart( $order );
		$order->save();

		$this->assertSame( $before, $this->snapshot( array( $product->get_id() ) ) );
	}

	public function test_importing_role_prices_changes_no_price_data() {
		$product = new WC_Product_Simple();
		$product->set_regular_price( '100' );
		$product->set_sale_price( '85' );
		$product->save();
		$id     = $product->get_id();
		$before = $this->snapshot( array( $id ) );
		$path   = (string) wp_tempnam( 'perfwhole-import' );
		file_put_contents( $path, "product_id,role,price,breaks\n{$id},wholesale,80,12:72;48:65\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$result = Importer::run( $path, false );
		wp_delete_file( $path );

		$this->assertTrue( $result['written'] );
		$this->assertSame( array( 'wholesale' => '80' ), Store::prices( $id ) );
		$this->assertSame( $before, $this->snapshot( array( $id ) ) );
	}
}
