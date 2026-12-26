<?php
/**
 * Prices\Store: role prices, quantity breaks and the list price, and their validation (SPEC §9, F2, F4).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Store;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers storage that leaves WooCommerce's own prices alone, and the amount and break checks.
 */
class StoreTest extends WP_UnitTestCase {

	/**
	 * A product to store prices on.
	 *
	 * @var int
	 */
	private $product;

	public function set_up() {
		parent::set_up();
		update_option( 'woocommerce_price_num_decimals', 2 );
		update_option( 'woocommerce_price_decimal_sep', '.' );
		update_option( 'woocommerce_price_thousand_sep', ',' );
		$this->product = self::factory()->post->create(
			array(
				'post_type' => 'product',
			)
		);
	}

	public function tear_down() {
		delete_option( 'woocommerce_price_num_decimals' );
		delete_option( 'woocommerce_price_decimal_sep' );
		delete_option( 'woocommerce_price_thousand_sep' );
		parent::tear_down();
	}

	public function test_saving_a_role_price_leaves_the_store_price_alone() {
		update_post_meta( $this->product, '_regular_price', '100' );
		update_post_meta( $this->product, '_price', '100' );
		update_post_meta( $this->product, '_sale_price', '' );
		$before = $this->core_prices( $this->product );

		Store::save_prices( $this->product, array( 'wholesale' => '80' ) );

		$this->assertSame( array( 'wholesale' => '80' ), Store::prices( $this->product ) );
		$this->assertSame( $before, $this->core_prices( $this->product ) );
	}

	public function test_saving_one_role_keeps_the_others_and_blank_removes_only_its_own() {
		Store::save_prices( $this->product, array( 'wholesale' => '80' ) );
		Store::save_prices( $this->product, array( 'contractor' => '70' ) );
		$this->assertSame(
			array(
				'wholesale'  => '80',
				'contractor' => '70',
			),
			Store::prices( $this->product )
		);

		Store::save_prices( $this->product, array( 'wholesale' => '' ) );
		$this->assertSame( array( 'contractor' => '70' ), Store::prices( $this->product ) );

		Store::save_prices( $this->product, array( 'contractor' => '' ) );
		$this->assertSame( array(), Store::prices( $this->product ) );
		$this->assertFalse( metadata_exists( 'post', $this->product, Store::META_PRICES ) );
	}

	public function test_parse_amount_accepts_and_rejects_at_two_decimals() {
		$this->assertSame( '80', Store::parse_amount( '80' ) );
		$this->assertSame( '0', Store::parse_amount( '0' ) );
		$this->assertSame( '', Store::parse_amount( '  ' ) );
		$this->assertAmountError( 'perfwhole_too_many_decimals', '12.345' );
		$this->assertAmountError( 'perfwhole_negative', '-1' );
		$this->assertAmountError( 'perfwhole_not_a_number', 'abc' );
	}

	public function test_parse_amount_uses_the_store_decimal_separator() {
		update_option( 'woocommerce_price_decimal_sep', ',' );
		update_option( 'woocommerce_price_thousand_sep', '.' );

		$this->assertSame( '12.50', Store::parse_amount( '12,50' ) );
	}

	public function test_parse_breaks_sorts_by_quantity() {
		$clean = Store::parse_breaks( array( $this->row( 48, '65' ), $this->row( 12, '72' ) ) );

		$this->assertSame( array( $this->row( 12, '72' ), $this->row( 48, '65' ) ), $clean );
	}

	public function test_parse_breaks_drops_fully_blank_rows() {
		$clean = Store::parse_breaks( array( $this->row( '', '' ), $this->row( 12, '72' ) ) );

		$this->assertSame( array( $this->row( 12, '72' ) ), $clean );
	}

	public function test_parse_breaks_rejects_a_bad_quantity_with_its_row() {
		$this->assertBreakError( 'perfwhole_break_quantity', 1, array( $this->row( 0, '65' ) ) );
		$this->assertBreakError( 'perfwhole_break_quantity', 1, array( $this->row( '1.5', '65' ) ) );
		$this->assertBreakError( 'perfwhole_break_quantity', 1, array( $this->row( 'x', '65' ) ) );
	}

