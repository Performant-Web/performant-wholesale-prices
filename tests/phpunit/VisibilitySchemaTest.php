<?php
/**
 * Visibility\Schema (SPEC §8 F13; L7, L8).
 *
 * @package Performant\WholesalePrices
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.NamingConventions.ValidHookName -- WooCommerce's and WordPress's hooks.

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Display;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Visibility\Gate;
use Performant\WholesalePrices\Visibility\Schema;
use WC_Product_Attribute;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * The F5 example: regular 100, sale 85, Wholesale 80.
 */
class VisibilitySchemaTest extends WP_UnitTestCase {

	private const FILTERS = array(
		'woocommerce_structured_data_product'           => 'strip_offers',
		'woocommerce_open_graph_tags'                   => 'open_graph_tags',
		'widget_display_callback'                       => 'widget',
		'render_block_woocommerce/price-filter'         => 'block',
		'render_block_woocommerce/product-filter-price' => 'block',
		'woocommerce_catalog_orderby'                   => 'orderby_options',
		'woocommerce_get_catalog_ordering_args'         => 'ordering_args',
		'woocommerce_enable_post_clause_filtering'      => 'price_clauses',
		'woocommerce_structured_data_product_offer'     => 'visitor_offer',
	);

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		Display::register();
	}

	public function tear_down() {
		foreach ( self::FILTERS as $hook => $method ) {
			remove_filter( $hook, array( Schema::class, $method ), 9999 );
		}
		remove_filter( 'woocommerce_open_graph_tags', array( Schema::class, 'visitor_open_graph_tags' ), 9998 );
		wp_set_current_user( 0 );
		delete_option( Gate::MODE_OPTION );
		delete_option( RoleList::OPTION );
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	private function mode( string $mode ): void {
		update_option( Gate::MODE_OPTION, $mode );
		Schema::register();
	}

	private function simple(): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_status( 'publish' );
		$product->set_regular_price( '100' );
		$product->set_sale_price( '85' );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		return wc_get_product( $product->get_id() );
	}

	private function dealer(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
	}

	/**
	 * The product markup WooCommerce builds for a product.
	 *
	 * @param \WC_Product $product Product.
	 */
	private function markup( $product ): array {
		WC()->structured_data->generate_product_data( $product );
		$data = WC()->structured_data->get_data();
		return (array) end( $data );
	}

	public function test_hidden_visitor_gets_no_offer() {
		$this->mode( 'logged_in' );
		$markup = $this->markup( $this->simple() );
		$this->assertArrayNotHasKey( 'offers', $markup );
		$this->assertStringNotContainsString( '85', wp_json_encode( $markup ) );
	}

	public function test_everyone_visitor_offer_is_85() {
		$this->mode( 'everyone' );
		$markup = $this->markup( $this->simple() );
		$this->assertSame( '85.00', $markup['offers'][0]['price'] );
	}

	public function test_dealer_offer_is_the_visitors() {
		$this->mode( 'everyone' );
		$product = $this->simple();
		$this->markup( $product );
		$visitor_count = count( WC()->structured_data->get_data() );
		$this->dealer();
		$this->assertEquals( 80, $product->get_price() );
		$markup = $this->markup( $product );
		$this->assertSame( '85.00', $markup['offers'][0]['price'] );
		// The rebuild leaves no second copy in WooCommerce's data: exactly one more entry, the product.
		$this->assertCount( $visitor_count + 1, WC()->structured_data->get_data() );
	}

	public function test_dealer_variable_range_is_the_visitors() {
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'a', 'b' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new WC_Product_Variable();
		$parent->set_status( 'publish' );
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		$prices = array(
			'a' => '100',
			'b' => '120',
		);
		foreach ( $prices as $option => $price ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $parent->get_id() );
			$variation->set_attributes( array( 'size' => $option ) );
			$variation->set_regular_price( $price );
			$variation->set_status( 'publish' );
			$variation->save();
			Store::save_prices( $variation->get_id(), array( 'wholesale' => '50' ) );
		}
		WC_Product_Variable::sync( $parent->get_id() );
		$this->mode( 'everyone' );
		$visitor = $this->markup( wc_get_product( $parent->get_id() ) )['offers'][0];
		$this->dealer();
		$dealer = $this->markup( wc_get_product( $parent->get_id() ) )['offers'][0];
		$this->assertSame( '100.00', $visitor['lowPrice'] );
		$this->assertSame( $visitor['lowPrice'], $dealer['lowPrice'] );
		$this->assertSame( $visitor['highPrice'], $dealer['highPrice'] );
	}

	public function test_hidden_visitor_loses_price_filter_and_sorting() {
		$this->mode( 'logged_in' );
		$options = apply_filters(
			'woocommerce_catalog_orderby',
			array(
				'menu_order' => 'Default',
				'price'      => 'Low',
				'price-desc' => 'High',
			)
		);
		$this->assertArrayNotHasKey( 'price', $options );
		$this->assertArrayNotHasKey( 'price-desc', $options );
		$args = WC()->query->get_catalog_ordering_args( 'price' );
		$this->assertStringNotContainsString( 'price', (string) $args['orderby'] );
		$this->assertFalse( has_filter( 'posts_clauses', array( WC()->query, 'order_by_price_asc_post_clauses' ) ) );
		$this->assertFalse( apply_filters( 'widget_display_callback', array(), new \WC_Widget_Price_Filter() ) );
		$this->assertSame( '', apply_filters( 'render_block_woocommerce/price-filter', '<p>x</p>' ) );
		$this->assertSame( '', apply_filters( 'render_block_woocommerce/product-filter-price', '<p>x</p>' ) );
		$this->assertFalse( apply_filters( 'woocommerce_enable_post_clause_filtering', true, new \WP_Query() ) );
	}

	public function test_open_graph_price_tags_go_when_hidden() {
		$this->mode( 'logged_in' );
		$tags = apply_filters(
			'woocommerce_open_graph_tags',
			array(
				array( 'og:title' => 'Widget' ),
				array(
					'product:price:amount' => '85.00',
					'og:price:amount'      => '85.00',
				),
			),
			null
		);
		$this->assertSame( array( array( 'og:title' => 'Widget' ) ), $tags );
	}

	public function test_administrator_keeps_woocommerces_own() {
		$this->mode( 'logged_in' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$options = apply_filters(
			'woocommerce_catalog_orderby',
			array(
				'price'      => 'Low',
				'price-desc' => 'High',
			)
		);
		$this->assertArrayHasKey( 'price', $options );
		$this->assertArrayHasKey( 'price-desc', $options );
		$this->assertNotFalse( apply_filters( 'widget_display_callback', array( 1 ), new \WC_Widget_Price_Filter() ) );
		$this->assertSame( '<p>x</p>', apply_filters( 'render_block_woocommerce/price-filter', '<p>x</p>' ) );
		$this->assertArrayHasKey( 'offers', $this->markup( $this->simple() ) );
	}
}
