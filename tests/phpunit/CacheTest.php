<?php
/**
 * Prices\Cache: price caches that differ by role set, and private dealer pages (L1, L12).
 *
 * @package Performant\WholesalePrices
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the tests apply core and WooCommerce filters.

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Cache;
use Performant\WholesalePrices\Prices\Display;
use Performant\WholesalePrices\Prices\Rules;
use Performant\WholesalePrices\Prices\Store;
use WC_Product_Variable;
use WP_UnitTestCase;

/**
 * Covers the variation prices hash, the range transient, its invalidation and the page headers.
 */
class CacheTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		add_role( 'contractor', 'Contractor' );
		update_option( 'perfwhole_roles', array( 'wholesale', 'contractor' ) );
		Cache::register();
	}

	private function user( array $roles ): int {
		$id   = self::factory()->user->create();
		$user = get_userdata( $id );
		foreach ( $roles as $i => $role ) {
			0 === $i ? $user->set_role( $role ) : $user->add_role( $role );
		}
		return $id;
	}

	private function variable_product(): WC_Product_Variable {
		$product = new WC_Product_Variable();
		$product->set_name( 'Cached' );
		$product->save();
		return $product;
	}

	/**
	 * Must run before the dealer test: DONOTCACHEPAGE cannot be undefined once set.
	 */
	public function test_a_visitor_page_is_not_marked_private() {
		wp_set_current_user( 0 );
		Cache::mark_dealer_page_private();
		$headers = apply_filters( 'wp_headers', array( 'X-Test' => '1' ) );
		$this->assertSame( array( 'X-Test' => '1' ), $headers );
		$this->assertFalse( defined( 'DONOTCACHEPAGE' ) );
	}

	public function test_the_prices_hash_differs_by_role_set() {
		$product = $this->variable_product();
		$base    = array( 'a', 'b' );
		$hash    = static function () use ( $base, $product ) {
			return apply_filters( 'woocommerce_get_variation_prices_hash', $base, $product, true );
		};

		wp_set_current_user( 0 );
		$this->assertSame( $base, $hash() );

		wp_set_current_user( $this->user( array( 'wholesale' ) ) );
		$wholesale = $hash();
		wp_set_current_user( $this->user( array( 'contractor' ) ) );
		$contractor = $hash();
		$this->assertNotSame( $base, $wholesale );
		$this->assertNotSame( $wholesale, $contractor );

		wp_set_current_user( $this->user( array( 'wholesale', 'contractor' ) ) );
		$one = $hash();
		wp_set_current_user( $this->user( array( 'contractor', 'wholesale' ) ) );
		$this->assertSame( $one, $hash() );
	}

	public function test_range_computes_once_per_role_set_and_again_after_changes() {
		$product = $this->variable_product();
		$id      = $product->get_id();
		$calls   = 0;
		$compute = static function () use ( &$calls ) {
			++$calls;
			return array(
				'min' => '5',
				'max' => '9',
			);
		};

		Cache::range( $product, array( 'wholesale' ), $compute );
		$again = Cache::range( $product, array( 'wholesale' ), $compute );
		$this->assertSame( '9', $again['max'] );
		$this->assertSame( 1, $calls );

		Cache::range( $product, array( 'contractor' ), $compute );
		$this->assertSame( 2, $calls );

		Store::save_prices( $id, array( 'wholesale' => '4' ) );
		wc_delete_product_transients( $id );
		Cache::range( $product, array( 'wholesale' ), $compute );
		$this->assertSame( 3, $calls );

		update_option( 'perfwhole_roles', array( 'wholesale' ) );
		Cache::range( $product, array( 'wholesale' ), $compute );
		$this->assertSame( 4, $calls );
	}

	public function test_saving_a_variation_clears_the_parent_cache() {
		$product   = $this->variable_product();
		$variation = self::factory()->post->create(
			array(
				'post_type'   => 'product_variation',
				'post_parent' => $product->get_id(),
			)
		);
		$calls     = 0;
		$compute   = static function () use ( &$calls ) {
			++$calls;
			return array(
				'min' => '1',
				'max' => '2',
			);
		};
		Cache::range( $product, array( 'wholesale' ), $compute );
		wc_delete_product_transients( $variation );
		Cache::range( $product, array( 'wholesale' ), $compute );
		$this->assertSame( 2, $calls );
	}

	public function test_no_option_of_ours_is_created() {
		global $wpdb;
		$product = $this->variable_product();
		$compute = static fn() => array( 'min' => '1' );
		Cache::range( $product, array( 'wholesale' ), $compute );
		update_option( 'perfwhole_roles', array( 'wholesale' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- reading option names in a test.
		$names = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'perfwhole\\_%'" );
		$this->assertSame( array( 'perfwhole_roles' ), $names );
	}

	/**
	 * Last: it defines DONOTCACHEPAGE for the rest of the process.
	 */
	public function test_a_dealer_page_is_private_and_not_cached() {
		wp_set_current_user( $this->user( array( 'wholesale' ) ) );
		Cache::mark_dealer_page_private();
		$headers = apply_filters( 'wp_headers', array() );
		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) );
		$this->assertStringContainsString( 'private', $headers['Cache-Control'] );
		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] );
	}

	public function test_percent_changes_make_the_stored_range_stale() {
		$product = $this->variable_product();
		$calls   = 0;
		$compute = static function () use ( &$calls ) {
			++$calls;
			return array( 'min' => '1' );
		};
		$read    = static function () use ( $product, $compute ) {
			Cache::range( $product, array( 'wholesale' ), $compute );
		};
		$read();
		$read();
		$this->assertSame( 1, $calls );

		Rules::save_global( array( 'wholesale' => '5' ) );
		$read();
		$this->assertSame( 2, $calls, 'a new global percent' );
		Rules::save_global( array( 'wholesale' => '6' ) );
		$read();
		$this->assertSame( 3, $calls, 'a changed global percent' );

		$term = (int) wp_insert_term( 'Tools', 'product_cat' )['term_id'];
		Rules::save_category( $term, array( 'wholesale' => '10' ) );
		$read();
		$this->assertSame( 4, $calls, 'a new category percent' );
		Rules::save_category( $term, array( 'wholesale' => '12' ) );
		$read();
		$this->assertSame( 5, $calls, 'a changed category percent' );
		Rules::save_category( $term, array( 'wholesale' => '' ) );
		$read();
		$this->assertSame( 6, $calls, 'a removed category percent' );
		$read();
		$this->assertSame( 6, $calls );
		update_term_meta( $term, 'unrelated', '1' );
		$read();
		$this->assertSame( 6, $calls, 'other term meta leaves the cache alone' );
		delete_option( Rules::OPTION_GLOBAL );
	}

	public function test_a_dealers_variable_range_follows_percent_and_category_changes() {
		Display::register();
		$term_a = (int) wp_insert_term( 'Tools', 'product_cat' )['term_id'];
		$term_b = (int) wp_insert_term( 'Other', 'product_cat' )['term_id'];
		Rules::save_category( $term_a, array( 'wholesale' => '10' ) );
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'a' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$product = new WC_Product_Variable();
		$product->set_status( 'publish' );
		$product->set_attributes( array( $attribute ) );
		$product->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $product->get_id() );
		$variation->set_attributes( array( 'size' => 'a' ) );
		$variation->set_regular_price( '100' );
		$variation->set_status( 'publish' );
		$variation->save();
		WC_Product_Variable::sync( $product->get_id() );

		wp_set_current_user( $this->user( array( 'wholesale' ) ) );
		$max = function () use ( $product ): string {
			$prices = wc_get_product( $product->get_id() )->get_variation_prices( true )['price'];
			return (string) max( $prices );
		};

		$this->assertEqualsWithDelta( 100.0, (float) $max(), 0.001, 'no percent applies yet' );
		$product->set_category_ids( array( $term_a ) );
		$product->save();
		$this->assertEqualsWithDelta( 90.0, (float) $max(), 0.001, 'the product moved into the category' );
		Rules::save_category( $term_a, array( 'wholesale' => '20' ) );
		$this->assertEqualsWithDelta( 80.0, (float) $max(), 0.001, 'the category percent changed' );
		$product->set_category_ids( array( $term_b ) );
		$product->save();
		$this->assertEqualsWithDelta( 100.0, (float) $max(), 0.001, 'the product left the category' );
		Rules::save_global( array( 'wholesale' => '5' ) );
		$this->assertEqualsWithDelta( 95.0, (float) $max(), 0.001, 'the global percent changed' );
		delete_option( Rules::OPTION_GLOBAL );
		delete_option( Rules::OPTION_CATEGORIES );
	}
}
