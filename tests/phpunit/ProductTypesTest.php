<?php
/**
 * Product types: simple and variable products, grouped children, and an unsupported type are priced as stated (SPEC §7, §12 P1, P4).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\CartPricing;
use Performant\WholesalePrices\Prices\Display;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Storefront\BreakTable;
use Performant\WholesalePrices\Tests\Fixtures\Bundle_Product_Stub;
use WC_Product_External;
use WC_Product_Grouped;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Regular 100, Wholesale 80, a break at 12 for 72. Only simple and variation products take a role price.
 */
class ProductTypesTest extends WP_UnitTestCase {

	/**
	 * Dealer id.
	 *
	 * @var int
	 */
	private $dealer;

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		Display::register();
		CartPricing::register();
		$this->dealer = self::factory()->user->create( array( 'role' => 'wholesale' ) );
		wp_set_current_user( $this->dealer );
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
	 * A simple product with a regular price, a Wholesale price and a break at 12.
	 */
	private function simple(): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Widget' );
		$product->set_status( 'publish' );
		$product->set_regular_price( '100' );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		Store::save_breaks( $product->get_id(), array( 'wholesale' => array( self::break_row( 12, '72' ) ) ) );
		return $product;
	}

	/**
	 * One break row.
	 *
	 * @param int    $qty   Quantity the price starts at.
	 * @param string $price Price per unit.
	 * @return array
	 */
	private static function break_row( int $qty, string $price ): array {
		return array(
			'qty'   => $qty,
			'price' => $price,
		);
	}

	/**
	 * The unit price a product shows to the dealer.
	 *
	 * @param int $id Product id.
	 */
	private function dealer_price( int $id ): float {
		return (float) wc_get_product( $id )->get_price();
	}

	public function test_simple_price_is_the_role_price() {
		$product = $this->simple();
		$this->assertSame( 80.0, $this->dealer_price( $product->get_id() ) );
	}

	public function test_simple_cart_line_is_the_role_price() {
		$product = $this->simple();
		WC()->cart->add_to_cart( $product->get_id(), 1 );
		WC()->cart->calculate_totals();
		$lines = array_values( WC()->cart->get_cart() );
		$this->assertSame( 80.0, (float) $lines[0]['data']->get_price() );
	}

	public function test_variable_product_variations_follow_their_own_role_prices() {
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Shirt' );
		$parent->set_status( 'publish' );
		$parent->save();

		$with_role = new WC_Product_Variation();
		$with_role->set_parent_id( $parent->get_id() );
		$with_role->set_regular_price( '100' );
		$with_role->save();
		Store::save_prices( $with_role->get_id(), array( 'wholesale' => '80' ) );

		$without_role = new WC_Product_Variation();
		$without_role->set_parent_id( $parent->get_id() );
		$without_role->set_regular_price( '100' );
		$without_role->save();

		$this->assertSame( 80.0, $this->dealer_price( $with_role->get_id() ) );
		$this->assertSame( 100.0, $this->dealer_price( $without_role->get_id() ) );
	}

	public function test_grouped_product_shows_its_simple_child_at_the_role_price() {
		$child = $this->simple();
		$this->assertSame( 80.0, $this->dealer_price( $child->get_id() ) );

		$grouped = new WC_Product_Grouped();
		$grouped->set_name( 'Set' );
		$grouped->set_status( 'publish' );
		$grouped->set_children( array( $child->get_id() ) );
		$grouped->save();

		$html = html_entity_decode( wp_strip_all_tags( $grouped->get_price_html() ) );
		$this->assertStringContainsString( '80.00', $html );
		$this->assertStringNotContainsString( '100.00', $html );
	}

	/**
	 * A product of the unsupported type, with the same prices as the simple example. WooCommerce only
	 * reads known type terms, so the test makes this one product read as 'bundle' and loads it as the stub class.
	 */
	private function bundle(): int {
		require_once __DIR__ . '/fixtures/bundle-product-stub.php';
		$product = new WC_Product_Simple();
		$product->set_name( 'Gift set' );
		$product->set_status( 'publish' );
		$product->set_regular_price( '100' );
		$product->save();
		$id = $product->get_id();
		wp_set_object_terms( $id, 'bundle', 'product_type' );
		add_filter(
			'woocommerce_product_type_query',
			static function ( $type, $product_id ) use ( $id ) {
				return $id === (int) $product_id ? 'bundle' : $type;
			},
			10,
			2
		);
		add_filter(
			'woocommerce_product_class',
			static function ( $classname, $product_type ) {
				return 'bundle' === $product_type ? Bundle_Product_Stub::class : $classname;
			},
			10,
			2
		);
		Store::save_prices( $id, array( 'wholesale' => '80' ) );
		Store::save_breaks( $id, array( 'wholesale' => array( self::break_row( 12, '72' ) ) ) );
		return $id;
	}

	public function test_unsupported_type_keeps_its_store_price() {
		$id      = $this->bundle();
		$product = wc_get_product( $id );
		$this->assertInstanceOf( Bundle_Product_Stub::class, $product );
		$this->assertSame( 'bundle', $product->get_type() );
		$this->assertSame( 100.0, $this->dealer_price( $id ) );
	}

	public function test_unsupported_type_price_html_and_break_table_stay_at_the_store_price() {
		$id      = $this->bundle();
		$product = wc_get_product( $id );
		$html    = html_entity_decode( wp_strip_all_tags( $product->get_price_html() ) );
		$this->assertStringContainsString( '100.00', $html );
		$this->assertStringNotContainsString( '80.00', $html );
		$this->assertStringNotContainsString( '72.00', $html );
		$rows = BreakTable::rows( $product, array( 'wholesale' ) );
		$this->assertCount( 1, $rows );
		$this->assertSame( 100.0, $rows[0]['price'] );
	}

	public function test_unsupported_type_cart_line_stays_at_the_store_price() {
		$id = $this->bundle();
		WC()->cart->add_to_cart( $id, 12 );
		WC()->cart->calculate_totals();
		$lines = array_values( WC()->cart->get_cart() );
		$this->assertSame( 100.0, (float) $lines[0]['data']->get_price() );
	}

	public function test_a_role_price_on_a_product_that_becomes_another_type_is_not_used() {
		$product = $this->simple();
		wp_set_object_terms( $product->get_id(), 'external', 'product_type' );
		// WooCommerce caches the type read at save; a real type change saves the product, which clears it.
		wp_cache_flush_group( 'products' );
		$external = wc_get_product( $product->get_id() );
		$this->assertInstanceOf( WC_Product_External::class, $external );
		$this->assertSame( 100.0, (float) $external->get_price() );
		$this->assertSame( '80', Store::prices( $product->get_id() )['wholesale'] );
	}
}
