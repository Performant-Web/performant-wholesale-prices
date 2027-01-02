<?php
/**
 * One case per leak path L1 to L12 (SPEC §9 "Leak paths", §8 F13): as a visitor and as another role,
 * no dealer price, break table, list price or hidden price appears.
 *
 * @package Performant\WholesalePrices
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the tests apply core and WooCommerce filters.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride -- the tests set the template globals.
// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput, WordPress.DB.DirectDatabaseQuery -- test input and reads.

namespace Performant\WholesalePrices\Tests;

require_once __DIR__ . '/fixtures/leak-paths-fixture.php';

use Automattic\WooCommerce\Internal\StructuredData\ProductOpenGraphTags;
use Performant\WholesalePrices\Prices\Cache;
use Performant\WholesalePrices\Prices\Rules;
use Performant\WholesalePrices\Prices\Store;
use WC_Product_Variable;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * The fixture is in fixtures/leak-paths-fixture.php: Wholesale 81.37, from 12: 73.19, list 129.41, variation 82.53.
 */
class LeakPathsTest extends WP_UnitTestCase {

	use LeakPathsFixture;

	private const NEEDLES = array( '81.37', '73.19', '129.41', '82.53', 'Buy more, pay less' );

	public function set_up() {
		parent::set_up();
		$this->build_fixture();
	}

	public function tear_down() {
		$this->remove_fixture();
		unset( $_REQUEST['add-to-cart'], $_GET['s'] );
		parent::tear_down();
	}

	/**
	 * Run a path for each other viewer; $fetch returns the text, which must hold none of the needles.
	 *
	 * @param callable $fetch  Returns a string for the current user.
	 * @param string   $path   Path name for the message.
	 * @param string[] $absent Extra strings that must be absent.
	 */
	private function assert_clean_for_others( callable $fetch, string $path, array $absent = array() ): void {
		foreach ( $this->others() as $who => $uid ) {
			wp_set_current_user( $uid );
			WC()->cart->empty_cart();
			$text = (string) $fetch();
			foreach ( array_merge( self::NEEDLES, $absent ) as $needle ) {
				$this->assertStringNotContainsString( $needle, $text, "$path as $who leaks $needle" );
			}
		}
		wp_set_current_user( 0 );
	}

	/**
	 * Same, with prices hidden: the store's own 100.00 must go too.
	 *
	 * @param callable $fetch Returns a string for the current user.
	 * @param string   $path  Path name.
	 * @param string[] $absent Extra strings that must be absent.
	 */
	private function assert_clean_when_hidden( callable $fetch, string $path, array $absent = array() ): void {
		$this->hide();
		$this->assert_clean_for_others( $fetch, "$path (hidden)", array_merge( array( '100.00' ), $absent ) );
	}

	/**
	 * Both variants of a path.
	 *
	 * @param callable $fetch Returns a string for the current user.
	 * @param string   $path  Path name.
	 * @param string[] $absent Extra strings that must be absent.
	 */
	private function assert_both( callable $fetch, string $path, array $absent = array() ): void {
		$this->assert_clean_for_others( $fetch, $path, $absent );
		$this->assert_clean_when_hidden( $fetch, $path, $absent );
	}

	private function page( $product ): string {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride -- the template globals.
		$GLOBALS['product'] = $product;
		$GLOBALS['post']    = get_post( $product->get_id() );
		setup_postdata( $GLOBALS['post'] );
		ob_start();
		do_action( 'woocommerce_single_product_summary' );
		return (string) ob_get_clean();
	}

	private function body( $response ): string {
		return (string) wp_json_encode( rest_get_server()->response_to_data( rest_do_request( $response ), false ) );
	}