	public function test_parse_breaks_rejects_a_duplicate_quantity() {
		$this->assertBreakError(
			'perfwhole_break_duplicate',
			2,
			array( $this->row( 12, '72' ), $this->row( 12, '70' ) )
		);
	}

	public function test_parse_breaks_rejects_a_price_that_rises() {
		$this->assertBreakError(
			'perfwhole_break_rising',
			2,
			array( $this->row( 12, '72' ), $this->row( 48, '75' ) )
		);
	}

	public function test_parse_breaks_allows_an_equal_price() {
		$clean = Store::parse_breaks( array( $this->row( 12, '72' ), $this->row( 48, '72' ) ) );

		$this->assertCount( 2, $clean );
	}

	public function test_parse_breaks_rejects_more_than_ten_rows() {
		$rows = array();
		for ( $qty = 1; $qty <= 11; $qty++ ) {
			$rows[] = $this->row( $qty, '1' );
		}

		$this->assertBreakError( 'perfwhole_break_too_many', 11, $rows );
	}

	public function test_breaks_are_saved_per_role_and_keep_the_others() {
		Store::save_breaks( $this->product, array( 'wholesale' => array( $this->row( 12, '72' ) ) ) );
		Store::save_breaks( $this->product, array( 'contractor' => array( $this->row( 5, '60' ) ) ) );

		$this->assertSame(
			array(
				'wholesale'  => array( $this->row( 12, '72' ) ),
				'contractor' => array( $this->row( 5, '60' ) ),
			),
			Store::breaks( $this->product )
		);
	}

	public function test_list_price_is_saved_and_blank_deletes_the_meta() {
		Store::save_list_price( $this->product, '90' );
		$this->assertSame( '90', Store::list_price( $this->product ) );

		Store::save_list_price( $this->product, null );
		$this->assertNull( Store::list_price( $this->product ) );
		$this->assertFalse( metadata_exists( 'post', $this->product, Store::META_LIST_PRICE ) );
	}

	public function test_variations_work_the_same_way() {
		$variation = self::factory()->post->create(
			array(
				'post_type'   => 'product_variation',
				'post_parent' => $this->product,
			)
		);

		Store::save_prices( $variation, array( 'wholesale' => '80' ) );
		Store::save_list_price( $variation, '100' );

		$this->assertSame( array( 'wholesale' => '80' ), Store::prices( $variation ) );
		$this->assertSame( '100', Store::list_price( $variation ) );
		$this->assertSame( array(), Store::prices( $this->product ) );
	}

	public function test_hand_written_meta_that_is_not_an_array_reads_as_empty() {
		update_post_meta( $this->product, Store::META_PRICES, 'junk' );
		update_post_meta( $this->product, Store::META_BREAKS, 'junk' );

		$this->assertSame( array(), Store::prices( $this->product ) );
		$this->assertSame( array(), Store::breaks( $this->product ) );
	}

	/**
	 * Meta that WooCommerce uses to charge.
	 *
	 * @param int $id Post ID.
	 * @return array
	 */
	private function core_prices( $id ) {
		return array(
			'_regular_price' => get_post_meta( $id, '_regular_price', true ),
			'_price'         => get_post_meta( $id, '_price', true ),
			'_sale_price'    => get_post_meta( $id, '_sale_price', true ),
		);
	}

	/**
	 * Assert that parse_amount() refuses a value with the given code.
	 *
	 * @param string $code Expected error code.
	 * @param string $raw  Amount to parse.
	 */
	private function assertAmountError( $code, $raw ) {
		$result = Store::parse_amount( $raw );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
	}

	/**
	 * A break row as a merchant typed it.
	 *
	 * @param mixed $qty   Quantity cell.
	 * @param mixed $price Price cell.
	 * @return array
	 */
	private function row( $qty, $price ) {
		return array(
			'qty'   => $qty,
			'price' => $price,
		);
	}

	/**
	 * Assert that parse_breaks() refuses the rows with the given code and row number.
	 *
	 * @param string $code Expected error code.
	 * @param int    $row  Expected 1-based row, in sorted order.
	 * @param array  $rows Break rows to parse.
	 */
	private function assertBreakError( $code, $row, array $rows ) {
		$result = Store::parse_breaks( $rows );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $row, $result->get_error_data()['row'] );
	}
}
