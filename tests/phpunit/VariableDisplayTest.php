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
		remove_role( 'vip' );
		delete_option( 'woocommerce_hide_out_of_stock_items' );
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

	/**
	 * Log in as a role, or as a visitor when null, and return one variation field for each variation, in order.
	 *
	 * @param string      $field display_price or display_regular_price.
	 * @param string|null $role  Role, or null for a visitor.
	 * @return float[]
	 */
	private function displayed( string $field, ?string $role ): array {
		null === $role ? wp_set_current_user( 0 ) : $this->login( $role );
		$data = json_decode( $this->variation_json(), true );
		return array_map( 'floatval', array_column( $data, $field ) );
	}

	public function test_variation_data_holds_only_the_viewers_price() {
		$this->assertSame( array( 80.0, 90.0 ), $this->displayed( 'display_price', 'wholesale' ) );
		$this->assertSame( array( 100.0, 90.0 ), $this->displayed( 'display_price', 'contractor' ) );
		$this->assertSame( array( 100.0, 90.0 ), $this->displayed( 'display_price', null ) );
	}

	/**
	 * The regular price for a visitor and a contractor is the store's. A dealer's is not asserted: see #37.
	 */
	public function test_variation_regular_price_is_the_store_price_for_non_dealers() {
		$this->assertSame( array( 100.0, 90.0 ), $this->displayed( 'display_regular_price', 'contractor' ) );
		$this->assertSame( array( 100.0, 90.0 ), $this->displayed( 'display_regular_price', null ) );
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

	public function test_dealer_variation_on_sale_shows_no_list_price() {
		$variation = wc_get_product( $this->variations[0] );
		$variation->set_sale_price( '70' );
		$variation->save();
		$this->login( 'wholesale' );
		$data = json_decode( $this->variation_json(), true );
		$this->assertEquals( 70, $data[0]['display_price'] );
		$this->assertEquals( $data[0]['display_price'], $data[0]['display_regular_price'] );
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

		// The cache holds the dealer's and the visitor's prices of variation A side by side, under different hashes.
		$cached = json_decode( (string) get_transient( 'wc_var_prices_' . $this->parent_id ), true );
		$first  = array_map( fn( $entry ) => $entry['price'][ $this->variations[0] ], (array) $cached );
		$this->assertEqualsCanonicalizing( array( '80.00', '100.00' ), array_values( array_unique( $first ) ) );
	}

	/**
	 * The hash WooCommerce keys its variation-prices cache by, as the viewer's role set changes the key (L12).
	 */
	public function test_prices_hash_keys_the_dealer_role_set() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook, read here to test our filter on it.
		$visitor_hash = apply_filters( 'woocommerce_get_variation_prices_hash', array( 'display' ) );
		$this->login( 'wholesale' );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook, read here to test our filter on it.
		$dealer_hash = apply_filters( 'woocommerce_get_variation_prices_hash', array( 'display' ) );
		$this->assertArrayNotHasKey( 'perfwhole_roles', $visitor_hash );
		$this->assertSame( array( 'wholesale' ), $dealer_hash['perfwhole_roles'] );
	}

	/**
	 * A variable product: A (100, dealer 80, in stock), B (120, dealer 60, out of stock), C (110, dealer 90, in stock).
	 *
	 * @return array{0: int, 1: int} The parent id and B's id.
	 */
	private function out_of_stock_fixture(): array {
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'a', 'b', 'c' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Coat' );
		$parent->set_status( 'publish' );
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		$rows = array(
			'a' => array( '100', '80', 'instock' ),
			'b' => array( '120', '60', 'outofstock' ),
			'c' => array( '110', '90', 'instock' ),
		);

		$b_id = 0;
		foreach ( $rows as $size => $row ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $parent->get_id() );
			$variation->set_attributes( array( 'size' => $size ) );
			$variation->set_regular_price( $row[0] );
			$variation->set_stock_status( $row[2] );
			$variation->set_status( 'publish' );
			$variation->save();
			Store::save_prices( $variation->get_id(), array( 'wholesale' => $row[1] ) );
			if ( 'b' === $size ) {
				$b_id = $variation->get_id();
			}
		}
		// A second dealer role on B, lower than the wholesale 60: it must never reach a wholesale viewer.
		add_role( 'vip', 'VIP' );
		update_option( RoleList::OPTION, array( 'wholesale', 'vip' ) );
		Store::save_prices( $b_id, array( 'vip' => '50' ) );
		WC_Product_Variable::sync( $parent->get_id() );
		return array( $parent->get_id(), $b_id );
	}

	/**
	 * With WooCommerce's hide-out-of-stock setting off, a dealer's range counts the out-of-stock variation B (60);
	 * on, it does not (F3 criterion 3). A visitor's range follows the same setting.
	 */
	public function test_dealer_range_with_one_variation_out_of_stock_follows_hide_setting() {
		list( $parent_id, $b_id ) = $this->out_of_stock_fixture();
		$range                    = function () use ( $parent_id ): array {
			wp_cache_flush();
			$prices = wc_get_product( $parent_id )->get_variation_prices( true )['price'];
			return array( (float) min( $prices ), (float) max( $prices ) );
		};
		$cases                    = array(
			'no'  => array( array( 60.0, 90.0 ), array( 100.0, 120.0 ) ),
			'yes' => array( array( 80.0, 90.0 ), array( 100.0, 110.0 ) ),
		);
		foreach ( $cases as $hide => $expected ) {
			update_option( 'woocommerce_hide_out_of_stock_items', $hide );
			WC_Product_Variable::sync( $parent_id );

			$this->login( 'wholesale' );
			$this->assertSame( $expected[0], $range(), "dealer range, hide=$hide" );
			$this->assert_dealer_entry_for_b( $this->entry_for( $this->fetch_available_json( $parent_id ), $b_id ), $hide );

			wp_set_current_user( 0 );
			$this->assertSame( $expected[1], $range(), "visitor range, hide=$hide" );
			$visitor = $this->entry_for( $this->fetch_available_json( $parent_id ), $b_id );
			if ( 'no' === $hide ) {
				$this->assertNotNull( $visitor, "B shown for a visitor, hide=$hide" );
				$this->assertEquals( 120, $visitor['display_price'], "B's visitor price, hide=$hide" );
			} else {
				$this->assertNull( $visitor, "B hidden for a visitor, hide=$hide" );
			}
		}
	}

	/**
	 * B's entry for the dealer. Under hide=no it must exist, carry the dealer's 60 (not the vip's 50) and be out of stock;
	 * under hide=yes it must not exist.
	 *
	 * @param array|null $entry B's entry, or null when none was found.
	 * @param string     $hide  The hide setting, no or yes.
	 */
	private function assert_dealer_entry_for_b( ?array $entry, string $hide ): void {
		if ( 'no' !== $hide ) {
			$this->assertNull( $entry, "B hidden for a dealer, hide=$hide" );
			return;
		}
		$this->assertNotNull( $entry, "B shown for a dealer, hide=$hide" );
		$this->assertEquals( 60, $entry['display_price'], "B's dealer price, hide=$hide" );
		$this->assertEquals( 60, $entry['display_regular_price'], "B's dealer regular price, hide=$hide" );
		$this->assertFalse( $entry['is_in_stock'], "B out of stock, hide=$hide" );
	}

	/**
	 * The entry for one variation among the available variations, or null.
	 *
	 * @param array $available    Decoded available variations.
	 * @param int   $variation_id Variation id.
	 * @return array|null
	 */
	private function entry_for( array $available, int $variation_id ): ?array {
		foreach ( $available as $entry ) {
			if ( (int) $entry['variation_id'] === $variation_id ) {
				return $entry;
			}
		}
		return null;
	}

	/**
	 * The product's available variations, fresh from the cache.
	 *
	 * @param int $parent_id Parent id.
	 * @return array
	 */
	private function fetch_available( int $parent_id ): array {
		wp_cache_flush();
		return wc_get_product( $parent_id )->get_available_variations();
	}

	/**
	 * The available variations as the JSON a page receives, decoded.
	 *
	 * @param int $parent_id Parent id.
	 * @return array
	 */
	private function fetch_available_json( int $parent_id ): array {
		return json_decode( (string) wp_json_encode( $this->fetch_available( $parent_id ) ), true );
	}
}
