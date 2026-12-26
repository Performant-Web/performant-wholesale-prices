<?php
/**
 * Admin\VariationFields on a variation (SPEC §8 F3, F4).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Admin\VariationFields;
use Performant\WholesalePrices\Prices\Store;
use WC_Admin_Meta_Boxes;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Covers the stored values, the messages, the placeholder and who may save.
 */
class VariationFieldsTest extends WP_UnitTestCase {

	/**
	 * The store's decimal and thousand separators, restored in tear_down().
	 *
	 * @var array<string, string|false>
	 */
	private array $saved_separators = array();

	/**
	 * Parent variable product ID.
	 *
	 * @var int
	 */
	private int $parent_id = 0;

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
		foreach ( array( 'edit_products', 'edit_published_products', 'edit_others_products', 'publish_products' ) as $cap ) {
			get_role( 'administrator' )->add_cap( $cap );
		}
		update_option( 'perfwhole_roles', array( 'wholesale' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$parent = new WC_Product_Variable();
		$parent->save();
		$this->parent_id = $parent->get_id();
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

	private function variation(): WC_Product_Variation {
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $this->parent_id );
		$variation->set_regular_price( '100' );
		$variation->save();
		return $variation;
	}

	private function post( array $price = array(), array $breaks = array(), bool $nonce = true ): void {
		$_POST = array(
			'security'                   => $nonce ? wp_create_nonce( 'save-variations' ) : 'bad',
			'perfwhole_variation_price'  => array( 0 => $price ),
			'perfwhole_variation_breaks' => array( 0 => $breaks ),
		);
	}

	private function save( WC_Product_Variation $variation ): void {
		VariationFields::save_variation( $variation, 0 );
		$variation->save();
	}

	public function test_a_blank_variation_stores_nothing_and_prices_are_untouched() {
		$a = $this->variation();
		$b = $this->variation();
		$this->post( array( 'wholesale' => '80' ) );
		$this->save( $a );
		$this->post( array( 'wholesale' => '' ) );
		$this->save( $b );

		$this->assertSame( array( 'wholesale' => '80' ), Store::prices( $a->get_id() ) );
		$this->assertSame( '', get_post_meta( $b->get_id(), Store::META_PRICES, true ) );
		foreach ( array( $a, $b ) as $v ) {
			$this->assertSame( '100', get_post_meta( $v->get_id(), '_regular_price', true ) );
			$this->assertSame( '100', get_post_meta( $v->get_id(), '_price', true ) );
		}
	}

	public function test_breaks_are_stored_sorted_and_bad_input_is_rejected_with_the_prefix() {
		$v = $this->variation();
		$this->post(
			array(),
			array(
				'wholesale' => array(
					array(
						'qty'   => '48',
						'price' => '65',
					),
					array(
						'qty'   => '12',
						'price' => '72',
					),
				),
			)
		);
		$this->save( $v );
		$stored = Store::breaks( $v->get_id() );
		$this->assertSame( 12, $stored['wholesale'][0]['qty'] );
		$this->assertSame( 48, $stored['wholesale'][1]['qty'] );

		$this->clear_errors();
		$this->post( array( 'wholesale' => 'abc' ) );
		$this->save( wc_get_product( $v->get_id() ) );
		$this->assertStringContainsString( 'Variation #' . $v->get_id() . ': Wholesale price was not saved', $this->errors() );
		$this->clear_errors();
		$this->post(
			array(),
			array(
				'wholesale' => array(
					array(
						'qty'   => '0',
						'price' => '5',
					),
				),
			)
		);
		$this->save( wc_get_product( $v->get_id() ) );
		$this->assertStringContainsString( 'Variation #' . $v->get_id() . ': Quantity breaks for Wholesale were not saved', $this->errors() );
		$this->assertSame( $stored, Store::breaks( $v->get_id() ) );
	}

	public function test_a_rejected_amount_keeps_the_earlier_price() {
		$v = $this->variation();
		Store::save_prices( $v->get_id(), array( 'wholesale' => '80' ) );
		foreach ( array( 'abc', '-5' ) as $bad ) {
			$this->clear_errors();
			$this->post( array( 'wholesale' => $bad ) );
			$this->save( wc_get_product( $v->get_id() ) );
			$this->assertStringContainsString( 'Variation #' . $v->get_id() . ': Wholesale price was not saved', $this->errors() );
			$this->assertSame( array( 'wholesale' => '80' ), Store::prices( $v->get_id() ) );
		}
	}

	public function test_rising_and_duplicate_break_rows_are_rejected_with_their_texts() {
		$v     = $this->variation();
		$cases = array(
			'row 2: the price is above the row before it.' => array( array( '10', '50' ), array( '20', '60' ) ),
			'row 2: quantity 10 is used twice.'            => array( array( '10', '50' ), array( '10', '40' ) ),
		);
		foreach ( $cases as $text => $rows ) {
			$this->clear_errors();
			$this->post(
				array(),
				array(
					'wholesale' => array(
						array(
							'qty'   => $rows[0][0],
							'price' => $rows[0][1],
						),
						array(
							'qty'   => $rows[1][0],
							'price' => $rows[1][1],
						),
					),
				)
			);
			$this->save( wc_get_product( $v->get_id() ) );
			$this->assertStringContainsString( 'Variation #' . $v->get_id() . ': Quantity breaks for Wholesale were not saved: ' . $text, $this->errors() );
			$this->assertSame( array(), Store::breaks( $v->get_id() ) );
		}
	}

	public function test_a_stored_variation_price_is_shown_localized_and_round_trips_on_a_comma_store() {
		include_once WC_ABSPATH . 'includes/admin/wc-meta-box-functions.php';
		update_option( 'woocommerce_price_decimal_sep', ',' );
		update_option( 'woocommerce_price_thousand_sep', '.' );
		$v = $this->variation();
		Store::save_prices( $v->get_id(), array( 'wholesale' => '80.5' ) );

		ob_start();
		VariationFields::render_variation( 0, array(), get_post( $v->get_id() ) );
		$this->assertStringContainsString( 'value="80,5"', ob_get_clean() );

		$this->post( array( 'wholesale' => '80,5' ) );
		$this->save( wc_get_product( $v->get_id() ) );
		$this->assertSame( array( 'wholesale' => '80.5' ), Store::prices( $v->get_id() ) );
	}

	public function test_placeholder_shows_the_product_price_or_store_price() {
		include_once WC_ABSPATH . 'includes/admin/wc-meta-box-functions.php';
		$v    = $this->variation();
		$post = get_post( $v->get_id() );
		ob_start();
		VariationFields::render_variation( 0, array(), $post );
		$this->assertStringContainsString( 'placeholder="Store price"', ob_get_clean() );

		Store::save_prices( $this->parent_id, array( 'wholesale' => '80' ) );
		ob_start();
		VariationFields::render_variation( 0, array(), $post );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'placeholder="Product price: 80"', $html );
		$this->assertStringContainsString( 'Uses the product&#039;s quantity breaks', $html );
	}

