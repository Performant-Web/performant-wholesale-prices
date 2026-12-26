<?php
/**
 * A dealer's price is shown with the tax display WooCommerce uses for a regular price (SPEC F5 criterion 3).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Display;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Product_Simple;
use WC_Tax;
use WP_UnitTestCase;

/**
 * Four combinations of prices-include-tax and display-incl/excl, 20% standard rate.
 */
class TaxDisplayTest extends WP_UnitTestCase {

	/**
	 * Tax rate id.
	 *
	 * @var int
	 */
	private $rate_id = 0;

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_default_country', 'GB' );
		$this->rate_id = WC_Tax::_insert_tax_rate(
			array(
				'tax_rate_country' => '',
				'tax_rate'         => '20.0000',
				'tax_rate_name'    => 'VAT',
				'tax_rate_class'   => '',
			)
		);
		Display::register();
	}

	public function tear_down() {
		WC_Tax::_delete_tax_rate( $this->rate_id );
		wp_set_current_user( 0 );
		delete_option( RoleList::OPTION );
		delete_option( 'woocommerce_calc_taxes' );
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	public function combinations(): array {
		return array(
			'incl, shop incl' => array( 'yes', 'incl' ),
			'incl, shop excl' => array( 'yes', 'excl' ),
			'excl, shop incl' => array( 'no', 'incl' ),
			'excl, shop excl' => array( 'no', 'excl' ),
		);
	}

	/**
	 * Same display as a regular price of 80.
	 *
	 * @dataProvider combinations
	 * @param string $includes Prices include tax.
	 * @param string $display  Shop display.
	 */
	public function test_dealer_price_is_displayed_like_a_regular_price( string $includes, string $display ) {
		update_option( 'woocommerce_prices_include_tax', $includes );
		update_option( 'woocommerce_tax_display_shop', $display );

		$reference = new WC_Product_Simple();
		$reference->set_regular_price( '80' );
		$reference->save();
		$expected = wc_get_price_to_display( wc_get_product( $reference->get_id() ) );

		$product = new WC_Product_Simple();
		$product->set_regular_price( '100' );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );

		$this->assertEquals( $expected, wc_get_price_to_display( wc_get_product( $product->get_id() ) ) );
	}
}
