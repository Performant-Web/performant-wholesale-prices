<?php
/**
 * Admin\ProductFields: role price and break fields on the product screen (SPEC §8 F2, F4).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Admin\ProductFields;
use Performant\WholesalePrices\Prices\Store;
use WC_Admin_Meta_Boxes;
use WC_Product_Grouped;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Covers the saved values, the messages, who may save and the query budget.
 */
class ProductFieldsTest extends WP_UnitTestCase {

	/**
	 * The store's decimal and thousand separators, restored in tear_down().
	 *
	 * @var array<string, string|false>
	 */
	private array $saved_separators = array();

	public function set_up() {
		parent::set_up();
		update_option( 'woocommerce_price_num_decimals', 2 );
		// Keep the store's separators so the comma cases can change them without leaking into later tests.
		$this->saved_separators = array(
			'decimal'  => get_option( 'woocommerce_price_decimal_sep' ),
			'thousand' => get_option( 'woocommerce_price_thousand_sep' ),
		);
		update_option( 'woocommerce_price_decimal_sep', '.' );
		update_option( 'woocommerce_price_thousand_sep', ',' );
		add_role( 'wholesale', 'Wholesale' );
		// WooCommerce's own caps for the product post type; the test install may not have granted them.
		foreach ( array( 'edit_products', 'edit_published_products', 'edit_others_products', 'publish_products' ) as $cap ) {
			get_role( 'administrator' )->add_cap( $cap );
		}
		update_option( 'perfwhole_roles', array( 'wholesale' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->clear_errors();
	}

	public function tear_down() {
		update_option( 'woocommerce_price_decimal_sep', $this->saved_separators['decimal'] );
		update_option( 'woocommerce_price_thousand_sep', $this->saved_separators['thousand'] );
		remove_role( 'wholesale' );
		foreach ( array( 'edit_products', 'edit_published_products', 'edit_others_products', 'publish_products' ) as $cap ) {
			get_role( 'administrator' )->remove_cap( $cap );
		}
		delete_option( 'perfwhole_roles' );
		$_POST = array();
		$this->clear_errors();
		parent::tear_down();
	}

	private static function row( $qty, string $price ): array {
		return array(
			'qty'   => $qty,
			'price' => $price,
		);
	}

	private function clear_errors(): void {
		delete_option( 'woocommerce_meta_box_errors' );
		$prop = new \ReflectionProperty( WC_Admin_Meta_Boxes::class, 'meta_box_errors' );
		$prop->setAccessible( true );
		$prop->setValue( null, array() );
	}

	private function errors(): string {
		$prop = new \ReflectionProperty( WC_Admin_Meta_Boxes::class, 'meta_box_errors' );
		$prop->setAccessible( true );
		return implode( ' | ', (array) $prop->getValue() );
	}

	private function product( string $regular = '100' ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_regular_price( $regular );
		$product->save();
		return $product;
	}

	private function post( array $price = array(), array $breaks = array(), bool $nonce = true ): void {
		$_POST = array(
			'woocommerce_meta_nonce' => $nonce ? wp_create_nonce( 'woocommerce_save_data' ) : 'bad',
			'perfwhole_price'        => $price,
			'perfwhole_breaks'       => $breaks,
		);
	}

	private function save( $product ): void {
		ProductFields::save( $product );
		$product->save();
	}

	public function test_saves_a_role_price_and_keeps_the_regular_price() {
		$product = $this->product();
		$this->post( array( 'wholesale' => '80' ) );
		$this->save( $product );

		$this->assertSame( array( 'wholesale' => '80' ), Store::prices( $product->get_id() ) );
		$this->assertSame( '100', get_post_meta( $product->get_id(), '_regular_price', true ) );
	}

	public function test_a_stored_price_is_shown_localized_and_round_trips_on_a_comma_store() {
		include_once WC_ABSPATH . 'includes/admin/wc-meta-box-functions.php';
		update_option( 'woocommerce_price_decimal_sep', ',' );
		update_option( 'woocommerce_price_thousand_sep', '.' );
		$product = $this->product();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80.5' ) );

		$GLOBALS['product_object'] = wc_get_product( $product->get_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		ob_start();
		ProductFields::render();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'value="80,5"', $html );

		// Post back the value the merchant saw: an untouched save must keep 80.5.
		$this->post( array( 'wholesale' => '80,5' ) );
		$this->save( wc_get_product( $product->get_id() ) );
		$this->assertSame( array( 'wholesale' => '80.5' ), Store::prices( $product->get_id() ) );
	}

	public function test_bad_amounts_are_not_stored_and_the_old_value_stays() {
		$product = $this->product();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '70' ) );
		foreach ( array( '-5', 'abc', '12.345' ) as $bad ) {
			$this->clear_errors();
			$this->post( array( 'wholesale' => $bad ) );
			$product = wc_get_product( $product->get_id() );
			$this->save( $product );
			$this->assertSame( array( 'wholesale' => '70' ), Store::prices( $product->get_id() ), $bad );
			$this->assertStringContainsString( 'Wholesale price was not saved', $this->errors() );
		}
	}

