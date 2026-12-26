<?php
/**
 * Visibility\Storefront (SPEC §8 F8, F9).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Storefront\BreakTable;
use Performant\WholesalePrices\Visibility\Gate;
use Performant\WholesalePrices\Visibility\Storefront;
use WC_Product_Attribute;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * The line, no purchase, refused adds, emptied carts.
 */
class VisibilityStorefrontTest extends WP_UnitTestCase {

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
		foreach ( array( Gate::MODE_OPTION, Gate::ROLES_OPTION, Gate::LOGIN_OPTION, Gate::DENIED_OPTION ) as $o ) {
			delete_option( $o );
		}
		wc_clear_notices();
		Gate::register();
	}

	public function tear_down() {
		foreach ( self::HOOKS as $hook => $method ) {
			remove_filter( $hook, array( Storefront::class, $method ), 9999 );
			remove_filter( $hook, array( Storefront::class, $method ) );
		}
		// Removed here, not in the test, so a failed assertion cannot leave them attached for later tests.
		remove_action( 'admin_init', array( Gate::class, 'restore_autoload' ) );
		remove_action( 'add_option_' . Gate::MODE_OPTION, array( Gate::class, 'autoload_mode' ) );
		remove_action( 'update_option_' . Gate::MODE_OPTION, array( Gate::class, 'autoload_mode' ) );
		wp_set_current_user( 0 );
		remove_role( 'wholesale' );
		wc_clear_notices();
		unset( $_GET['redirect_to'] );
		parent::tear_down();
	}

	private function hide( string $mode = 'logged_in' ): void {
		update_option( Gate::MODE_OPTION, $mode );
		Storefront::register();
	}

	private function simple(): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_status( 'publish' );
		$product->set_regular_price( '100' );
		$product->save();
		return $product;
	}

	private function variable(): WC_Product_Variable {
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'a', 'b' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new WC_Product_Variable();
		$parent->set_status( 'publish' );
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		foreach ( array( 'a', 'b' ) as $option ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $parent->get_id() );
			$variation->set_attributes( array( 'size' => $option ) );
			$variation->set_regular_price( '100' );
			$variation->set_status( 'publish' );
			$variation->save();
		}
		WC_Product_Variable::sync( $parent->get_id() );
		return wc_get_product( $parent->get_id() );
	}

	public function test_visitor_gets_the_line_with_a_link_and_no_purchase() {
		$this->hide();
		$myaccount = wc_get_page_permalink( 'myaccount' );
		foreach ( array( $this->simple(), $this->variable() ) as $product ) {
			$html = $product->get_price_html();
			$this->assertStringContainsString( 'perfwhole-price-line', $html );
			$this->assertStringContainsString( 'Log in to see prices', $html );
			$this->assertStringContainsString( 'href="' . $myaccount, $html );
			$this->assertStringContainsString( 'redirect_to=', $html );
			$this->assertStringNotContainsString( '100', $html );
			$this->assertFalse( $product->is_purchasable() );
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$this->assertSame( '', apply_filters( 'woocommerce_loop_add_to_cart_link', '<a>Add</a>', $this->simple() ) );
	}

	public function test_autoload_is_restored_on_admin_init() {
		update_option( Gate::MODE_OPTION, 'roles' );
		$this->assertArrayHasKey( Gate::MODE_OPTION, wp_load_alloptions( true ) );

		wp_set_option_autoload( Gate::MODE_OPTION, false );
		$this->assertArrayNotHasKey( Gate::MODE_OPTION, wp_load_alloptions( true ) );

		// Core's admin_init jobs (update checks) call WordPress.org, which this offline test must not reach.
		// WP_UnitTestCase restores the hook table after the test, so only this test loses them.
		remove_all_actions( 'admin_init' );
		Gate::register();
		set_current_screen( 'dashboard' );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's hook.
		do_action( 'admin_init' );
		$this->assertArrayHasKey( Gate::MODE_OPTION, wp_load_alloptions( true ) );
	}

	public function test_variation_data_carries_no_price_for_a_visitor() {
		$this->hide();
		$parent    = $this->variable();
		$variation = wc_get_product( $parent->get_children()[0] );
		$data      = $parent->get_available_variation( $variation );
		$this->assertSame( '', (string) $data['display_price'] );
		$this->assertSame( '', (string) $data['display_regular_price'] );
		$this->assertStringNotContainsString( '100', $data['price_html'] );
		$this->assertStringContainsString( 'Log in to see prices', $data['price_html'] );
		$this->assertFalse( $data['is_purchasable'] );

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's template global.
		$GLOBALS['product'] = $parent;
		ob_start();
		woocommerce_variable_add_to_cart();
		$form = ob_get_clean();
		unset( $GLOBALS['product'] );
		$this->assertStringNotContainsString( wc_price( 100 ), $form );
		$this->assertStringNotContainsString( '"display_price":100', $form );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$data = $parent->get_available_variation( $variation );
		$this->assertEquals( 100, $data['display_price'] );
	}

	public function test_variation_is_not_purchasable() {
		$this->hide();
		$parent = $this->variable();
		$this->assertFalse( wc_get_product( $parent->get_children()[0] )->is_purchasable() );
	}

	public function test_logged_in_without_access_gets_denied_text_and_no_link() {
		update_option( Gate::ROLES_OPTION, array( 'wholesale' ) );
		$this->hide( 'roles' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$html = $this->simple()->get_price_html();
		$this->assertStringContainsString( 'Prices are not available for your account', $html );
		$this->assertStringNotContainsString( '<a ', $html );
	}

	public function test_everyone_leaves_woocommerces_price() {
		update_option( Gate::MODE_OPTION, 'everyone' );
		Storefront::register();
		$product = $this->simple();
		$this->assertStringContainsString( '100', $product->get_price_html() );
		$this->assertTrue( $product->is_purchasable() );
		$this->assertFalse( has_filter( 'woocommerce_get_price_html', array( Storefront::class, 'price_html' ) ) );
	}

	public function test_entitled_viewer_sees_the_price() {
		$this->hide();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$product = $this->simple();
		$this->assertStringContainsString( '100', $product->get_price_html() );
		$this->assertTrue( $product->is_purchasable() );
	}

	public function test_add_by_url_is_refused_for_a_visitor() {
		$this->hide();
		$simple = $this->simple();
		WC()->initialize_session();
		WC()->initialize_cart();
		WC()->cart->empty_cart();
		$_REQUEST['add-to-cart'] = (string) $simple->get_id();
		\WC_Form_Handler::add_to_cart_action( false );
		unset( $_REQUEST['add-to-cart'] );
		$this->assertTrue( WC()->cart->is_empty() );
		$this->assertStringContainsString( 'Log in to buy', implode( ' ', wp_list_pluck( wc_get_notices( 'error' ), 'notice' ) ) );
	}

	public function test_add_of_a_variation_is_refused() {
		$this->hide();
		$parent = $this->variable();
		$id     = $parent->get_children()[0];
		WC()->initialize_session();
		WC()->initialize_cart();
		WC()->cart->empty_cart();
		$_REQUEST['add-to-cart']    = (string) $parent->get_id();
		$_REQUEST['variation_id']   = (string) $id;
		$_REQUEST['attribute_size'] = 'a';
		\WC_Form_Handler::add_to_cart_action( false );
		unset( $_REQUEST['add-to-cart'], $_REQUEST['variation_id'], $_REQUEST['attribute_size'] );
		$this->assertTrue( WC()->cart->is_empty() );
		$this->assertNotEmpty( wc_get_notices( 'error' ) );
	}

	public function test_old_cart_is_emptied_when_the_setting_changes() {
		$simple = $this->simple();
		WC()->initialize_session();
		WC()->initialize_cart();
		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $simple->get_id() );
		WC()->cart->persistent_cart_update();
		WC()->session->set( 'cart', WC()->cart->get_cart_for_session() );
		$this->assertFalse( WC()->cart->is_empty() );

		$this->hide();
		wc_clear_notices();
		// A new request starts with an empty cart object; only the session holds the line.
		WC()->cart->set_cart_contents( array() );
		( new \WC_Cart_Session( WC()->cart ) )->get_cart_from_session();
		$this->assertTrue( WC()->cart->is_empty() );
		$this->assertNotEmpty( wc_get_notices( 'error' ) );
	}

	public function test_redirect_field_only_for_a_safe_url() {
		$_GET['redirect_to'] = home_url( '/product/x/' );
		ob_start();
		Storefront::login_redirect_field();
		$this->assertStringContainsString( 'name="redirect"', ob_get_clean() );
		$_GET['redirect_to'] = 'https://evil.example/';
		ob_start();
		Storefront::login_redirect_field();
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_break_table_prints_nothing_for_a_user_outside_the_roles() {
		update_option( \Performant\WholesalePrices\Roles\RoleList::OPTION, array( 'wholesale' ) );
		update_option( Gate::ROLES_OPTION, array( 'contractor' ) );
		add_role( 'contractor', 'Contractor' );
		$this->hide( 'roles' );
		$product = $this->simple();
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
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		$GLOBALS['product'] = $product;
		ob_start();
		BreakTable::print_table();
		$out = ob_get_clean();
		remove_role( 'contractor' );
		delete_option( \Performant\WholesalePrices\Roles\RoleList::OPTION );
		$this->assertSame( '', $out );
	}
}
