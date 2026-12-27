<?php
/**
 * A dealer's cart line outside the base country is taxed by WooCommerce exactly as a regular price (SPEC F5, criterion 4).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\CartPricing;
use Performant\WholesalePrices\Prices\Display;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Product_Simple;
use WC_Tax;
use WP_UnitTestCase;

/**
 * Cart A: a dealer buys P (regular 100, wholesale 80). Cart B: a non-dealer buys C (regular 80).
 * Both in France, where the rate is 10% against the 20% base rate. The line amounts must match.
 */
class CartTaxTest extends WP_UnitTestCase {

	/**
	 * Tax rate ids to remove.
	 *
	 * @var int[]
	 */
	private $rate_ids = array();

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_default_country', 'GB' );
		update_option( 'woocommerce_tax_based_on', 'shipping' );
		$this->rate_ids[] = WC_Tax::_insert_tax_rate(
			array(
				'tax_rate_country' => 'GB',
				'tax_rate'         => '20.0000',
				'tax_rate_name'    => 'VAT',
				'tax_rate_class'   => '',
			)
		);
		$this->rate_ids[] = WC_Tax::_insert_tax_rate(
			array(
				'tax_rate_country' => 'FR',
				'tax_rate'         => '10.0000',
				'tax_rate_name'    => 'TVA',
				'tax_rate_class'   => '',
			)
		);
		Display::register();
		CartPricing::register();
		WC()->initialize_session();
		WC()->initialize_cart();
		WC()->cart->empty_cart();
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		WC()->cart->empty_cart();
		foreach ( $this->rate_ids as $rate_id ) {
			WC_Tax::_delete_tax_rate( $rate_id );
		}
		delete_option( RoleList::OPTION );
		delete_option( 'woocommerce_calc_taxes' );
		delete_option( 'woocommerce_tax_based_on' );
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	/**
	 * Prices entered with tax (yes) and without (no).
	 */
	public function includes_tax(): array {
		return array(
			'prices include tax' => array( 'yes' ),
			'prices exclude tax' => array( 'no' ),
		);
	}

	/**
	 * A product with a regular price, and optionally a wholesale price.
	 *
	 * @param string $regular   Regular price.
	 * @param string $wholesale Wholesale price, or '' for none.
	 */
	private function make_product( string $regular, string $wholesale ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Widget ' . $regular );
		$product->set_status( 'publish' );
		$product->set_regular_price( $regular );
		$product->save();
		if ( '' !== $wholesale ) {
			Store::save_prices( $product->get_id(), array( 'wholesale' => $wholesale ) );
		}
		return $product;
	}

	/**
	 * Put one product in the cart for the current user in France and return the line's amounts.
	 *
	 * @param int $product_id Product id.
	 * @return array<string, float>
	 */
	private function line_amounts( int $product_id ): array {
		WC()->cart->empty_cart();
		WC()->customer->set_billing_country( 'FR' );
		WC()->customer->set_shipping_country( 'FR' );
		WC()->cart->add_to_cart( $product_id, 1 );
		WC()->cart->calculate_totals();
		$items = array_values( WC()->cart->get_cart() );
		return array(
			'subtotal'     => (float) $items[0]['line_subtotal'],
			'subtotal_tax' => (float) $items[0]['line_subtotal_tax'],
			'total'        => (float) $items[0]['line_total'],
			'tax'          => (float) $items[0]['line_tax'],
		);
	}

	/**
	 * Run for each price entry mode.
	 *
	 * @dataProvider includes_tax
	 * @param string $includes Prices include tax.
	 */
	public function test_dealer_line_outside_base_country_is_taxed_like_a_regular_price( string $includes ) {
		update_option( 'woocommerce_prices_include_tax', $includes );

		$dealer_product = $this->make_product( '100', '80' );
		$control        = $this->make_product( '80', '' );

		$id     = $dealer_product->get_id();
		$before = array( get_post_meta( $id, '_price', true ), get_post_meta( $id, '_regular_price', true ) );

		$dealer = self::factory()->user->create( array( 'role' => 'wholesale' ) );
		wp_set_current_user( $dealer );
		$dealer_line = $this->line_amounts( $id );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$control_line = $this->line_amounts( $control->get_id() );

		foreach ( array( 'subtotal', 'subtotal_tax', 'total', 'tax' ) as $key ) {
			$this->assertEqualsWithDelta( $control_line[ $key ], $dealer_line[ $key ], 0.005, "Line $key" );
		}
		$this->assertNotEqualsWithDelta( 0.2 * $dealer_line['total'], $dealer_line['tax'], 0.005, 'The base rate must not apply in France.' );
		$this->assertSame(
			$before,
			array( get_post_meta( $id, '_price', true ), get_post_meta( $id, '_regular_price', true ) ),
			'Stored prices are unchanged by the cart.'
		);
	}
}
