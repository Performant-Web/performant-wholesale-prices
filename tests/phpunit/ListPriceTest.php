<?php
/**
 * The list price and margin lines for dealers, and never for anyone else (SPEC F10, Must never 5).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Rules;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Storefront\BreakTable;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Regular 100, Wholesale 80, list 120.
 */
class ListPriceTest extends WP_UnitTestCase {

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

	private function simple( ?string $retail, string $wholesale = '80' ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_status( 'publish' );
		$product->set_regular_price( '100' );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => $wholesale ) );
		Store::save_list_price( $product->get_id(), $retail );
		return $product;
	}

	private function page( $product, string $role ): string {
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		if ( '' !== $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		}
		ob_start();
		BreakTable::print_table();
		return ob_get_clean();
	}

	public function test_dealer_sees_list_price_price_and_margin() {
		$html = $this->page( $this->simple( '120' ), 'wholesale' );
		$this->assertStringContainsString( 'Suggested retail price', $html );
		$this->assertStringContainsString( '120.00', $html );
		$this->assertStringContainsString( 'Your price', $html );
		$this->assertStringContainsString( '80.00', $html );
		$this->assertStringContainsString( 'Your margin', $html );
		$this->assertMatchesRegularExpression( '/40\.00<\/span>.*\(33%\)/s', $html );
	}

	public function test_blank_list_price_uses_the_regular_price() {
		$html = $this->page( $this->simple( null ), 'wholesale' );
		$this->assertMatchesRegularExpression( '/20\.00<\/span>.*\(20%\)/s', $html );
	}

	public function test_list_price_below_the_dealer_price_has_no_margin_line() {
		$html = $this->page( $this->simple( '75' ), 'wholesale' );
		$this->assertStringContainsString( 'Suggested retail price', $html );
		$this->assertStringContainsString( 'Your price', $html );
		$this->assertStringNotContainsString( 'Your margin', $html );
	}

	public function test_break_table_gains_a_margin_column() {
		$product = $this->simple( '120' );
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
		$html = $this->page( $product, 'wholesale' );
		$this->assertMatchesRegularExpression( '/From 12<\/td>.*48\.00<\/span>.*\(40%\)/s', $html );
	}

	public function test_visitor_and_other_roles_get_nothing_and_no_was_markup() {
		$product = $this->simple( '120' );
		$this->assertSame( '', $this->page( $product, '' ) );
		$this->assertSame( '', $this->page( $product, 'contractor' ) );
		$html = $this->page( $product, 'wholesale' );
		$this->assertStringNotContainsString( 'Was', $html );
		$this->assertStringNotContainsString( '<del', $html );
		$this->assertStringNotContainsString( '<s>', $html );
	}

	public function test_listed_dealer_role_with_no_price_of_its_own_sees_the_store_price_and_no_lines() {
		update_option( RoleList::OPTION, array( 'wholesale', 'contractor' ) );
		$product = $this->simple( '120' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contractor' ) ) );
		$GLOBALS['post'] = get_post( $product->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		setup_postdata( $GLOBALS['post'] );
		ob_start();
		do_action( 'woocommerce_single_product_summary' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$html = $this->page( $product, '' ) . ob_get_clean();
		wp_reset_postdata();
		$this->assertStringContainsString( '100.00', $html, 'the page shows the store price' );
		$this->assertStringNotContainsString( '120', $html );
		$this->assertStringNotContainsString( 'Suggested retail price', $html );
		$this->assertStringNotContainsString( 'Your price', $html );
		$this->assertStringNotContainsString( 'Your margin', $html );
		$this->assertSame( '', BreakTable::margin_lines( $product, array( 'contractor' ) ) );
		$this->assertSame( '100', wc_get_product( $product->get_id() )->get_price() );

		$html = $this->page( $product, 'wholesale' );
		$this->assertStringContainsString( 'Suggested retail price', $html );
		$this->assertStringContainsString( 'Your price', $html );
		$this->assertStringContainsString( 'Your margin', $html );
	}

	public function test_list_price_is_not_in_the_store_api_or_rest_for_customers() {
		$product = $this->simple( '120' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		foreach ( array( '/wc/store/v1/products/', '/wc/v3/products/' ) as $route ) {
			$response = rest_do_request( new WP_REST_Request( 'GET', $route . $product->get_id() ) );
			$body     = (string) wp_json_encode( rest_get_server()->response_to_data( $response, false ) );
			$this->assertStringNotContainsString( '_perfwhole_list_price', $body );
			$this->assertStringNotContainsString( '"120', $body );
		}
	}

	/**
	 * A variable product (list 120 on the parent, wholesale 80 on the variation) with an optional break table.
	 *
	 * @param bool $with_breaks Whether the variation has a break table.
	 * @return array{0: WC_Product_Variable, 1: WC_Product_Variation}
	 */
	private function variable_with_variation( bool $with_breaks ): array {
		$parent = new WC_Product_Variable();
		$parent->set_status( 'publish' );
		$parent->save();
		Store::save_list_price( $parent->get_id(), '120' );
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '100' );
		$variation->set_status( 'publish' );
		$variation->save();
		Store::save_prices( $variation->get_id(), array( 'wholesale' => '80' ) );
		if ( $with_breaks ) {
			Store::save_breaks(
				$variation->get_id(),
				array(
					'wholesale' => array(
						array(
							'qty'   => 12,
							'price' => '72',
						),
					),
				)
			);
		}
		WC_Product_Variable::sync( $parent->get_id() );
		return array( $parent, $variation );
	}

	public function test_variation_shows_the_margin_lines_in_its_price_html() {
		list( $parent, $variation ) = $this->variable_with_variation( false );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		$data = BreakTable::add_variation_table( array( 'price_html' => '<span class="price">80</span>' ), wc_get_product( $parent->get_id() ), $variation );
		$this->assertStringContainsString( '120.00', $data['price_html'] );
		$this->assertStringContainsString( 'Your margin', $data['price_html'] );
		$this->assertMatchesRegularExpression( '/40\.00<\/span>.*\(33%\)/s', $data['price_html'] );
		$this->assertArrayNotHasKey( 'perfwhole_margin', $data );
	}

	public function test_margin_only_variation_does_not_enqueue_the_break_table_script() {
		list( $parent, $variation ) = $this->variable_with_variation( false );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		BreakTable::add_variation_table( array( 'price_html' => '' ), wc_get_product( $parent->get_id() ), $variation );
		$this->assertFalse( wp_script_is( 'perfwhole-break-table', 'enqueued' ) );
	}

	public function test_variation_with_a_break_table_enqueues_the_break_table_script() {
		list( $parent, $variation ) = $this->variable_with_variation( true );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		BreakTable::add_variation_table( array( 'price_html' => '' ), wc_get_product( $parent->get_id() ), $variation );
		$this->assertTrue( wp_script_is( 'perfwhole-break-table', 'enqueued' ) );
	}

	public function test_percent_only_dealer_sees_the_percent_price_and_margin() {
		$tools = (int) wp_insert_term( 'Tools', 'product_cat' )['term_id'];
		Rules::save_category( $tools, array( 'wholesale' => '10' ) );
		$product = new WC_Product_Simple();
		$product->set_status( 'publish' );
		$product->set_regular_price( '100' );
		$product->set_sale_price( '85' );
		$product->set_category_ids( array( $tools ) );
		$product->save();
		Store::save_list_price( $product->get_id(), '120' );
		$html = $this->page( $product, 'wholesale' );
		$this->assertStringContainsString( 'Your price', $html );
		$this->assertStringContainsString( '76.50', $html );
		$this->assertMatchesRegularExpression( '/43\.50<\/span>.*\(36%\)/s', $html );
		delete_option( Rules::OPTION_CATEGORIES );
	}
}
