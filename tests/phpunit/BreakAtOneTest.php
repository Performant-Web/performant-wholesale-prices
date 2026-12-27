<?php
/**
 * A quantity break that starts at quantity 1 replaces the role price at every quantity (SPEC F4, F5, §12).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\CartPricing;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Storefront\BreakTable;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Regular 100, Wholesale 80, breaks from 1: 75 and from 12: 72. A second product has only a break from 1: 75.
 */
class BreakAtOneTest extends WP_UnitTestCase {

	/**
	 * Dealer user.
	 *
	 * @var int
	 */
	private $dealer;

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		$this->dealer = self::factory()->user->create( array( 'role' => 'wholesale' ) );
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
	 * Make a published simple product with the given regular price, role price and breaks.
	 *
	 * @param array $breaks Rows of array( 'qty' => int, 'price' => string ).
	 */
	private function product( array $breaks ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Widget' );
		$product->set_status( 'publish' );
		$product->set_regular_price( '100' );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		Store::save_breaks( $product->get_id(), array( 'wholesale' => $breaks ) );
		return $product;
	}

	private function first(): WC_Product_Simple {
		return $this->product(
			array(
				array(
					'qty'   => 1,
					'price' => '75',
				),
				array(
					'qty'   => 12,
					'price' => '72',
				),
			)
		);
	}

	private function second(): WC_Product_Simple {
		return $this->product(
			array(
				array(
					'qty'   => 1,
					'price' => '75',
				),
			)
		);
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

	public function test_break_from_one_prices_the_dealer_at_every_quantity_from_one() {
		$product = $this->first();
		wp_set_current_user( $this->dealer );
		$this->assertSame( '75', perfwhole_get_price( $product, $this->dealer, 1 )['price'] );
		$this->assertSame( '75', perfwhole_get_price( $product, $this->dealer, 11 )['price'] );
		$this->assertSame( '72', perfwhole_get_price( $product, $this->dealer, 12 )['price'] );
	}

	public function test_table_has_one_row_per_starting_quantity() {
		$product = $this->first();
		$this->assertSame(
			array(
				array(
					'from'  => 1,
					'price' => 75.0,
				),
				array(
					'from'  => 12,
					'price' => 72.0,
				),
			),
			BreakTable::rows( $product, array( 'wholesale' ) )
		);
	}

	public function test_a_single_break_from_one_gives_one_row_and_no_table() {
		$product = $this->second();
		$rows    = BreakTable::rows( $product, array( 'wholesale' ) );
		$this->assertCount( 1, $rows );
		$this->assertSame(
			array(
				array(
					'from'  => 1,
					'price' => 75.0,
				),
			),
			$rows
		);
		$this->assertSame( '', BreakTable::render( $product, $rows ) );
		$this->assertSame( '75', perfwhole_get_price( $product, $this->dealer, 1 )['price'] );
	}

	public function test_a_cart_line_of_one_is_priced_at_the_break() {
		$product = $this->second();
		wp_set_current_user( $this->dealer );
		WC()->cart->add_to_cart( $product->get_id(), 1 );
		$this->assertSame( array( 75.0 ), $this->unit_prices() );
	}

	public function test_a_visitor_pays_the_store_price_on_both_products() {
		$first  = $this->first();
		$second = $this->second();
		wp_set_current_user( 0 );
		$this->assertSame( '100', perfwhole_get_price( $first, null, 1 )['price'] );
		$this->assertSame( '100', perfwhole_get_price( $second, null, 1 )['price'] );
	}
}
