<?php
/**
 * The mini-cart shows a dealer's break price for the line's quantity, as the cart does (SPEC F6, §9 L4, #117).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\CartPricing;
use Performant\WholesalePrices\Prices\Display;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Regular 100, sale 85, wholesale 80, from 12: 72. A fresh request loads the cart from the session
 * before the mini-cart renders, so the line's product objects are new and not yet priced.
 */
class MiniCartPricingTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		Display::register();
		CartPricing::register();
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
	 * A product with a wholesale price of 80 and a break at 12 of 72.
	 */
	private function make_product(): int {
		$product = new WC_Product_Simple();
		$product->set_name( 'Widget' );
		$product->set_status( 'publish' );
		$product->set_regular_price( '100' );
		$product->set_sale_price( '85' );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		$row = array(
			'qty'   => 12,
			'price' => '72',
		);
		Store::save_breaks( $product->get_id(), array( 'wholesale' => array( $row ) ) );
		return $product->get_id();
	}

	/**
	 * The mini-cart as WooCommerce renders it for the fragments, after the cart is loaded from the session.
	 */
	private function mini_cart_html(): string {
		WC()->cart->get_cart_from_session();
		ob_start();
		woocommerce_mini_cart();
		return (string) ob_get_clean();
	}

	public function test_mini_cart_shows_the_break_price_for_the_line_quantity() {
		$id = $this->make_product();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		WC()->cart->add_to_cart( $id, 12 );
		$html = $this->mini_cart_html();
		$this->assertStringContainsString( '12 &times;', $html );
		$this->assertStringContainsString( '72.00', $html );
		$this->assertStringNotContainsString( '80.00', $html );
	}
}