	public function test_zero_is_saved_with_the_free_warning() {
		$product = $this->product();
		$this->post( array( 'wholesale' => '0' ) );
		$this->save( $product );
		$this->assertSame( array( 'wholesale' => '0' ), Store::prices( $product->get_id() ) );
		$this->assertStringContainsString( 'Wholesale price is 0: Wholesale customers get this product free.', $this->errors() );
	}

	public function test_breaks_are_stored_sorted() {
		$product = $this->product();
		$this->post(
			array(),
			array(
				'wholesale' => array(
					self::row( '48', '65' ),
					self::row( '12', '72' ),
					self::row( '', '' ),
				),
			)
		);
		$this->save( $product );
		$this->assertSame(
			array(
				'wholesale' => array(
					self::row( 12, '72' ),
					self::row( 48, '65' ),
				),
			),
			Store::breaks( $product->get_id() )
		);
	}

	public function test_bad_break_rows_are_rejected_naming_the_row() {
		$cases = array(
			array( array( self::row( '0', '5' ) ), 'row 1: the quantity must be a whole number' ),
			array( array( self::row( '5', '5' ), self::row( '5', '4' ) ), 'row 2: quantity 5 is used twice' ),
			array( array( self::row( '5', '5' ), self::row( '10', '6' ) ), 'row 2: the price is above the row before it' ),
			array( array( self::row( '5', 'abc' ) ), 'row 1:' ),
		);
		foreach ( $cases as $case ) {
			$this->clear_errors();
			$product = $this->product();
			$this->post( array(), array( 'wholesale' => $case[0] ) );
			$this->save( $product );
			$this->assertSame( array(), Store::breaks( $product->get_id() ) );
			$this->assertStringContainsString( 'Quantity breaks for Wholesale were not saved: ' . $case[1], $this->errors() );
		}
	}

