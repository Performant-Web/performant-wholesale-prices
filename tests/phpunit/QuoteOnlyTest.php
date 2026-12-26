<?php
/**
 * A product Request a Quote marks quote-only is left to that plugin (SPEC §8 F8, §11).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\RequestAQuote\Catalog\QuoteOnly;
use Performant\WholesalePrices\Prices\CartPricing;
use Performant\WholesalePrices\Prices\Display;
use Performant\WholesalePrices\Prices\Resolver;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Storefront\BreakTable;
use Performant\WholesalePrices\Visibility\Gate;
use Performant\WholesalePrices\Visibility\Storefront;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Quote-only products: store price, no break table, no login line.
 */
class QuoteOnlyTest extends WP_UnitTestCase {

	private const HOOKS = array(
		'woocommerce_get_price_html'           => 'price_html',
		'woocommerce_is_purchasable'           => 'purchasable',
		'woocommerce_variation_is_purchasable' => 'purchasable',
		'woocommerce_loop_add_to_cart_link'    => 'loop_link',
		'woocommerce_add_to_cart_validation'   => 'validate_add',
		'woocommerce_login_form_end'           => 'login_redirect_field',
		'woocommerce_available_variation'      => 'variation_data',
		'perfwhole_break_table_roles'          => 'break_table_roles',
	);

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		foreach ( array( Gate::MODE_OPTION, Gate::ROLES_OPTION, Gate::LOGIN_OPTION, Gate::DENIED_OPTION ) as $o ) {
			delete_option( $o );
		}
		wc_clear_notices();
		Gate::register();
		Display::register();
		CartPricing::register();
		WC()->initialize_session();
		WC()->initialize_cart();
		WC()->cart->empty_cart();
	}

	public function tear_down() {
		foreach ( self::HOOKS as $hook => $method ) {
			remove_filter( $hook, array( Storefront::class, $method ), 9999 );
			remove_filter( $hook, array( Storefront::class, $method ) );
		}
		remove_action( 'admin_init', array( Gate::class, 'restore_autoload' ) );
		remove_action( 'add_option_' . Gate::MODE_OPTION, array( Gate::class, 'autoload_mode' ) );
		remove_action( 'update_option_' . Gate::MODE_OPTION, array( Gate::class, 'autoload_mode' ) );
		if ( class_exists( QuoteOnly::class, false ) ) {
			QuoteOnly::$ids = array();
		}
		wp_set_current_user( 0 );
		WC()->cart->empty_cart();
		delete_option( RoleList::OPTION );
		remove_role( 'wholesale' );
		wc_clear_notices();
		parent::tear_down();
	}

	private function load_stub(): void {
		require_once __DIR__ . '/fixtures/quote-only-stub.php';
	}

	private function simple( bool $flag = true ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_status( 'publish' );
		$product->set_regular_price( '100' );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		Store::save_breaks(
			$product->get_id(),
			array(
				'wholesale' => array(
					array(
						'qty'   => 12,
						'price' => '72',
					),
				),
			)
		);
		if ( $flag ) {
			QuoteOnly::$ids[] = $product->get_id();
		}
		return $product;
	}

	private function variation(): WC_Product_Variation {
		$parent = new WC_Product_Variable();
		$parent->set_status( 'publish' );
		$parent->save();
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '100' );
		$variation->set_status( 'publish' );
		$variation->save();
		Store::save_prices( $variation->get_id(), array( 'wholesale' => '80' ) );
		QuoteOnly::$ids[] = $parent->get_id();
		return $variation;
	}

	private function dealer(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
	}

	private function hide(): void {
		update_option( Gate::MODE_OPTION, 'logged_in' );
		Storefront::register();
	}

	public function test_absent_class_means_not_quote_only() {
		$this->assertFalse( class_exists( QuoteOnly::class, false ) );
		$this->assertFalse( Resolver::is_quote_only( new WC_Product_Simple() ) );
	}

	public function test_quote_only_simple_product_is_left_alone() {
		$this->load_stub();
		$product = $this->simple();
		$this->dealer();
		$result = perfwhole_get_price( $product, null, 12 );
		$this->assertSame( '100', (string) $result['price'] );
		$steps = $result['steps'];
		$this->assertSame( 'quote-only', end( $steps )['rule'] );
		$this->assertSame( '100', (string) wc_get_product( $product->get_id() )->get_price() );
		$this->assertCount( 1, BreakTable::rows( $product, array( 'wholesale' ) ) );
		$this->assertSame( '', BreakTable::margin_lines( $product, array( 'wholesale' ) ) );
		WC()->cart->add_to_cart( $product->get_id(), 12 );
		WC()->cart->calculate_totals();
		foreach ( WC()->cart->get_cart() as $item ) {
			$this->assertSame( 100.0, (float) $item['data']->get_price() );
		}
		ob_start();
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		BreakTable::print_table();
		$this->assertStringNotContainsString( 'perfwhole-breaks', (string) ob_get_clean() );
	}

	public function test_hidden_prices_leave_a_quote_only_product_unchanged() {
		$this->load_stub();
		$this->hide();
		$product = $this->simple();
		$this->assertSame( 'X', Storefront::price_html( 'X', $product ) );
		$this->assertTrue( Storefront::purchasable( true, $product ) );
		$this->assertSame( '<a>Q</a>', Storefront::loop_link( '<a>Q</a>', $product ) );
		$this->assertTrue( Storefront::validate_add( true, $product->get_id(), 1, 0 ) );
		$this->assertSame( 0, wc_notice_count( 'error' ) );

		$other = $this->simple( false );
		$this->assertStringContainsString( 'Log in to see prices', Storefront::price_html( 'X', $other ) );
		$this->assertFalse( Storefront::purchasable( true, $other ) );
		$this->assertFalse( Storefront::validate_add( true, $other->get_id(), 1, 0 ) );
		$this->assertSame( 1, wc_notice_count( 'error' ) );
	}

	public function test_variation_of_a_quote_only_product_behaves_the_same() {
		$this->load_stub();
		$this->hide();
		$variation = $this->variation();
		$this->assertSame( 'X', Storefront::price_html( 'X', $variation ) );
		$this->assertTrue( Storefront::validate_add( true, $variation->get_parent_id(), 1, $variation->get_id() ) );
		$data = array( 'price_html' => 'X' );
		$this->assertSame( $data, Storefront::variation_data( $data, null, $variation ) );
		$this->assertSame( '100', Resolver::resolve( $variation, array( 'wholesale' ), 1 )->price );
	}

	public function test_unflagged_product_keeps_current_behaviour() {
		$this->load_stub();
		$product = $this->simple( false );
		$this->assertSame( '80', Resolver::resolve( $product, array( 'wholesale' ), 1 )->price );
		$this->hide();
		$this->assertStringContainsString( 'Log in to see prices', $product->get_price_html() );
	}
}
