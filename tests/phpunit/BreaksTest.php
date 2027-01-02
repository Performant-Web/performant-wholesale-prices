<?php
/**
 * Storefront\BreakTable: the rows, who sees them and the variation data (SPEC F4, F5, L2, L3).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Rules;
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

	/**
	 * Render a block of the single product template for the product of the page.
	 *
	 * @param string $block   Block name.
	 * @param int    $post_id Product id.
	 */
	private function render_block_for( string $block, int $post_id ): string {
		$this->go_to( get_permalink( $post_id ) );
		$GLOBALS['product'] = wc_get_product( $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		$html               = do_blocks( '<!-- wp:' . $block . ' /-->' );
		return $html;
	}

	/**
	 * The add-to-cart blocks of a block theme's single product template.
	 *
	 * @return string[]
	 */
	private function add_to_cart_blocks(): array {
		$registry = \WP_Block_Type_Registry::get_instance();
		return array_values(
			array_filter(
				array( 'woocommerce/add-to-cart-form', 'woocommerce/add-to-cart-with-options' ),
				array( $registry, 'is_registered' )
			)
		);
	}

	public function test_block_theme_add_to_cart_blocks_hold_the_simple_table_once() {
		$product = $this->simple();
		$this->login( 'wholesale' );
		foreach ( $this->add_to_cart_blocks() as $block ) {
			$html = $this->render_block_for( $block, $product->get_id() );
			$this->assertSame( 1, substr_count( $html, 'class="perfwhole-breaks"' ), $block );
		}
		wp_set_current_user( 0 );
		foreach ( $this->add_to_cart_blocks() as $block ) {
			$this->assertStringNotContainsString( 'perfwhole-breaks', $this->render_block_for( $block, $product->get_id() ), $block );
		}
	}

	public function test_block_theme_add_to_cart_blocks_hold_the_variable_slot_once() {
		list( $parent ) = $this->variable();
		$this->login( 'wholesale' );
		foreach ( $this->add_to_cart_blocks() as $block ) {
			$html = $this->render_block_for( $block, $parent->get_id() );
			$this->assertSame( 1, substr_count( $html, 'perfwhole-breaks-slot' ), $block );
		}
		wp_set_current_user( 0 );
		foreach ( $this->add_to_cart_blocks() as $block ) {
			$this->assertStringNotContainsString( 'perfwhole-breaks-slot', $this->render_block_for( $block, $parent->get_id() ), $block );
		}
	}

	/**
	 * A variable product with more variations than WooCommerce's AJAX threshold; only the first has breaks.
	 *
	 * @param bool $with_breaks Whether one variation has breaks.
	 * @return array{0: WC_Product_Variable, 1: int[]}
	 */
	private function big_variable( bool $with_breaks ): array {
		// WooCommerce's own filter.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$count   = (int) apply_filters( 'woocommerce_ajax_variation_threshold', 30, null ) + 1;
		$options = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$options[] = 'v' . $i;
		}
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( $options );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new WC_Product_Variable();
		$parent->set_status( 'publish' );
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		$ids = array();
		foreach ( $options as $size ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $parent->get_id() );
			$variation->set_attributes( array( 'size' => $size ) );
			$variation->set_regular_price( '100' );
			$variation->set_status( 'publish' );
			$variation->save();
			$ids[] = $variation->get_id();
		}
		if ( $with_breaks ) {
			Store::save_breaks( $ids[0], array( 'wholesale' => self::rows( array( 6 => '90' ) ) ) );
		}
		WC_Product_Variable::sync( $parent->get_id() );
		return array( wc_get_product( $parent->get_id() ), $ids );
	}

	/**
	 * What the product page does for a product above the threshold: no variation data on load.
	 *
	 * @param WC_Product_Variable $product Product.
	 * @return int Queries used.
	 */
	private function page_load_queries( WC_Product_Variable $product ): int {
		global $wpdb;
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		$before             = $wpdb->num_queries;
		ob_start();
		BreakTable::print_table();
		ob_end_clean();
		return $wpdb->num_queries - $before;
	}

	public function test_product_above_the_ajax_threshold_enqueues_the_script_for_a_dealer() {
		list( $parent, $ids ) = $this->big_variable( true );
		$this->assertGreaterThan( 30, count( $parent->get_children() ) );

		wp_set_current_user( 0 );
		$visitor_queries = $this->page_load_queries( wc_get_product( $parent->get_id() ) );
		$this->assertFalse( wp_script_is( 'perfwhole-break-table', 'enqueued' ) );

		$this->login( 'wholesale' );
		$dealer_queries = $this->page_load_queries( wc_get_product( $parent->get_id() ) );
		$this->assertTrue( wp_script_is( 'perfwhole-break-table', 'enqueued' ) );
		$this->assertLessThanOrEqual( 2, $dealer_queries - $visitor_queries );

		$data = wc_get_product( $parent->get_id() )->get_available_variation( $ids[0] );
		$this->assertStringContainsString( 'From 6', $data['perfwhole_breaks'] );
	}

	public function test_product_above_the_ajax_threshold_without_breaks_enqueues_nothing() {
		list( $parent ) = $this->big_variable( false );
		$this->login( 'wholesale' );
		$this->page_load_queries( wc_get_product( $parent->get_id() ) );
		$this->assertFalse( wp_script_is( 'perfwhole-break-table', 'enqueued' ) );
	}

	public function test_a_percent_only_dealer_gets_the_percent_price_and_the_break() {
		$tools = (int) wp_insert_term( 'Tools', 'product_cat' )['term_id'];
		Rules::save_category( $tools, array( 'wholesale' => '10' ) );
		$product = new WC_Product_Simple();
		$product->set_status( 'publish' );
		$product->set_regular_price( '100' );
		$product->set_sale_price( '85' );
		$product->set_category_ids( array( $tools ) );
		$product->save();
		Store::save_breaks( $product->get_id(), array( 'wholesale' => self::rows( array( 12 => '72' ) ) ) );
		$this->assertSame(
			array(
				array(
					'from'  => 1,
					'price' => 76.5,
				),
				array(
					'from'  => 12,
					'price' => 72.0,
				),
			),
			BreakTable::rows( $product, array( 'wholesale' ) )
		);
		delete_option( Rules::OPTION_CATEGORIES );
	}
}