	public function test_nothing_is_saved_without_capability_or_nonce() {
		$product = $this->product();
		$this->post( array( 'wholesale' => '80' ), array(), false );
		$this->save( $product );
		$this->assertSame( array(), Store::prices( $product->get_id() ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->post( array( 'wholesale' => '80' ) );
		$this->save( $product );
		$this->assertSame( array(), Store::prices( $product->get_id() ) );
	}

	public function test_unlisted_role_value_survives_and_grouped_saves_nothing() {
		$product = $this->product();
		Store::save_prices( $product->get_id(), array( 'contractor' => '60' ) );
		$this->post( array( 'wholesale' => '80' ) );
		$this->save( wc_get_product( $product->get_id() ) );
		$expected = array(
			'contractor' => '60',
			'wholesale'  => '80',
		);
		$this->assertSame( $expected, Store::prices( $product->get_id() ) );

		$grouped = new WC_Product_Grouped();
		$grouped->save();
		$this->save( $grouped );
		$this->assertSame( array(), Store::prices( $grouped->get_id() ) );

		ob_start();
		$GLOBALS['product_object'] = $grouped; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		ProductFields::render();
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_a_save_costs_at_most_two_more_queries() {
		global $wpdb;
		$plain = $this->product();
		$ours  = $this->product();
		$plain = wc_get_product( $plain->get_id() );
		$ours  = wc_get_product( $ours->get_id() );
		$plain->set_regular_price( '101' );
		$ours->set_regular_price( '101' );

		$start = $wpdb->num_queries;
		$plain->save();
		$base = $wpdb->num_queries - $start;

		$this->post(
			array( 'wholesale' => '80' ),
			array( 'wholesale' => array( self::row( '10', '70' ), self::row( '20', '60' ) ) )
		);
		$start = $wpdb->num_queries;
		ProductFields::save( $ours );
		$ours->save();
		$with = $wpdb->num_queries - $start;

		$this->assertLessThanOrEqual( $base + 2, $with );
	}

	/**
	 * Post the list price field, as the screen does: the field is always posted, blank or not.
	 *
	 * @param string $value Typed value.
	 * @param bool   $nonce Whether the nonce is valid.
	 */
	private function post_list_price( string $value, bool $nonce = true ): void {
		$_POST = array(
			'woocommerce_meta_nonce' => $nonce ? wp_create_nonce( 'woocommerce_save_data' ) : 'bad',
			'perfwhole_list_price'   => $value,
		);
	}

	public function test_list_price_is_saved_and_the_regular_price_is_unchanged() {
		$product = $this->product();
		$this->post_list_price( '120' );
		$this->save( $product );

		$this->assertSame( '120', Store::list_price( $product->get_id() ) );
		$this->assertSame( '100', get_post_meta( $product->get_id(), '_regular_price', true ) );
		$this->assertSame( '100', get_post_meta( $product->get_id(), '_price', true ) );
	}

	public function test_a_blank_list_price_deletes_the_meta() {
		$product = $this->product();
		$this->post_list_price( '120' );
		$this->save( $product );
		$this->post_list_price( '' );
		$this->save( wc_get_product( $product->get_id() ) );

		$this->assertNull( Store::list_price( $product->get_id() ) );
		$this->assertFalse( metadata_exists( 'post', $product->get_id(), Store::META_LIST_PRICE ) );
	}

	public function test_a_bad_list_price_is_rejected_and_the_old_value_stays() {
		$product = $this->product();
		Store::save_list_price( $product->get_id(), '120' );
		foreach ( array( '-5', 'abc', '12.345' ) as $bad ) {
			$this->clear_errors();
			$this->post_list_price( $bad );
			$this->save( wc_get_product( $product->get_id() ) );
			$this->assertStringContainsString( 'List price was not saved: enter a number of 0 or more with up to 2 decimals.', $this->errors() );
			$this->assertSame( '120', Store::list_price( $product->get_id() ) );
		}
	}

	public function test_a_list_price_shows_localized_and_round_trips_on_a_comma_store() {
		include_once WC_ABSPATH . 'includes/admin/wc-meta-box-functions.php';
		update_option( 'woocommerce_price_decimal_sep', ',' );
		update_option( 'woocommerce_price_thousand_sep', '.' );
		$product = $this->product();
		Store::save_list_price( $product->get_id(), '120.5' );

		$GLOBALS['product_object'] = wc_get_product( $product->get_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		ob_start();
		ProductFields::render();
		$this->assertStringContainsString( 'value="120,5"', ob_get_clean() );

		$this->post_list_price( '120,5' );
		$this->save( wc_get_product( $product->get_id() ) );
		$this->assertSame( '120.5', Store::list_price( $product->get_id() ) );
	}

	public function test_nothing_is_saved_for_a_list_price_without_capability_or_nonce() {
		$product = $this->product();
		$this->post_list_price( '120', false );
		$this->save( $product );
		$this->assertNull( Store::list_price( $product->get_id() ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->post_list_price( '120' );
		$this->save( $product );
		$this->assertNull( Store::list_price( $product->get_id() ) );
	}
}
