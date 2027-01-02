<?php
/**
 * Query budget of a shop page (SPEC §10 rows 2 and 3).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\CartPricing;
use Performant\WholesalePrices\Prices\Display;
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
 * 24 simple products on the shop page.
 */
class BudgetTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		for ( $i = 0; $i < 24; $i++ ) {
			$product = new WC_Product_Simple();
			$product->set_status( 'publish' );
			$product->set_regular_price( '100' );
			$product->save();
			Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		}
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		Display::register();
		delete_option( RoleList::OPTION );
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	/**
	 * Queries used to render the shop page with a cold cache.
	 */
	private function shop_queries(): int {
		global $wpdb;
		wp_cache_flush();
		$before = $wpdb->num_queries;
		$this->go_to( '/?post_type=product' );
		WC()->include_template_functions();
		wc_set_loop_prop( 'total', $GLOBALS['wp_query']->found_posts );
		wc_set_loop_prop( 'is_paginated', false );
		ob_start();
		woocommerce_content();
		ob_end_clean();
		return $wpdb->num_queries - $before;
	}

	/**
	 * Take our hooks off.
	 */
	private function unhook(): void {
		foreach ( array( 'woocommerce_product_get_price', 'woocommerce_product_variation_get_price', 'woocommerce_product_get_sale_price', 'woocommerce_product_variation_get_sale_price' ) as $hook ) {
			remove_filter( $hook, array( Display::class, 'filter_price' ), 10 );
		}
		remove_filter( 'woocommerce_product_is_on_sale', array( Display::class, 'filter_on_sale' ), 10 );
	}

	public function test_visitor_adds_no_queries() {
		Display::register();
		$with = $this->shop_queries();
		$this->unhook();
		$without = $this->shop_queries();
		$this->assertSame( $without, $with );
	}

	public function test_everyone_visibility_adds_no_queries_to_the_shop() {
		update_option( 'perfwhole_visibility', 'everyone' );
		Display::register();
		\Performant\WholesalePrices\Visibility\Storefront::register();
		$with = $this->shop_queries();
		$this->unhook();
		$without = $this->shop_queries();
		delete_option( 'perfwhole_visibility' );
		$this->assertSame( $without, $with );
	}

	public function test_dealer_adds_at_most_two_queries() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		$this->unhook();
		$without = $this->shop_queries();
		Display::register();
		$with = $this->shop_queries();
		$this->assertLessThanOrEqual( $without + 2, $with );
	}

	public function test_dealer_with_a_category_percent_on_every_product_adds_at_most_two_queries() {
		$term = (int) wp_insert_term( 'Tools', 'product_cat' )['term_id'];
		Rules::save_category( $term, array( 'wholesale' => '10' ) );
		foreach ( wc_get_products( array( 'limit' => -1, 'return' => 'ids' ) ) as $id ) { // phpcs:ignore Universal.Arrays.MixedArrayKeyTypes, WordPress.Arrays.ArrayDeclarationSpacing
			Store::save_prices( $id, array( 'wholesale' => '' ) );
			wp_set_object_terms( $id, array( $term ), 'product_cat' );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		$this->unhook();
		$without = $this->shop_queries();
		Display::register();
		$with = $this->shop_queries();
		delete_option( Rules::OPTION_CATEGORIES );
		$this->assertLessThanOrEqual( $without + 2, $with );
	}

	/**
	 * Queries to build the price range and variation data of a 30-variation product with a cold cache.
	 *
	 * @param int $parent_id Parent id.
	 */
	private function variable_queries( int $parent_id ): int {
		global $wpdb;
		wp_cache_flush();
		$before  = $wpdb->num_queries;
		$product = wc_get_product( $parent_id );
		$product->get_price_html();
		$product->get_available_variations();
		return $wpdb->num_queries - $before;
	}

	public function test_dealer_variable_product_adds_at_most_two_queries() {
		$this->assert_variable_within_budget( false );
	}

	public function test_dealer_variable_product_with_a_category_percent_adds_at_most_two_queries() {
		$this->assert_variable_within_budget( true );
	}

	private function assert_variable_within_budget( bool $percent ): void {
		$options = array();
		for ( $i = 0; $i < 30; $i++ ) {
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
		foreach ( $options as $option ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $parent->get_id() );
			$variation->set_attributes( array( 'size' => $option ) );
			$variation->set_regular_price( '100' );
			$variation->set_status( 'publish' );
			$variation->save();
			Store::save_prices( $variation->get_id(), array( 'wholesale' => $percent ? '' : '80' ) );
		}
		if ( $percent ) {
			$term = (int) wp_insert_term( 'Tools', 'product_cat' )['term_id'];
			Rules::save_category( $term, array( 'wholesale' => '10' ) );
			wp_set_object_terms( $parent->get_id(), array( $term ), 'product_cat' );
		}
		WC_Product_Variable::sync( $parent->get_id() );
		Display::register();

		$visitor = $this->variable_queries( $parent->get_id() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		$dealer = $this->variable_queries( $parent->get_id() );
		$this->assertLessThanOrEqual( $visitor + 2, $dealer );
		delete_option( Rules::OPTION_CATEGORIES );
	}

	/**
	 * Queries to calculate the totals of a cart of every product, cold object cache.
	 */
	private function cart_queries(): int {
		global $wpdb;
		WC()->initialize_session();
		WC()->initialize_cart();
		WC()->cart->empty_cart();
		$ids = get_posts(
			array(
				'post_type'   => 'product',
				'numberposts' => 20,
				'fields'      => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			WC()->cart->add_to_cart( $id, 12 );
		}
		wp_cache_flush();
		$before = $wpdb->num_queries;
		WC()->cart->calculate_totals();
		return $wpdb->num_queries - $before;
	}

	public function test_cart_of_twenty_lines_adds_at_most_three_queries() {
		CartPricing::register();
		$visitor = $this->cart_queries();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		$dealer = $this->cart_queries();
		$this->assertLessThanOrEqual( $visitor + 3, $dealer );
	}

	/**
	 * Queries to render a dealer's break table on a product page, cold cache.
	 *
	 * @param int $id Product id.
	 */
	private function table_queries( int $id ): int {
		global $wpdb;
		wp_cache_flush();
		$before = $wpdb->num_queries;
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		$GLOBALS['product'] = wc_get_product( $id );
		ob_start();
		BreakTable::print_table();
		ob_end_clean();
		return $wpdb->num_queries - $before;
	}

	public function test_break_table_adds_at_most_two_queries_and_no_script() {
		wp_dequeue_script( 'perfwhole-break-table' );
		$id = (int) get_posts(
			array(
				'post_type'   => 'product',
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		)[0];
		Store::save_breaks(
			$id,
			array(
				'wholesale' => array(
					array(
						'qty'   => 12,
						'price' => '72',
					),
				),
			)
		);
		$visitor = $this->table_queries( $id );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		$dealer = $this->table_queries( $id );
		$this->assertLessThanOrEqual( $visitor + 2, $dealer );
		$this->assertFalse( wp_script_is( 'perfwhole-break-table', 'enqueued' ) );
	}

	public function test_break_table_script_is_under_2_kb() {
		$this->assertLessThan( 2048, filesize( PERFWHOLE_DIR . '/assets/break-table.js' ) );
	}
}
