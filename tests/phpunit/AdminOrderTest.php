<?php
/**
 * Orders an owner makes in the admin are not re-priced (SPEC F14).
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
 * An administrator who also holds the wholesale role adds the F5 product to an order.
 */
class AdminOrderTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		Display::register();
		$user = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$user->add_role( 'wholesale' );
		wp_set_current_user( $user->ID );
	}

	public function tear_down() {
		unset( $GLOBALS['current_screen'] );
		$_REQUEST = array();
		$_POST    = array();
		unset( $_GET['rest_route'] );
		delete_option( RoleList::OPTION );
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	/**
	 * The F5 example product.
	 */
	private function product(): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_regular_price( '100' );
		$product->set_sale_price( '85' );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		return $product;
	}

	public function test_add_product_in_an_admin_request_uses_the_store_price() {
		$product = $this->product();
		set_current_screen( 'dashboard' );
		$order = wc_create_order();
		$order->add_product( wc_get_product( $product->get_id() ), 1 );
		$order->calculate_totals( false );
		$this->assertEquals( 85, array_values( $order->get_items() )[0]->get_total() );
	}

	/**
	 * The line total of the F5 product added to an order during an admin AJAX action.
	 *
	 * @param string $action The WooCommerce AJAX action name.
	 * @return float
	 */
	private function ajax_line_total( string $action ) {
		$product = $this->product();
		add_filter( 'wp_doing_ajax', '__return_true' );
		set_current_screen( 'dashboard' );
		$_REQUEST['action'] = $action;
		$order              = wc_create_order();
		$order->add_product( wc_get_product( $product->get_id() ), 1 );
		$order->calculate_totals( false );
		remove_filter( 'wp_doing_ajax', '__return_true' );
		return array_values( $order->get_items() )[0]->get_total();
	}

	public function test_add_order_item_ajax_uses_the_store_price() {
		$this->assertEquals( 85, $this->ajax_line_total( 'woocommerce_add_order_item' ) );
	}

	public function test_calc_line_taxes_ajax_uses_the_store_price() {
		$this->assertEquals( 85, $this->ajax_line_total( 'woocommerce_calc_line_taxes' ) );
	}

	public function test_save_order_items_ajax_uses_the_store_price() {
		$this->assertEquals( 85, $this->ajax_line_total( 'woocommerce_save_order_items' ) );
	}

	/**
	 * The view-context price of the F5 product for a REST request to the given route, as the viewer sees it.
	 *
	 * @param string $route The REST route, as in the rest_route query argument.
	 * @return float
	 */
	private function rest_price( string $route ): float {
		if ( ! defined( 'REST_REQUEST' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant, which Display reads.
			define( 'REST_REQUEST', true );
		}
		$product            = $this->product();
		$_GET['rest_route'] = $route;
		$price              = (float) wc_get_product( $product->get_id() )->get_price( 'view' );
		unset( $_GET['rest_route'] );
		return $price;
	}

	public function test_orders_rest_route_uses_the_store_price() {
		$this->assertEquals( 85, $this->rest_price( '/wc/v3/orders/1' ) );
	}

	public function test_other_rest_routes_still_get_the_dealer_price() {
		$this->assertEquals( 80, $this->rest_price( '/wc/store/v1/products' ) );
	}
}
