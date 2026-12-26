<?php
/**
 * Visibility\Api (SPEC §8 F9; L5, L6).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Display;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Visibility\Api;
use Performant\WholesalePrices\Visibility\Gate;
use WC_Product_Simple;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * The F5 example: regular 100, sale 85, Wholesale 80, Contractor 78, from 12: 72.
 */
class VisibilityApiTest extends WP_UnitTestCase {

	/**
	 * Product.
	 *
	 * @var WC_Product_Simple
	 */
	private $product;

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		add_role( 'contractor', 'Contractor' );
		update_option( RoleList::OPTION, array( 'wholesale', 'contractor' ) );
		Display::register();
		$this->product = new WC_Product_Simple();
		$this->product->set_name( 'Widget' );
		$this->product->set_status( 'publish' );
		$this->product->set_regular_price( '100' );
		$this->product->set_sale_price( '85' );
		$this->product->save();
		$id = $this->product->get_id();
		Store::save_prices(
			$id,
			array(
				'wholesale'  => '80',
				'contractor' => '78',
			)
		);
		Store::save_breaks(
			$id,
			array(
				'wholesale' => array(
					array(
						'qty'   => 12,
						'price' => '72',
					),
				),
			)
		);
		WC()->initialize_session();
		WC()->initialize_cart();
		WC()->cart->empty_cart();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress's own server and hook.
		$GLOBALS['wp_rest_server'] = new \WP_REST_Server();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress hook.
		do_action( 'rest_api_init', $GLOBALS['wp_rest_server'] );
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		WC()->cart->empty_cart();
		foreach ( array( Gate::MODE_OPTION, RoleList::OPTION ) as $option ) {
			delete_option( $option );
		}
		remove_role( 'wholesale' );
		remove_role( 'contractor' );
		remove_filter( 'rest_request_after_callbacks', array( Api::class, 'store_api_response' ), 9999 );
		remove_action( 'woocommerce_store_api_validate_add_to_cart', array( Api::class, 'validate_add' ), 1 );
		parent::tear_down();
	}

	private function hide( string $mode = 'logged_in' ): void {
		update_option( Gate::MODE_OPTION, $mode );
		Api::register();
	}

	private function login( string $role ): int {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		if ( in_array( $role, array( 'administrator', 'shop_manager' ), true ) ) {
			// The test site may not carry WooCommerce's store capabilities; the REST product routes need them.
			$user = new \WP_User( $id );
			foreach ( array( 'manage_woocommerce', 'read_private_products', 'edit_products', 'edit_others_products', 'publish_products' ) as $cap ) {
				$user->add_cap( $cap );
			}
		}
		wp_set_current_user( $id );
		return $id;
	}

	private function get( string $route, array $params = array() ) {
		$request = new WP_REST_Request( 'GET', $route );
		$request->set_query_params( $params );
		return rest_do_request( $request );
	}

	/**
	 * A response as the client sees it: arrays all the way down.
	 *
	 * @param mixed $response Response.
	 */
	private function data( $response ): array {
		return json_decode( $this->body( $response ), true );
	}

	private function body( $response ): string {
		return (string) wp_json_encode( rest_get_server()->response_to_data( $response, false ) );
	}

	private function assert_no_amounts( string $body ): void {
		foreach ( array( '85', '80', '78', '72' ) as $amount ) {
			$this->assertStringNotContainsString( '"' . $amount, $body );
			$this->assertStringNotContainsString( $amount . '00"', $body );
		}
	}

	public function test_visitor_store_api_reads_carry_no_price() {
		$this->hide();
		$id = $this->product->get_id();
		foreach ( array( "/wc/store/v1/products/$id", '/wc/store/v1/products' ) as $route ) {
			$response = $this->get( $route );
			$this->assertSame( 200, $response->get_status() );
			$this->assert_no_amounts( $this->body( $response ) );
		}
		$data = $this->data( $this->get( "/wc/store/v1/products/$id" ) );
		$this->assertSame( '', $data['prices']['price'] );
		$this->assertNull( $data['prices']['price_range'] );
		$this->assertSame( esc_html( Gate::message() ), $data['price_html'] );
	}

	public function test_store_api_slug_and_unversioned_routes_carry_no_price() {
		foreach ( array( 'logged_in', 'roles' ) as $mode ) {
			$this->hide( $mode );
			$id   = $this->product->get_id();
			$slug = get_post_field( 'post_name', $id );
			foreach ( array( "/wc/store/v1/products/$slug", "/wc/store/products/$id" ) as $route ) {
				$response = $this->get( $route );
				$this->assertSame( 200, $response->get_status(), $route );
				$this->assert_no_amounts( $this->body( $response ) );
				$this->assertSame( '', $this->data( $response )['prices']['price'], $route );
			}
			$list = $this->data( $this->get( '/wc/store/v1/products' ) );
			$this->assertNotEmpty( $list );
			foreach ( $list as $item ) {
				$this->assertSame( '', $item['prices']['price'] );
			}
		}
	}

	public function test_unchosen_customer_add_is_refused_with_denied_text() {
		update_option( Gate::ROLES_OPTION, array( 'wholesale' ) );
		$this->hide( 'roles' );
		$this->login( 'customer' );
		$request = new WP_REST_Request( 'POST', '/wc/store/v1/cart/add-item' );
		$request->set_header( 'Nonce', wp_create_nonce( 'wc_store_api' ) );
		$request->set_body_params(
			array(
				'id'       => $this->product->get_id(),
				'quantity' => 1,
			)
		);
		$response = rest_do_request( $request );
		$this->assertSame( 403, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'perfwhole_log_in_to_buy', $data['code'] );
		$this->assertSame( Gate::message(), $data['message'] );
		$this->assertSame( array(), $this->data( $this->get( '/wc/store/v1/cart' ) )['items'] );
	}

	public function test_variation_read_hides_price_from_unchosen_user_only() {
		update_option( Gate::ROLES_OPTION, array( 'wholesale' ) );
		$this->hide( 'roles' );
		$variable = new \WC_Product_Variable();
		$variable->set_name( 'Shirt' );
		$variable->set_status( 'publish' );
		$variable->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $variable->get_id() );
		$variation->set_regular_price( '100' );
		$variation->set_sale_price( '85' );
		$variation->save();
		$route = '/wc/v3/products/' . $variable->get_id() . '/variations/' . $variation->get_id();

		$user = new \WP_User( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$user->add_cap( 'read_private_products' );
		wp_set_current_user( $user->ID );
		$response = $this->get( $route );
		$this->assertSame( 200, $response->get_status(), $this->body( $response ) );
		$data = $this->data( $response );
		foreach ( array( 'price', 'regular_price', 'sale_price' ) as $key ) {
			$this->assertSame( '', $data[ $key ], $key );
		}

		$this->login( 'administrator' );
		$this->assertSame( '85', (string) $this->data( $this->get( $route ) )['price'] );
	}

	public function test_visitor_collection_data_has_no_price_range() {
		$this->hide();
		$response = $this->get( '/wc/store/v1/products/collection-data', array( 'calculate_price_range' => true ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertNull( $this->data( $response )['price_range'] );
	}

	public function test_administrator_reads_the_rest_price() {
		$this->hide();
		$this->login( 'administrator' );
		$response = $this->get( '/wc/v3/products/' . $this->product->get_id() );
		$this->assertSame( 200, $response->get_status(), $this->body( $response ) );
		$data = $this->data( $response );
		$this->assertSame( '85', (string) $data['price'] );
	}

	public function test_visitor_rest_read_has_no_price() {
		$this->hide();
		$response = rest_ensure_response(
			array(
				'price'         => '85',
				'regular_price' => '100',
				'sale_price'    => '85',
				'price_html'    => 'x',
			)
		);
		$data     = Api::rest_product( $response )->get_data();
		$this->assertSame( array( '', '', '', '' ), array_values( $data ) );
	}

	public function test_visitor_store_api_add_is_refused() {
		$this->hide();
		$request = new WP_REST_Request( 'POST', '/wc/store/v1/cart/add-item' );
		$request->set_header( 'Nonce', wp_create_nonce( 'wc_store_api' ) );
		$request->set_body_params(
			array(
				'id'       => $this->product->get_id(),
				'quantity' => 1,
			)
		);
		$response = rest_do_request( $request );
		$this->assertSame( 403, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'perfwhole_log_in_to_buy', $data['code'] );
		$this->assertSame( 'Log in to buy', $data['message'] );
		$cart = $this->data( $this->get( '/wc/store/v1/cart' ) );
		$this->assertSame( array(), $cart['items'] );
	}

	public function test_dealer_sees_only_their_own_price() {
		$this->login( 'wholesale' );
		$id   = $this->product->get_id();
		$body = $this->body( $this->get( "/wc/store/v1/products/$id" ) );
		$data = $this->data( $this->get( "/wc/store/v1/products/$id" ) );
		$this->assertSame( '8000', $data['prices']['price'] );
		$this->assertStringNotContainsString( '7800', $body );
	}

	public function test_visitor_sees_no_dealer_amount_with_everyone() {
		$body = $this->body( $this->get( '/wc/store/v1/products/' . $this->product->get_id() ) );
		$this->assertStringNotContainsString( '8000', $body );
		$this->assertStringNotContainsString( '7800', $body );
	}

	public function test_shop_manager_sees_our_meta_others_do_not() {
		$this->login( 'shop_manager' );
		$keys = wp_list_pluck( $this->data( $this->get( '/wc/v3/products/' . $this->product->get_id() ) )['meta_data'], 'key' );
		$this->assertContains( '_perfwhole_prices', $keys );

		$this->login( 'customer' );
		$response = rest_ensure_response(
			array(
				'meta_data' => array(
					(object) array( 'key' => '_perfwhole_prices' ),
					(object) array( 'key' => 'color' ),
				),
			)
		);

		$data = Api::rest_product( $response )->get_data();
		$this->assertCount( 1, $data['meta_data'] );
		$this->assertSame( 'color', $data['meta_data'][0]->key );
	}
}
