<?php
/**
 * Visibility\Gate (SPEC §8 F8).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Admin\Settings;
use Performant\WholesalePrices\Visibility\Gate;
use WP_UnitTestCase;

/**
 * Who sees prices, the two texts and the settings callbacks.
 */
class VisibilityTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		get_role( 'administrator' )->add_cap( 'manage_woocommerce' );
		get_role( 'shop_manager' ) || add_role( 'shop_manager', 'Shop manager' );
		get_role( 'shop_manager' )->add_cap( 'manage_woocommerce' );
		foreach ( array( Gate::MODE_OPTION, Gate::ROLES_OPTION, Gate::LOGIN_OPTION, Gate::DENIED_OPTION ) as $o ) {
			delete_option( $o );
		}
		Settings::register();
		Gate::register_settings();
	}

	public function tear_down() {
		remove_role( 'wholesale' );
		get_role( 'administrator' )->remove_cap( 'manage_woocommerce' );
		$_POST = array();
		parent::tear_down();
	}

	private function user( string $role ): int {
		return self::factory()->user->create( array( 'role' => $role ) );
	}

	public function test_everyone() {
		update_option( Gate::MODE_OPTION, 'everyone' );
		foreach ( array( 0, $this->user( 'customer' ), $this->user( 'wholesale' ) ) as $id ) {
			$this->assertTrue( Gate::can_see_prices( $id ) );
		}
	}

	public function test_logged_in() {
		update_option( Gate::MODE_OPTION, 'logged_in' );
		$this->assertFalse( Gate::can_see_prices( 0 ) );
		$this->assertTrue( Gate::can_see_prices( $this->user( 'customer' ) ) );
	}

	public function test_roles() {
		update_option( Gate::ROLES_OPTION, array( 'wholesale' ) );
		update_option( Gate::MODE_OPTION, 'roles' );
		$this->assertFalse( Gate::can_see_prices( $this->user( 'customer' ) ) );
		$this->assertTrue( Gate::can_see_prices( $this->user( 'wholesale' ) ) );
		$this->assertTrue( Gate::can_see_prices( $this->user( 'administrator' ) ) );
		$this->assertTrue( Gate::can_see_prices( $this->user( 'shop_manager' ) ) );
		wp_set_current_user( $this->user( 'wholesale' ) );
		$this->assertTrue( Gate::can_see_prices() );
	}

	public function test_unknown_value_is_everyone() {
		update_option( Gate::MODE_OPTION, 'bogus' );
		$this->assertTrue( Gate::can_see_prices( 0 ) );
	}

	public function test_messages_and_defaults() {
		$this->assertSame( 'Log in to see prices', Gate::message( 0 ) );
		$this->assertSame( 'Prices are not available for your account', Gate::message( $this->user( 'customer' ) ) );
		update_option( Gate::LOGIN_OPTION, 'Sign in' );
		update_option( Gate::DENIED_OPTION, 'No access' );
		$this->assertSame( 'Sign in', Gate::message( 0 ) );
		$this->assertSame( 'No access', Gate::message( $this->user( 'customer' ) ) );
		update_option( Gate::LOGIN_OPTION, '' );
		$this->assertSame( '', get_option( Gate::LOGIN_OPTION ) );
		$this->assertSame( 'Log in to see prices', Gate::message( 0 ) );
	}

	public function test_filters() {
		add_filter( 'perfwhole_can_see_prices', '__return_false' );
		$this->assertFalse( Gate::can_see_prices( 0 ) );
		remove_filter( 'perfwhole_can_see_prices', '__return_false' );
		$seen = array();
		add_filter(
			'perfwhole_message',
			function ( $text, $context ) use ( &$seen ) {
				$seen[] = $context;
				return 'X';
			},
			10,
			2
		);
		$this->assertSame( 'X', Gate::message( 0 ) );
		Gate::message( $this->user( 'customer' ) );
		$this->assertSame( array( 'login', 'denied' ), $seen );
	}

	public function test_sanitizers() {
		update_option( Gate::MODE_OPTION, 'logged_in' );
		$this->assertSame( 'logged_in', Gate::sanitize_mode( 'nope' ) );
		$this->assertSame( array( 'wholesale' ), Gate::sanitize_roles( array( 'wholesale', 'ghost' ) ) );
		$this->assertSame( 'a b', Gate::sanitize_text( " <b>a</b> b\n" ) );
	}

	public function test_roles_mode_with_none_ticked_is_refused() {
		update_option( Gate::MODE_OPTION, 'logged_in' );
		update_option( Gate::ROLES_OPTION, array( 'wholesale' ) );
		$_POST = array( Gate::MODE_OPTION => 'roles' );
		$this->assertSame( 'logged_in', Gate::sanitize_mode( 'roles' ) );
		$this->assertSame( array( 'wholesale' ), Gate::sanitize_roles( array() ) );
		$codes = wp_list_pluck( get_settings_errors( Gate::MODE_OPTION ), 'message' );
		$this->assertContains( 'Choose at least one role, or pick another option.', $codes );
	}

	public function test_a_subscriber_cannot_save() {
		wp_set_current_user( $this->user( 'subscriber' ) );
		$this->assertSame( 'manage_woocommerce', Settings::capability() );
		$this->assertTrue( has_filter( 'option_page_capability_perfwhole', array( Settings::class, 'capability' ) ) !== false );
		$this->assertFalse( current_user_can( Settings::capability() ) );
	}

	public function test_saving_creates_no_user_or_role() {
		$users = count_users();
		$roles = wp_roles()->get_names();
		foreach ( Gate::MODES as $mode ) {
			$_POST = array( Gate::MODE_OPTION => $mode );
			update_option( Gate::MODE_OPTION, Gate::sanitize_mode( $mode ) );
			update_option( Gate::ROLES_OPTION, Gate::sanitize_roles( array( 'wholesale' ) ) );
		}
		$this->assertSame( $users, count_users() );
		$this->assertSame( $roles, wp_roles()->get_names() );
	}
}
