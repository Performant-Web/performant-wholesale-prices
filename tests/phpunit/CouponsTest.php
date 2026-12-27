<?php
/**
 * Coupons\DealerSwitch: coupons refused for dealer roles when the owner turns them off (SPEC F7).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Admin\Settings;
use Performant\WholesalePrices\Coupons\DealerSwitch;
use Performant\WholesalePrices\Prices\CartPricing;
use Performant\WholesalePrices\Prices\Display;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Coupon;
use WC_Product_Simple;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Regular 100, wholesale 80, a 10% coupon.
 */
class CouponsTest extends WP_UnitTestCase {

	private const MESSAGE = 'Coupons are not available for your account';

	/**
	 * Product.
	 *
	 * @var WC_Product_Simple
	 */
	private $product;

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		Display::register();
		CartPricing::register();
		$this->product = new WC_Product_Simple();
		$this->product->set_name( 'Widget' );
		$this->product->set_status( 'publish' );
		$this->product->set_regular_price( '100' );
		$this->product->save();
		Store::save_prices( $this->product->get_id(), array( 'wholesale' => '80' ) );
		$coupon = new WC_Coupon();
		$coupon->set_code( 'TEN' );
		$coupon->set_discount_type( 'percent' );
		$coupon->set_amount( '10' );
		$coupon->save();
		WC()->initialize_session();
		WC()->initialize_cart();
		WC()->cart->empty_cart();
		wc_clear_notices();
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		WC()->cart->empty_cart();
		remove_filter( 'woocommerce_coupon_is_valid', array( DealerSwitch::class, 'refuse' ), 10 );
		delete_option( RoleList::OPTION );
		delete_option( DealerSwitch::OPTION );
		remove_role( 'wholesale' );
		wc_clear_notices();
		parent::tear_down();
	}

	/**
	 * Log in as a wholesale customer.
	 */
	private function dealer(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
	}

	/**
	 * Turn the switch off and hook the refusal, as boot does.
	 */
	private function switch_off(): void {
		update_option( DealerSwitch::OPTION, 'no' );
		DealerSwitch::register();
	}

	public function test_switch_on_dealer_pays_72() {
		DealerSwitch::register();
		$this->dealer();
		WC()->cart->add_to_cart( $this->product->get_id(), 1 );
		$this->assertTrue( WC()->cart->apply_coupon( 'TEN' ) );
		$this->assertEquals( 72, WC()->cart->get_total( 'edit' ) );
	}

	public function test_switch_off_refuses_a_dealer() {
		$this->switch_off();
		$this->dealer();
		WC()->cart->add_to_cart( $this->product->get_id(), 1 );
		$this->assertFalse( WC()->cart->apply_coupon( 'TEN' ) );
		$this->assertSame( array(), WC()->cart->get_applied_coupons() );
		$this->assertStringContainsString( self::MESSAGE, wp_strip_all_tags( implode( ' ', wp_list_pluck( wc_get_notices( 'error' ), 'notice' ) ) ) );
	}

	public function test_store_api_refuses_a_dealer() {
		$this->switch_off();
		$this->dealer();
		WC()->cart->add_to_cart( $this->product->get_id(), 1 );
		$request = new WP_REST_Request( 'POST', '/wc/store/v1/cart/apply-coupon' );
		$request->set_header( 'Nonce', wp_create_nonce( 'wc_store_api' ) );
		$request->set_param( 'code', 'TEN' );
		$response = rest_do_request( $request );
		$this->assertGreaterThanOrEqual( 400, $response->get_status() );
		$this->assertStringContainsString( self::MESSAGE, (string) wp_json_encode( $response->get_data() ) );
	}

	public function test_visitor_coupon_still_applies() {
		$this->switch_off();
		WC()->cart->add_to_cart( $this->product->get_id(), 1 );
		$this->assertTrue( WC()->cart->apply_coupon( 'TEN' ) );
	}

	public function test_coupon_brought_into_a_dealers_cart_is_removed() {
		$this->switch_off();
		WC()->cart->add_to_cart( $this->product->get_id(), 1 );
		$this->assertTrue( WC()->cart->apply_coupon( 'TEN' ) );
		wc_clear_notices();
		$this->dealer();
		WC()->cart->check_cart_coupons();
		$this->assertSame( array(), WC()->cart->get_applied_coupons() );
		$this->assertGreaterThan( 0, wc_notice_count( 'error' ) );
	}

	public function test_exclude_sale_items_coupon_is_refused_for_a_dealers_sale_line() {
		$this->product->set_sale_price( '85' );
		$this->product->save();
		$coupon = new WC_Coupon( 'TEN' );
		$coupon->set_exclude_sale_items( true );
		$coupon->save();
		$this->dealer();
		WC()->cart->add_to_cart( $this->product->get_id(), 1 );
		$this->assertFalse( WC()->cart->apply_coupon( 'TEN' ) );
		$this->assertSame( array(), WC()->cart->get_applied_coupons() );
	}

	/**
	 * Regular 100, sale 85, wholesale 80; a coupon needing 82 of spend (SPEC F7, §12).
	 */
	private function set_up_minimum_spend(): void {
		$this->product->set_sale_price( '85' );
		$this->product->save();
		$coupon = new WC_Coupon( 'TEN' );
		$coupon->set_minimum_amount( '82' );
		$coupon->save();
		DealerSwitch::register();
	}

	public function test_minimum_spend_is_judged_on_the_visitor_price() {
		$this->set_up_minimum_spend();
		WC()->cart->add_to_cart( $this->product->get_id(), 1 );
		$this->assertTrue( WC()->cart->apply_coupon( 'TEN' ) );
	}

	public function test_minimum_spend_refuses_a_dealer_below_it_with_woocommerces_message() {
		$this->set_up_minimum_spend();
		$this->dealer();
		WC()->cart->add_to_cart( $this->product->get_id(), 1 );
		$this->assertFalse( WC()->cart->apply_coupon( 'TEN' ) );
		$notices = wp_strip_all_tags( implode( ' ', wp_list_pluck( wc_get_notices( 'error' ), 'notice' ) ) );
		$this->assertStringContainsString( 'minimum spend', $notices );
		$this->assertStringNotContainsString( self::MESSAGE, $notices );
	}

	public function test_minimum_spend_applies_to_a_dealer_at_or_above_it() {
		$this->set_up_minimum_spend();
		$this->dealer();
		WC()->cart->add_to_cart( $this->product->get_id(), 2 );
		$this->assertTrue( WC()->cart->apply_coupon( 'TEN' ) );
	}

	public function test_filter_not_registered_when_on() {
		update_option( DealerSwitch::OPTION, 'yes' );
		DealerSwitch::register();
		$this->assertFalse( has_filter( 'woocommerce_coupon_is_valid', array( DealerSwitch::class, 'refuse' ) ) );
		delete_option( DealerSwitch::OPTION );
		$this->assertTrue( DealerSwitch::allowed() );
	}

	public function test_sanitize_keeps_yes_or_no() {
		$this->assertSame( 'yes', DealerSwitch::sanitize( 'yes' ) );
		$this->assertSame( 'no', DealerSwitch::sanitize( 'maybe' ) );
	}

	public function test_posting_settings_without_the_nonce_changes_nothing() {
		DealerSwitch::register_setting();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->assertSame( 'manage_woocommerce', Settings::capability() );
		$_POST = array(
			'option_page'        => 'perfwhole',
			'action'             => 'update',
			DealerSwitch::OPTION => 'no',
		);
		$this->expectException( \WPDieException::class );
		try {
			check_admin_referer( 'perfwhole-options' );
		} finally {
			$_POST = array();
			$this->assertTrue( DealerSwitch::allowed() );
		}
	}

	public function test_a_user_without_the_capability_cannot_post_settings() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertFalse( current_user_can( Settings::capability() ) );
		$this->assertTrue( DealerSwitch::allowed() );
	}
}
