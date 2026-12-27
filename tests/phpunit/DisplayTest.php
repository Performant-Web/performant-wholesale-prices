<?php
/**
 * Prices\Display: dealer prices in the shop and on the product page (SPEC F5, L2, L11).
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
 * The F5 example product, as a visitor, a wholesale customer and a customer of an unlisted role.
 */
class DisplayTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		add_role( 'unlisted', 'Unlisted' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		Display::register();
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		delete_option( RoleList::OPTION );
		remove_role( 'wholesale' );
		remove_role( 'unlisted' );
		parent::tear_down();
	}

	/**
	 * The F5 example: regular 100, sale 85, wholesale 80.
	 *
	 * @return WC_Product_Simple
	 */
	private function product(): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Widget' );
		$product->set_status( 'publish' );
		$product->set_regular_price( '100' );
		$product->set_sale_price( '85' );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		return $product;
	}

	/**
	 * Log in as a user with a role.
	 *
	 * @param string $role Role.
	 */
	private function login( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	public function test_visitor_sees_the_store_price_with_strike_through() {
		$id   = $this->product()->get_id();
		$view = wc_get_product( $id );
		$this->assertEquals( 85, $view->get_price() );
		$this->assertStringContainsString( '<del', $view->get_price_html() );
		$this->assertStringContainsString( '100', $view->get_price_html() );
	}

	public function test_wholesale_customer_sees_one_price() {
		$id = $this->product()->get_id();
		$this->login( 'wholesale' );
		$view = wc_get_product( $id );
		$html = $view->get_price_html();
		$this->assertEquals( 80, $view->get_price() );
		$this->assertStringContainsString( '80', $html );
		$this->assertStringNotContainsString( '100', $html );
		$this->assertStringNotContainsString( '<del', $html );
	}

	public function test_dealer_view_regular_price_is_their_own_price() {
		$id = $this->product()->get_id();
		$this->login( 'wholesale' );
		$view = wc_get_product( $id );
		$this->assertEquals( 80, $view->get_regular_price() );
		$this->assertEquals( 100, $view->get_regular_price( 'edit' ) );
	}

	/**
	 * A simple product with its own sale and Wholesale price.
	 *
	 * @param string $sale      Sale price.
	 * @param string $wholesale Wholesale price.
	 */
	private function sale_product( string $sale, string $wholesale ): int {
		$product = $this->product();
		$product->set_sale_price( $sale );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => $wholesale ) );
		return $product->get_id();
	}

	public function test_dealer_sees_no_strike_through_when_the_store_sale_is_lower() {
		$id = $this->sale_product( '70', '80' );
		$this->login( 'wholesale' );
		$view = wc_get_product( $id );
		$html = $view->get_price_html();
		$this->assertEquals( 70, $view->get_price() );
		$this->assertStringContainsString( '70', $html );
		$this->assertStringNotContainsString( '<del', $html );
		$this->assertStringNotContainsString( '100', $html );
	}

	public function test_dealer_sees_no_strike_through_when_the_cap_applies() {
		$id = $this->sale_product( '85', '120' );
		$this->login( 'wholesale' );
		$view = wc_get_product( $id );
		$html = $view->get_price_html();
		$this->assertEquals( 85, $view->get_price() );
		$this->assertStringNotContainsString( '<del', $html );
		$this->assertStringNotContainsString( '100', $html );
		wp_set_current_user( 0 );
		$this->assertStringContainsString( '<del', wc_get_product( $id )->get_price_html() );
		$this->assertStringContainsString( '100', wc_get_product( $id )->get_price_html() );
	}

	public function test_edit_context_is_untouched() {
		$id = $this->product()->get_id();
		$this->login( 'wholesale' );
		$this->assertEquals( 85, wc_get_product( $id )->get_price( 'edit' ) );
	}

	public function test_cart_priced_products_are_left_alone() {
		$id = $this->product()->get_id();
		$this->login( 'wholesale' );
		$view = wc_get_product( $id );
		Display::skip( $view );
		$this->assertEquals( 85, $view->get_price() );
	}

	/**
	 * Render the shop loop or a search page for the current user.
	 *
	 * @param string $url Relative URL.
	 */
	private function render( string $url ): string {
		$this->go_to( $url );
		WC()->include_template_functions();
		wc_set_loop_prop( 'total', $GLOBALS['wp_query']->found_posts );
		wc_set_loop_prop( 'is_paginated', false );
		ob_start();
		woocommerce_content();
		return (string) ob_get_clean();
	}

	public function test_shop_loop_and_search_show_the_dealer_price_only_to_dealers() {
		$this->product();
		foreach ( array( '/?post_type=product', '/?s=Widget&post_type=product' ) as $url ) {
			$this->login( 'wholesale' );
			$this->assertStringContainsString( '80', $this->render( $url ), $url );
			$this->login( 'unlisted' );
			$this->assertStringNotContainsString( '80', $this->render( $url ), $url );
			wp_set_current_user( 0 );
			$visitor = $this->render( $url );
			$this->assertStringNotContainsString( '80', $visitor, $url );
			$this->assertStringContainsString( '85', $visitor, $url );
		}
	}
}
