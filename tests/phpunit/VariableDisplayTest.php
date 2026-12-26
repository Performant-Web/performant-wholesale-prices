<?php
/**
 * Prices\Display for variable products: ranges and variation data (SPEC F3, F5, L3).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Display;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Product_Attribute;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Variation A (regular 100, wholesale 80) and B (regular 90, no dealer price).
 */
class VariableDisplayTest extends WP_UnitTestCase {

	/**
	 * Parent id.
	 *
	 * @var int
	 */
	private $parent_id;

	/**
	 * Variation ids, A then B.
	 *
	 * @var int[]
	 */
	private $variations = array();

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		add_role( 'contractor', 'Contractor' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		Display::register();

		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'a', 'b' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Shirt' );
		$parent->set_status( 'publish' );
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		$this->parent_id = $parent->get_id();
		$sizes           = array(
			'a' => '100',
			'b' => '90',
		);
		foreach ( $sizes as $size => $regular ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $this->parent_id );
			$variation->set_attributes( array( 'size' => $size ) );
			$variation->set_regular_price( $regular );
			$variation->set_status( 'publish' );
			$variation->save();
			$this->variations[] = $variation->get_id();
		}
		Store::save_prices( $this->variations[0], array( 'wholesale' => '80' ) );
		WC_Product_Variable::sync( $this->parent_id );
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		delete_option( RoleList::OPTION );
		remove_role( 'wholesale' );
		remove_role( 'contractor' );
		parent::tear_down();
	}

	/**
	 * Log in as a user with a role.
	 *
	 * @param string $role Role.
	 */
	private function login( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * The displayed range as array( min, max ).
	 */
	private function range(): array {
		wp_cache_flush();
		$prices = wc_get_product( $this->parent_id )->get_variation_prices( true )['price'];
		return array( (float) min( $prices ), (float) max( $prices ) );
	}

	public function test_ranges_per_viewer() {
		$this->login( 'wholesale' );
		$this->assertSame( array( 80.0, 90.0 ), $this->range() );
		wp_set_current_user( 0 );
		$this->assertSame( array( 90.0, 100.0 ), $this->range() );
		$this->login( 'contractor' );
		$this->assertSame( array( 90.0, 100.0 ), $this->range() );
	}

	public function test_product_level_amount_is_inherited() {
		Store::save_prices( $this->parent_id, array( 'wholesale' => '85' ) );
		$this->login( 'wholesale' );
		$this->assertSame( array( 80.0, 85.0 ), $this->range() );
	}

	public function test_dealer_range_html_has_no_strike_through() {
		$this->login( 'wholesale' );
		wp_cache_flush();
		$html = wc_get_product( $this->parent_id )->get_price_html();
		$this->assertStringNotContainsString( '<del', $html );
	}

	/**
	 * The decoded data-product_variations JSON of the product, as a string.
	 */
	private function variation_json(): string {
		wp_cache_flush();
		$product = wc_get_product( $this->parent_id );
		return (string) wp_json_encode( $product->get_available_variations() );
	}

	public function test_variation_data_holds_only_the_viewers_price() {
		$this->login( 'wholesale' );
		$data = json_decode( $this->variation_json(), true );
		$this->assertEquals( 80, $data[0]['display_price'] );
		$this->assertEquals( 90, $data[1]['display_price'] );

		foreach ( array( 'contractor', null ) as $role ) {
			null === $role ? wp_set_current_user( 0 ) : $this->login( $role );
			$json = $this->variation_json();
			$this->assertDoesNotMatchRegularExpression( '/(?<![\d.])80(\.0+)?(?![\d.])/', $json );
		}
	}

	/**
	 * SPEC §7 "Was" rule: a dealer's variation shows their own price as the regular price, so no strike-through.
	 */
	public function test_dealer_variation_regular_price_is_their_own_price() {
		$this->login( 'wholesale' );
		$data = json_decode( $this->variation_json(), true );
		$this->assertEquals( 80, $data[0]['display_regular_price'] );
		$this->assertEquals( 90, $data[1]['display_regular_price'] );

		wp_set_current_user( 0 );
		$data = json_decode( $this->variation_json(), true );
		$this->assertEquals( 100, $data[0]['display_regular_price'] );
	}

	public function test_no_cross_role_reuse_of_the_variation_prices_cache() {
		$this->login( 'wholesale' );
		wp_cache_flush();
		wc_get_product( $this->parent_id )->get_variation_prices( true );
		wp_set_current_user( 0 );
		$prices = wc_get_product( $this->parent_id )->get_variation_prices( true )['price'];
		$this->assertSame( array( 90.0, 100.0 ), array( (float) min( $prices ), (float) max( $prices ) ) );
	}
}
