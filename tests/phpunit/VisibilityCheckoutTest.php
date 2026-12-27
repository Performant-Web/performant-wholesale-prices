<?php
/**
 * A visitor's Store API checkout when prices are hidden (SPEC §8 F9 criteria 2 and 3; §13).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Visibility\Api;
use Performant\WholesalePrices\Visibility\Gate;
use Performant\WholesalePrices\Visibility\Storefront;
use WC_Product_Simple;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * A cart filled before the setting changed must not be checked out by a visitor.
 */
class VisibilityCheckoutTest extends WP_UnitTestCase {

	/**
	 * Product that a visitor may no longer buy.
	 *
	 * @var WC_Product_Simple
	 */
	private $product;

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		foreach ( array( Gate::MODE_OPTION, Gate::ROLES_OPTION, Gate::LOGIN_OPTION, Gate::DENIED_OPTION ) as $o ) {
			delete_option( $o );
		}
		update_option( Gate::MODE_OPTION, 'everyone' );
		Gate::register();
		wc_clear_notices();

		$this->product = new WC_Product_Simple();
		$this->product->set_status( 'publish' );
		$this->product->set_regular_price( '100' );
		$this->product->save();

		WC()->initialize_session();
		WC()->initialize_cart();
		WC()->cart->empty_cart();
		add_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
	}

	public function tear_down() {
		remove_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
		foreach ( array( 'woocommerce_get_price_html', 'woocommerce_is_purchasable', 'woocommerce_variation_is_purchasable', 'woocommerce_loop_add_to_cart_link', 'woocommerce_add_to_cart_validation', 'woocommerce_available_variation', 'perfwhole_break_table_roles', 'woocommerce_login_form_end' ) as $hook ) {
			remove_all_filters( $hook, 9999 );
		}
		remove_all_actions( 'woocommerce_store_api_validate_add_to_cart' );
		remove_all_filters( 'rest_request_after_callbacks', 9999 );
		remove_all_filters( 'rest_request_before_callbacks', 9999 );
		wp_set_current_user( 0 );
		WC()->cart->empty_cart();
		wc_clear_notices();
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	/**
	 * A cart with the product, filled while everyone could see prices, then the setting changed to logged-in customers.
	 */
	private function cart_filled_before_the_setting_changed(): void {
		WC()->cart->add_to_cart( $this->product->get_id() );
		$this->assertFalse( WC()->cart->is_empty() );
		update_option( Gate::MODE_OPTION, 'logged_in' );
		Storefront::register();
		Api::register();
		wp_set_current_user( 0 );
	}

	/**
	 * POST the Store API checkout as a visitor would.
	 *
	 * @return \WP_REST_Response
	 */
	private function checkout() {
		$address = array(
			'first_name' => 'Ada',
			'last_name'  => 'Visitor',
			'address_1'  => '1 Example Street',
			'city'       => 'Springfield',
			'postcode'   => '12345',
			'country'    => 'US',
			'state'      => 'CA',
			'email'      => 'visitor@example.com',
		);
		$request = new WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'billing_address'  => $address,
					'shipping_address' => $address,
					'payment_method'   => 'cod',
				)
			)
		);
		return rest_do_request( $request );
	}

	/**
	 * Order ids in the store, for counting what a checkout created.
	 *
	 * @return int[]
	 */
	private function order_ids(): array {
		return wc_get_orders(
			array(
				'limit'  => -1,
				'return' => 'ids',
			)
		);
	}

	public function test_visitor_checkout_of_a_hidden_product_is_refused_and_creates_no_order() {
		$this->cart_filled_before_the_setting_changed();
		$orders_before = count( $this->order_ids() );

		$response = $this->checkout();

		$this->assertGreaterThanOrEqual( 400, $response->get_status() );
		$this->assertLessThanOrEqual( 499, $response->get_status() );
		$this->assertCount( $orders_before, $this->order_ids() );
		$this->assertSame( 0, WC()->cart->get_cart_contents_count() );
	}

	public function test_everyone_setting_keeps_the_product_in_the_cart_after_the_same_load() {
		WC()->cart->add_to_cart( $this->product->get_id() );
		update_option( Gate::MODE_OPTION, 'everyone' );
		wp_set_current_user( 0 );

		WC()->cart->calculate_totals();

		$this->assertSame( 1, WC()->cart->get_cart_contents_count() );
	}
}