	public function test_a_customer_stores_nothing_and_unlisted_roles_survive() {
		$v = $this->variation();
		Store::save_prices( $v->get_id(), array( 'dealer' => '60' ) );
		$this->post( array( 'wholesale' => '80' ) );
		$this->save( wc_get_product( $v->get_id() ) );
		$this->assertSame(
			array(
				'dealer'    => '60',
				'wholesale' => '80',
			),
			Store::prices( $v->get_id() )
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->post( array( 'wholesale' => '1' ) );
		$this->save( wc_get_product( $v->get_id() ) );
		$this->assertSame( '80', Store::prices( $v->get_id() )['wholesale'] );
	}

	/**
	 * Post the variation list price, as the screen does: the field is always posted, blank or not.
	 *
	 * @param string $value Typed value.
	 * @param bool   $nonce Whether the nonce is valid.
	 */
	private function post_list_price( string $value, bool $nonce = true ): void {
		$_POST = array(
			'security'                       => $nonce ? wp_create_nonce( 'save-variations' ) : 'bad',
			'perfwhole_variation_list_price' => array( 0 => $value ),
		);
	}

	public function test_a_variation_list_price_is_saved_and_the_regular_price_is_unchanged() {
		$v = $this->variation();
		$this->post_list_price( '120' );
		$this->save( $v );

		$this->assertSame( '120', Store::list_price( $v->get_id() ) );
		$this->assertSame( '100', get_post_meta( $v->get_id(), '_regular_price', true ) );
		$this->assertSame( '100', get_post_meta( $v->get_id(), '_price', true ) );
	}

	public function test_a_blank_variation_list_price_stores_nothing() {
		$v = $this->variation();
		$this->post_list_price( '' );
		$this->save( $v );
		$this->assertNull( Store::list_price( $v->get_id() ) );
	}

	public function test_a_bad_variation_list_price_is_rejected_with_the_prefix_and_the_old_value_stays() {
		$v = $this->variation();
		Store::save_list_price( $v->get_id(), '120' );
		foreach ( array( '-5', 'abc', '12.345' ) as $bad ) {
			$this->clear_errors();
			$this->post_list_price( $bad );
			$this->save( wc_get_product( $v->get_id() ) );
			$this->assertStringContainsString( 'Variation #' . $v->get_id() . ': List price was not saved: enter a number of 0 or more with up to 2 decimals.', $this->errors() );
			$this->assertSame( '120', Store::list_price( $v->get_id() ) );
		}
	}

	public function test_the_variation_list_price_field_is_shown_with_its_stored_value() {
		include_once WC_ABSPATH . 'includes/admin/wc-meta-box-functions.php';
		$v = $this->variation();
		Store::save_list_price( $v->get_id(), '120' );

		ob_start();
		VariationFields::render_variation( 0, array(), get_post( $v->get_id() ) );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'name="perfwhole_variation_list_price[0]"', $html );
		$this->assertStringContainsString( 'value="120"', $html );
	}

	public function test_nothing_is_saved_for_a_variation_list_price_without_capability_or_nonce() {
		$v = $this->variation();
		$this->post_list_price( '120', false );
		$this->save( $v );
		$this->assertNull( Store::list_price( $v->get_id() ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->post_list_price( '120' );
		$this->save( $v );
		$this->assertNull( Store::list_price( $v->get_id() ) );
	}
}
