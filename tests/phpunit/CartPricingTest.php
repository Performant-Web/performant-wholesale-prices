<?php
/**
 * Prices\CartPricing: per-line quantity breaks in the cart, the Store API and the order (SPEC F4, F6).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\CartPricing;
use Performant\WholesalePrices\Prices\Display;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Product_Simple;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * The F5 example: regular 100, sale 85, wholesale 80, from 12: 72.
 */
class CartPricingTest extends WP_UnitTestCase {

	/**
	 * Product.
	 *
	 * @var WC_Product_Simple
	 */
	private $product;

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		Display::register();
		CartPricing::register();
		$this->product = $this->make_product();
		WC()->initialize_session();
		WC()->initialize_cart();
		WC()->cart->empty_cart();
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		WC()->cart->empty_cart();
		delete_option( RoleList::OPTION );
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	/**
	 * Make the example product.
	 */
	private function make_product(): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Widget' );
		$product->set_status( 'publish' );
		$product->set_regular_price( '100' );
		$product->set_sale_price( '85' );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		$this->set_break( $product->get_id(), '72' );
		return $product;
	}

	/**
	 * A break at 12 for the wholesale role.
	 *
	 * @param int    $id    Product id.
	 * @param string $price Break price.
	 */
	private function set_break( int $id, string $price ): void {
		$row = array(
			'qty'   => 12,
			'price' => $price,
		);
		Store::save_breaks( $id, array( 'wholesale' => array( $row ) ) );
	}

	/**
	 * The Store API add-item body.
	 *
	 * @return array<string, int>
	 */
	private function add_args(): array {
		return array(
			'id'       => $this->product->get_id(),
			'quantity' => 12,
		);
	}

	/**
	 * Log in as a wholesale customer.
	 */
	private function dealer(): int {
		$id = self::factory()->user->create( array( 'role' => 'wholesale' ) );
		wp_set_current_user( $id );
		return $id;
	}

	/**
	 * What the cart hash filter makes of a fixed hash for the current viewer.
	 */
	private function hash(): string {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's hook.
		return (string) apply_filters( 'woocommerce_cart_hash', 'abc' );
	}

	/**
	 * Unit prices of the cart lines, in order.
	 *
	 * @return float[]
	 */
	private function unit_prices(): array {
		WC()->cart->calculate_totals();
		$out = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$out[] = (float) $item['data']->get_price();
		}
		return $out;
	}

	public function test_line_is_priced_by_its_own_quantity() {
		$this->dealer();
		WC()->cart->add_to_cart( $this->product->get_id(), 12 );
		$this->assertSame( array( 72.0 ), $this->unit_prices() );
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			WC()->cart->set_quantity( $key, 11 );
		}
		$this->assertSame( array( 80.0 ), $this->unit_prices() );
	}

	public function test_visitor_pays_the_store_price() {
		WC()->cart->add_to_cart( $this->product->get_id(), 12 );
		$this->assertSame( array( 85.0 ), $this->unit_prices() );
	}

	public function test_two_lines_of_six_are_two_lines_of_six() {
		$this->dealer();
		WC()->cart->add_to_cart( $this->product->get_id(), 6, 0, array(), array( 'note' => 'a' ) );
		WC()->cart->add_to_cart( $this->product->get_id(), 6, 0, array(), array( 'note' => 'b' ) );
		$this->assertSame( array( 80.0, 80.0 ), $this->unit_prices() );
	}

	public function test_recalculating_twice_does_not_compound() {
		$this->dealer();
		WC()->cart->add_to_cart( $this->product->get_id(), 12 );
		$this->unit_prices();
		$this->assertSame( array( 72.0 ), $this->unit_prices() );
	}

	public function test_repriced_on_logout_and_login() {
		$id = $this->dealer();
		WC()->cart->add_to_cart( $this->product->get_id(), 12 );
		$this->assertSame( array( 72.0 ), $this->unit_prices() );
		$dealer_hash = $this->hash();

		wp_set_current_user( 0 );
		$this->assertSame( array( 85.0 ), $this->unit_prices() );
		$visitor_hash = $this->hash();
		$this->assertNotSame( $dealer_hash, $visitor_hash );

		wp_set_current_user( $id );
		$this->assertSame( array( 72.0 ), $this->unit_prices() );
	}

	public function test_store_api_cart_line_price() {
		$this->dealer();
		$request = new WP_REST_Request( 'POST', '/wc/store/v1/cart/add-item' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_header( 'Nonce', wp_create_nonce( 'wc_store_api' ) );
		$request->set_body( wp_json_encode( $this->add_args() ) );
		$response = rest_do_request( $request );
		$this->assertSame( 201, $response->get_status() );
		$data = json_decode( wp_json_encode( $response->get_data() ), true );
		$this->assertSame( '7200', $data['items'][0]['prices']['price'] );
	}

	public function test_real_logout_does_not_leave_a_dealer_price_in_the_cart() {
		$this->dealer();
		WC()->cart->add_to_cart( $this->product->get_id(), 12 );
		$this->assertSame( array( 72.0 ), $this->unit_prices() );
		WC()->session->set( 'cart', WC()->cart->get_cart_for_session() );
		WC()->session->save_data();

		wp_logout();
		WC()->session->init();
		WC()->cart->get_cart_from_session();
		// Measured on WooCommerce 11.4.1 (#78): logout empties the cart, so the line is gone, not repriced.
		$this->assertSame( 0, count( WC()->cart->get_cart() ) );
	}

	public function test_dealer_with_an_empty_cart_logs_out_cleanly() {
		$this->dealer();
		$this->assertTrue( WC()->cart->is_empty() );
		WC()->session->set( 'cart', WC()->cart->get_cart_for_session() );
		WC()->session->save_data();
		wc_clear_notices();

		wp_logout();
		WC()->session->init();
		WC()->cart->get_cart_from_session();

		$this->assertSame( 0, count( WC()->cart->get_cart() ) );
		$this->assertEmpty( wc_get_notices() );
	}

	public function test_real_login_prices_a_stored_cart_for_the_dealer() {
		$id = self::factory()->user->create(
			array(
				'role'       => 'wholesale',
				'user_login' => 'dealerlogin',
				'user_pass'  => 'Dealer-pass-1',
			)
		);
		WC()->cart->add_to_cart( $this->product->get_id(), 12 );
		$this->assertSame( array( 85.0 ), $this->unit_prices() );
		WC()->session->set( 'cart', WC()->cart->get_cart_for_session() );
		WC()->session->save_data();

		$user = wp_signon(
			array(
				'user_login'    => 'dealerlogin',
				'user_password' => 'Dealer-pass-1',
			)
		);
		$this->assertSame( $id, $user->ID );
		// wp_signon() sets the cookie; the next request reads it and sets the user.
		wp_set_current_user( $user->ID );
		WC()->session->init();
		WC()->cart->get_cart_from_session();
		$this->assertSame( array( 72.0 ), $this->unit_prices() );
	}

	public function test_variation_line_is_priced_at_its_break() {
		$variable = new \WC_Product_Variable();
		$variable->set_name( 'Shirt' );
		$variable->set_status( 'publish' );
		$variable->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $variable->get_id() );
		$variation->set_regular_price( '100' );
		$variation->set_status( 'publish' );
		$variation->save();
		Store::save_prices( $variation->get_id(), array( 'wholesale' => '80' ) );
		$this->set_break( $variation->get_id(), '72' );
		$this->dealer();
		WC()->cart->add_to_cart( $variable->get_id(), 12, $variation->get_id() );
		$this->assertSame( array( 72.0 ), $this->unit_prices() );
	}

	public function test_order_keeps_the_charged_price() {
		$this->dealer();
		update_option( 'woocommerce_calc_taxes', 'no' );
		WC()->cart->add_to_cart( $this->product->get_id(), 12 );
		WC()->cart->calculate_totals();
		$order = wc_create_order();
		WC()->checkout()->set_data_from_cart( $order );
		$order->save();

		Store::save_prices( $this->product->get_id(), array( 'wholesale' => '60' ) );
		$this->set_break( $this->product->get_id(), '60' );
		$order = wc_get_order( $order->get_id() );
		$items = array_values( $order->get_items() );
		$this->assertEqualsWithDelta( 864.0, (float) $items[0]->get_subtotal(), 0.001 );
	}
}