	public function test_l1_visitor_pages_are_cacheable_and_dealer_pages_private() {
		wp_set_current_user( 0 );
		$had = defined( 'DONOTCACHEPAGE' ); // An earlier test may have defined it for the process.
		Cache::mark_dealer_page_private();
		$this->assertArrayNotHasKey( 'Cache-Control', apply_filters( 'wp_headers', array() ) );
		$this->assertSame( $had, defined( 'DONOTCACHEPAGE' ) );
		$this->assertStringNotContainsString( '81.37', $this->page( $this->simple ) );
		$this->assert_clean_for_others( fn() => $this->page( $this->simple ), 'L1 page' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		Cache::mark_dealer_page_private();
		$cache_control = apply_filters( 'wp_headers', array() )['Cache-Control'];
		$this->assertStringContainsString( 'private', $cache_control );
		$this->assertStringContainsString( 'no-store', $cache_control );
	}

	public function test_l2_product_page_and_shop_loop() {
		$fetch = function () {
			$loop = do_shortcode( '[products ids="' . $this->simple->get_id() . ',' . $this->variable->get_id() . '"]' );
			return $this->page( $this->simple ) . $this->page( $this->variable ) . $loop;
		};
		$this->dealer();
		$this->assertStringContainsString( '81.37', $this->page( $this->simple ), 'the dealer sees the fixture price' );
		$this->assert_both( $fetch, 'L2' );
	}

	public function test_l3_variation_data() {
		$fetch = function () {
			$product = wc_get_product( $this->variable->get_id() );
			ob_start();
			woocommerce_variable_add_to_cart();
			return wp_json_encode( $product->get_available_variations() ) . ob_get_clean();
		};
		$this->dealer();
		$this->assertStringContainsString( '82.53', $fetch(), 'the dealer sees the fixture price' );
		$this->assert_both( $fetch, 'L3' );
	}

	public function test_l4_mini_cart_and_fragments() {
		$fetch = function () {
			WC()->cart->add_to_cart( $this->simple->get_id(), 12 );
			WC()->cart->calculate_totals();
			ob_start();
			woocommerce_mini_cart();
			return ob_get_clean() . wp_json_encode( apply_filters( 'woocommerce_add_to_cart_fragments', array() ) );
		};
		$this->assert_both( $fetch, 'L4' );
	}

	public function test_l5_store_api() {
		$fetch = function () {
			WC()->cart->add_to_cart( $this->simple->get_id() );
			$product = $this->body( new WP_REST_Request( 'GET', '/wc/store/v1/products/' . $this->simple->get_id() ) );
			$list    = $this->body( new WP_REST_Request( 'GET', '/wc/store/v1/products' ) );
			return $product . $list . $this->body( new WP_REST_Request( 'GET', '/wc/store/v1/cart' ) );
		};
		$this->dealer();
		$this->assertStringContainsString( '8137', $fetch(), 'the dealer sees the fixture price in minor units' );
		$minor = array( '8137', '7319', '8253', '12941' );
		$this->assert_clean_for_others( $fetch, 'L5', $minor );
		// The Store API states amounts in minor units: the store's 100.00 is 10000.
		$this->assert_clean_when_hidden( $fetch, 'L5', array_merge( $minor, array( '10000' ) ) );
	}

	public function test_l6_wc_rest_api() {
		$fetch = function () {
			$id   = $this->variable->get_id();
			$text = $this->body( new WP_REST_Request( 'GET', '/wc/v3/products/' . $this->simple->get_id() ) )
				. $this->body( new WP_REST_Request( 'GET', "/wc/v3/products/$id" ) )
				. $this->body( new WP_REST_Request( 'GET', "/wc/v3/products/$id/variations" ) );
			$this->assertStringNotContainsString( '_perfwhole_', $text );
			return $text;
		};
		$this->assert_both( $fetch, 'L6' );
	}

	public function test_l7_json_ld_and_open_graph() {
		$fetch = function () {
			$product = wc_get_product( $this->simple->get_id() );
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride -- the template global.
			$GLOBALS['product'] = $product;
			WC()->structured_data->generate_product_data( $product );
			$data = WC()->structured_data->get_data();
			$tags = apply_filters( 'woocommerce_open_graph_tags', wc_get_container()->get( ProductOpenGraphTags::class )->get_tags( $product ), $product );
			return wp_json_encode( end( $data ) ) . wp_json_encode( $tags );
		};
		$this->assert_clean_for_others( $fetch, 'L7' );
		$this->hide();
		$this->assert_clean_for_others( $fetch, 'L7 (hidden)', array( '"offers"', 'product:price' ) );
	}

	public function test_l8_product_lookup_table_holds_the_store_price() {
		global $wpdb;
		$this->dealer();
		$this->page( $this->simple );
		WC()->cart->add_to_cart( $this->simple->get_id(), 12 );
		WC()->cart->calculate_totals();
		wc_get_product( $this->simple->get_id() )->save();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT min_price, max_price FROM {$wpdb->prefix}wc_product_meta_lookup WHERE product_id = %d", $this->simple->get_id() ), ARRAY_A );
		$this->assertSame( array( 100.0, 100.0 ), array( (float) $row['min_price'], (float) $row['max_price'] ) );
		$this->assertSame( '100', (string) get_post_meta( $this->simple->get_id(), '_price', true ) );
	}

	public function test_l9_add_to_cart_url_adds_nothing_when_prices_are_hidden() {
		$this->hide();
		foreach ( $this->others() as $who => $uid ) {
			wp_set_current_user( $uid );
			$_REQUEST['add-to-cart'] = (string) $this->simple->get_id();
			\WC_Form_Handler::add_to_cart_action( '' );
			$this->assertSame( 0, WC()->cart->get_cart_contents_count(), "?add-to-cart added a line for $who" );
		}
		wc_clear_notices();
	}

	public function test_l10_order_and_email_item_table() {
		foreach ( $this->others() as $who => $uid ) {
			wp_set_current_user( $uid );
			$order = wc_create_order( array( 'customer_id' => $uid ) );
			$order->add_product( wc_get_product( $this->simple->get_id() ), 1 );
			$order->calculate_totals();
			$order->save();
			$text = wc_get_email_order_items( $order ) . wp_json_encode( $order->get_data() );
			$this->assertSame( '100.00', $order->get_total(), "order total for $who" );
			$this->assertStringContainsString( '100.00', $text );
			foreach ( self::NEEDLES as $needle ) {
				$this->assertStringNotContainsString( $needle, $text, "L10 order as $who leaks $needle" );
			}
		}
	}

	public function test_l11_widgets_and_search_results() {
		$fetch = function () {
			ob_start();
			the_widget(
				'WC_Widget_Products',
				array(
					'number'  => 5,
					'show'    => '',
					'orderby' => 'date',
					'order'   => 'desc',
				),
				array(
					'before_widget' => '',
					'after_widget'  => '',
					'before_title'  => '',
					'after_title'   => '',
				)
			);
			$out   = ob_get_clean();
			$found = get_posts(
				array(
					's'         => 'Leak',
					'post_type' => 'product',
				)
			);
			foreach ( $found as $post ) {
				$product = wc_get_product( $post->ID );
				$out    .= $product->get_price_html();
				ob_start();
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride -- the template global.
				$GLOBALS['product'] = $product;
				woocommerce_template_loop_price();
				woocommerce_template_loop_add_to_cart();
				$out .= ob_get_clean();
			}
			return $out;
		};
		$this->dealer();
		$this->assertStringContainsString( '81.37', $fetch(), 'the dealer sees the fixture price' );
		$this->assert_both( $fetch, 'L11' );
	}

	public function test_l12_a_dealer_request_fills_no_cache_the_visitor_reads() {
		$id = $this->variable->get_id();
		$this->dealer();
		$product = wc_get_product( $id );
		$this->assertStringContainsString( '82.53', wp_json_encode( $product->get_variation_prices( true ) ) );
		$product->get_price_html();
		foreach ( $this->others() as $who => $uid ) {
			wp_set_current_user( $uid );
			$product = wc_get_product( $id );
			$text    = wp_json_encode( $product->get_variation_prices( true ) ) . $product->get_price_html();
			foreach ( self::NEEDLES as $needle ) {
				$this->assertStringNotContainsString( $needle, $text, "L12 cache served $who the dealer's $needle" );
			}
		}
	}

	/**
	 * Percent-only fixture: no role price, store price 85, global 5% and a category 10% for Wholesale.
	 * The dealer pays 76.50 in the category and 80.75 elsewhere (F5).
	 */
	private function percent_only(): void {
		$tools = (int) wp_insert_term( 'Tools', 'product_cat' )['term_id'];
		Rules::save_global( array( 'wholesale' => '5' ) );
		Rules::save_category( $tools, array( 'wholesale' => '10' ) );
		$variation_id = wc_get_product( $this->variable->get_id() )->get_children()[0];
		foreach ( array( $this->simple->get_id(), $this->variable->get_id(), $variation_id ) as $id ) {
			Store::save_prices( $id, array( 'wholesale' => '' ) );
		}
		Store::save_breaks( $this->simple->get_id(), array( 'wholesale' => array() ) );
		Store::save_list_price( $this->simple->get_id(), '' );
		$this->simple->set_sale_price( '85' );
		$this->simple->set_category_ids( array( $tools ) );
		$this->simple->save();
		$variation = wc_get_product( $variation_id );
		$variation->set_sale_price( '85' );
		$variation->save();
		$this->variable->set_category_ids( array() );
		$this->variable->save();
		WC_Product_Variable::sync( $this->variable->get_id() );
		wc_delete_product_transients( $this->variable->get_id() );
	}

	public function test_percent_prices_reach_only_the_dealer_on_l2_to_l7_and_l12() {
		$this->percent_only();
		$needles = array( '76.50', '80.75', '7650', '8075' );
		$paths   = array(
			'L2'  => function () {
				return $this->page( $this->simple ) . $this->page( $this->variable ) . do_shortcode( '[products ids="' . $this->simple->get_id() . ',' . $this->variable->get_id() . '"]' );
			},
			'L3'  => function () {
				$product = wc_get_product( $this->variable->get_id() );
				return wp_json_encode( $product->get_available_variations() );
			},
			'L4'  => function () {
				WC()->cart->add_to_cart( $this->simple->get_id() );
				WC()->cart->calculate_totals();
				ob_start();
				woocommerce_mini_cart();
				return ob_get_clean() . wp_json_encode( apply_filters( 'woocommerce_add_to_cart_fragments', array() ) );
			},
			'L5'  => function () {
				WC()->cart->add_to_cart( $this->simple->get_id() );
				return $this->body( new WP_REST_Request( 'GET', '/wc/store/v1/products/' . $this->simple->get_id() ) )
					. $this->body( new WP_REST_Request( 'GET', '/wc/store/v1/cart' ) );
			},
			'L6'  => function () {
				return $this->body( new WP_REST_Request( 'GET', '/wc/v3/products/' . $this->simple->get_id() ) )
					. $this->body( new WP_REST_Request( 'GET', '/wc/v3/products/' . $this->variable->get_id() . '/variations' ) );
			},
			'L7'  => function () {
				$product = wc_get_product( $this->simple->get_id() );
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride -- the template global.
				$GLOBALS['product'] = $product;
				WC()->structured_data->generate_product_data( $product );
				$data = WC()->structured_data->get_data();
				$tags = apply_filters( 'woocommerce_open_graph_tags', wc_get_container()->get( ProductOpenGraphTags::class )->get_tags( $product ), $product );
				return wp_json_encode( end( $data ) ) . wp_json_encode( $tags );
			},
			'L12' => function () {
				$product = wc_get_product( $this->variable->get_id() );
				return wp_json_encode( $product->get_variation_prices( true ) ) . $product->get_price_html();
			},
		);

		$this->dealer();
		$this->assertStringContainsString( '76.50', $paths['L2'](), 'the dealer sees the category percent price' );
		$this->assertStringContainsString( '80.75', wp_json_encode( wc_get_product( $this->variable->get_id() )->get_variation_prices( true ) ) . $paths['L3'](), 'the dealer sees the global percent price' );
		foreach ( $paths as $path => $fetch ) {
			$this->assert_clean_for_others( $fetch, "$path percent", $needles );
		}
	}
}
