<?php
/**
 * The largest break table SPEC allows (10 rows, F4) on the largest variable product the budget covers (30 variations),
 * with a second role's rows on the parent that must not reach a Wholesale customer (SPEC §10, L3).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Display;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Storefront\BreakTable;
use WC_Product;
use WC_Product_Attribute;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Regular 100, Wholesale 80 with 10 break rows (2 to 11, 79 down to 70) on each of 30 variations;
 * Contractor 10 break rows (2 to 11, 69.13 down to 60.13) on the parent.
 */
class LargeBreakTableTest extends WP_UnitTestCase {

	/**
	 * Contractor prices: none of them may reach a Wholesale customer.
	 */
	private const CONTRACTOR_NEEDLES = array( '60.13', '61.13', '62.13', '63.13', '64.13', '65.13', '66.13', '67.13', '68.13', '69.13' );

	/**
	 * Variable parent id.
	 *
	 * @var int
	 */
	private $parent_id = 0;

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		add_role( 'contractor', 'Contractor' );
		update_option( RoleList::OPTION, array( 'wholesale', 'contractor' ) );
		$this->build_fixture();
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- the template global.
		$GLOBALS['product'] = null;
		Display::register();
		delete_option( RoleList::OPTION );
		remove_role( 'wholesale' );
		remove_role( 'contractor' );
		parent::tear_down();
	}

	private function build_fixture(): void {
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
		$this->parent_id = $parent->get_id();

		$wholesale = array();
		for ( $qty = 2; $qty <= 11; $qty++ ) {
			$wholesale[] = array(
				'qty'   => $qty,
				'price' => (string) ( 81 - $qty ),
			);
		}
		$contractor = array();
		for ( $qty = 2; $qty <= 11; $qty++ ) {
			$contractor[] = array(
				'qty'   => $qty,
				'price' => number_format( 71.13 - $qty, 2, '.', '' ),
			);
		}
		Store::save_breaks( $this->parent_id, array( 'contractor' => $contractor ) );

		foreach ( $options as $option ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $this->parent_id );
			$variation->set_attributes( array( 'size' => $option ) );
			$variation->set_regular_price( '100' );
			$variation->set_status( 'publish' );
			$variation->save();
			Store::save_prices( $variation->get_id(), array( 'wholesale' => '80' ) );
			Store::save_breaks( $variation->get_id(), array( 'wholesale' => $wholesale ) );
		}
		WC_Product_Variable::sync( $this->parent_id );
		Display::register();
		BreakTable::register();
	}

	/**
	 * Queries to build the price range and variation data of the parent with a cold cache.
	 */
	private function variable_queries(): int {
		global $wpdb;
		wp_cache_flush();
		$before  = $wpdb->num_queries;
		$product = wc_get_product( $this->parent_id );
		$product->get_price_html();
		$product->get_available_variations();
		return $wpdb->num_queries - $before;
	}

	/**
	 * The variation data as JSON and the product page HTML, for the current user.
	 */
	private function text_for_current_user(): string {
		$product = wc_get_product( $this->parent_id );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- the template globals.
		$GLOBALS['product'] = $product;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride -- the template globals.
		$GLOBALS['post'] = get_post( $this->parent_id );
		setup_postdata( $GLOBALS['post'] );
		ob_start();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		do_action( 'woocommerce_single_product_summary' );
		$page = (string) ob_get_clean();
		return wp_json_encode( wc_get_product( $this->parent_id )->get_available_variations() ) . $page;
	}

	/**
	 * Rows in each variation's break table for the current user, from the variation data.
	 *
	 * @return int[]
	 */
	private function table_row_counts(): array {
		$counts = array();
		foreach ( wc_get_product( $this->parent_id )->get_available_variations() as $data ) {
			$counts[] = substr_count( (string) $data['perfwhole_breaks'], '<tr><td>' );
		}
		return $counts;
	}

	public function test_wholesale_queries_stay_within_two_of_a_visitor() {
		wp_set_current_user( 0 );
		$visitor = $this->variable_queries();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		$wholesale = $this->variable_queries();
		$this->assertLessThanOrEqual( $visitor + 2, $wholesale );
	}

	public function test_wholesale_customer_sees_no_contractor_breaks() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contractor' ) ) );
		$contractor = $this->text_for_current_user();
		foreach ( array( '60.13', '69.13' ) as $needle ) {
			$this->assertStringContainsString( $needle, $contractor, 'the control must show the contractor rows' );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		$wholesale = $this->text_for_current_user();
		$this->assertStringContainsString( '79', $wholesale, 'the control must show the wholesale rows' );
		foreach ( self::CONTRACTOR_NEEDLES as $needle ) {
			$this->assertStringNotContainsString( $needle, $wholesale, "a wholesale customer sees $needle" );
		}
	}

	public function test_each_wholesale_variation_table_has_eleven_rows() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		$counts = $this->table_row_counts();
		$this->assertCount( 30, $counts );
		foreach ( $counts as $count ) {
			$this->assertSame( 11, $count );
		}
	}

	public function test_break_table_script_is_under_2_kb() {
		$this->assertLessThan( 2048, filesize( PERFWHOLE_DIR . '/assets/break-table.js' ) );
	}
}
