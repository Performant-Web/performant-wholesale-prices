<?php
/**
 * The How prices combine section of the settings screen, and the example it states (SPEC F5, §7).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Admin\Settings;
use Performant\WholesalePrices\Prices\Resolver;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * The screen states the rules and the F5 example; the example's figures come from the resolver, so they cannot drift.
 */
class HowPricesCombineTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		get_role( 'administrator' )->add_cap( 'manage_woocommerce' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		delete_option( RoleList::OPTION );
		get_role( 'administrator' )->remove_cap( 'manage_woocommerce' );
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	/**
	 * The settings screen as HTML.
	 */
	private function screen(): string {
		ob_start();
		Settings::render();
		return (string) ob_get_clean();
	}

	/**
	 * The F5 product: regular 100, the given sale price, Wholesale 80, Wholesale break from 12 at 72.
	 *
	 * @param string $sale       Sale price.
	 * @param string $role_price Wholesale price.
	 */
	private function product( string $sale, string $role_price = '80' ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_regular_price( '100' );
		$product->set_sale_price( $sale );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => $role_price ) );
		Store::save_breaks(
			$product->get_id(),
			array(
				'wholesale' => array(
					array(
						'qty'   => 12,
						'price' => '72',
					),
				),
			)
		);
		return $product;
	}

	public function test_screen_states_the_rules_and_the_example() {
		$html = $this->screen();
		$this->assertStringContainsString( esc_html( 'How prices combine' ), $html );
		$rules = array(
			'A role price replaces the regular price for customers with that role.',
			'If the store\'s sale price is lower, the lower price applies.',
			'From its quantity, a quantity break replaces the role price, per cart line.',
			'A customer is never charged more than the store\'s current price: a role price above it is ignored.',
			'A customer with several dealer roles gets the lowest price.',
			'Coupons apply afterwards.',
			'Example: regular price 100, sale price 85, Wholesale price 80, Wholesale break from 12: 72.',
			'Only simple products and variations get role prices; other product types keep their own prices.',
		);
		foreach ( $rules as $rule ) {
			$this->assertStringContainsString( esc_html( $rule ), $html );
		}
	}

	public function test_screen_shows_the_section_with_no_role_listed() {
		delete_option( RoleList::OPTION );
		$this->assertStringContainsString( esc_html( 'How prices combine' ), $this->screen() );
	}

	public function test_example_table_matches_the_resolver() {
		$html = $this->screen();
		$this->assertStringContainsString( '<table', $html );
		$cases = array(
			// Sale price, role, quantity, expected price per unit, and the table row's figure.
			array( '85', array(), 1, '85' ),
			array( '85', array( 'wholesale' ), 1, '80' ),
			array( '85', array( 'wholesale' ), 12, '72' ),
			array( '70', array( 'wholesale' ), 1, '70' ),
			array( '70', array( 'wholesale' ), 12, '70' ),
		);
		foreach ( $cases as list( $sale, $roles, $qty, $expected ) ) {
			$product = $this->product( $sale );
			$result  = Resolver::resolve( wc_get_product( $product->get_id() ), $roles, $qty );
			$this->assertSame( (float) $expected, (float) $result->price, "sale $sale, qty $qty" );
			$this->assertStringContainsString( '<td>' . esc_html( $expected ) . '</td>', $html );
		}
	}

	public function test_role_price_above_store_price_is_ignored_in_the_example() {
		$product = $this->product( '85', '120' );
		$result  = Resolver::resolve( wc_get_product( $product->get_id() ), array( 'wholesale' ), 1 );
		$this->assertSame( 85.0, (float) $result->price );
		$this->assertStringContainsString( '<td>' . esc_html( '85' ) . '</td>', $this->screen() );
	}
}
