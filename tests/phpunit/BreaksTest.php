<?php
/**
 * Storefront\BreakTable: the rows, who sees them and the variation data (SPEC F4, F5, L2, L3).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Storefront\BreakTable;
use WC_Product_Attribute;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Regular 100, Wholesale 80, breaks 12 → 72 and 48 → 65.
 */
class BreaksTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_dequeue_script( 'perfwhole-break-table' );
		add_role( 'wholesale', 'Wholesale' );
		add_role( 'contractor', 'Contractor' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		BreakTable::register();
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		delete_option( RoleList::OPTION );
		remove_role( 'wholesale' );
		remove_role( 'contractor' );
		remove_filter( 'woocommerce_available_variation', array( BreakTable::class, 'add_variation_table' ), 10 );
		remove_action( 'woocommerce_before_add_to_cart_form', array( BreakTable::class, 'print_table' ) );
		parent::tear_down();
	}

	/**
	 * Rows as stored.
	 *
	 * @param array $pairs Quantity => price.
	 */
	private static function rows( array $pairs ): array {
		$out = array();
		foreach ( $pairs as $qty => $price ) {
			$out[] = array(
				'qty'   => $qty,
				'price' => $price,
			);
		}
		return $out;
	}

	private function simple(): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_status( 'publish' );
		$product->set_regular_price( '100' );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		$breaks = self::rows(
			array(
				12 => '72',
				48 => '65',
			)
		);
		Store::save_breaks( $product->get_id(), array( 'wholesale' => $breaks ) );
		return $product;
	}

	/**
	 * Make this the product of the page, as the product template does.
	 *
	 * @param WC_Product_Simple $product Product.
	 */
	private function show( $product ): void {
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
	}

	private function login( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	public function test_rows_for_a_wholesale_customer() {
		$product = $this->simple();
		$this->assertSame(
			array(
				array(
					'from'  => 1,
					'price' => 80.0,
				),
				array(
					'from'  => 12,
					'price' => 72.0,
				),
				array(
					'from'  => 48,
					'price' => 65.0,
				),
			),
			BreakTable::rows( $product, array( 'wholesale' ) )
		);
	}

	public function test_a_break_that_saves_nothing_is_dropped() {
		$product = $this->simple();
		$product->set_sale_price( '70' );
		$product->save();
		$this->assertSame(
			array(
				array(
					'from'  => 1,
					'price' => 70.0,
				),
				array(
					'from'  => 48,
					'price' => 65.0,
				),
			),
			BreakTable::rows( $product, array( 'wholesale' ) )
		);
	}

	public function test_two_roles_show_the_lowest_price_at_each_quantity() {
		add_role( 'extra', 'Extra' );
		$product = $this->simple();
		Store::save_breaks( $product->get_id(), array( 'extra' => self::rows( array( 12 => '70' ) ) ) );
		$rows = BreakTable::rows( $product, array( 'wholesale', 'extra' ) );
		remove_role( 'extra' );
		$this->assertSame( 70.0, $rows[1]['price'] );
		$this->assertSame( 12, $rows[1]['from'] );
	}

	public function test_visitor_and_other_role_get_no_table() {
		$product = $this->simple();
		$this->show( $product );
		ob_start();
		BreakTable::print_table();
		$this->assertSame( '', ob_get_clean() );
		$this->login( 'contractor' );
		ob_start();
		BreakTable::print_table();
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_dealer_gets_the_table_on_a_simple_product() {
		$product = $this->simple();
		$this->show( $product );
		$this->login( 'wholesale' );
		ob_start();
		BreakTable::print_table();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'perfwhole-breaks', $html );
		$this->assertStringContainsString( 'Buy more, pay less', $html );
		$this->assertStringContainsString( 'From 12', $html );
		$this->assertFalse( wp_script_is( 'perfwhole-break-table', 'enqueued' ) );
	}

	/**
	 * Variable product: A has its own breaks, B has a blank field and inherits the parent's.
	 *
	 * @return array{0: WC_Product_Variable, 1: int[]}
	 */
	private function variable(): array {
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'a', 'b' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new WC_Product_Variable();
		$parent->set_status( 'publish' );
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		Store::save_breaks( $parent->get_id(), array( 'wholesale' => self::rows( array( 12 => '72' ) ) ) );
		$ids = array();
		foreach ( array( 'a', 'b' ) as $size ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $parent->get_id() );
			$variation->set_attributes( array( 'size' => $size ) );
			$variation->set_regular_price( '100' );
			$variation->set_status( 'publish' );
			$variation->save();
			$ids[] = $variation->get_id();
		}
		Store::save_breaks( $ids[0], array( 'wholesale' => self::rows( array( 6 => '90' ) ) ) );
		WC_Product_Variable::sync( $parent->get_id() );
		return array( wc_get_product( $parent->get_id() ), $ids );
	}

	public function test_variation_data_follows_the_role() {
		list( $parent ) = $this->variable();
		$this->login( 'contractor' );
		foreach ( $parent->get_available_variations() as $data ) {
			$this->assertArrayNotHasKey( 'perfwhole_breaks', $data );
		}
		wp_set_current_user( 0 );
		foreach ( wc_get_product( $parent->get_id() )->get_available_variations() as $data ) {
			$this->assertArrayNotHasKey( 'perfwhole_breaks', $data );
		}
		$this->login( 'wholesale' );
		$data = wc_get_product( $parent->get_id() )->get_available_variations();
		$this->assertStringContainsString( 'From 6', $data[0]['perfwhole_breaks'] );
		$this->assertStringNotContainsString( 'From 12', $data[0]['perfwhole_breaks'] );
		$this->assertTrue( wp_script_is( 'perfwhole-break-table', 'enqueued' ) );
	}

	public function test_blank_variation_field_inherits_the_product_breaks() {
		list( $parent ) = $this->variable();
		$this->login( 'wholesale' );
		$data = wc_get_product( $parent->get_id() )->get_available_variations();
		$this->assertStringContainsString( 'From 12', $data[1]['perfwhole_breaks'] );
	}
}
