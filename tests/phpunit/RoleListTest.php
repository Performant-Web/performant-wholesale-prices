<?php
/**
 * RoleList and the settings screen (SPEC §8 F1).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Admin\Settings;
use Performant\WholesalePrices\Roles\RoleList;
use WP_UnitTestCase;

/**
 * Covers the role list, the Dealer role button and who may use them.
 */
class RoleListTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_role( 'perfwhole_dealer' );
		delete_option( 'perfwhole_roles' );
	}

	public function tear_down() {
		remove_role( 'perfwhole_dealer' );
		remove_role( 'wholesale' );
		remove_role( 'contractor' );
		$_POST = array();
		parent::tear_down();
	}

	public function test_fresh_install_lists_nothing_and_shows_the_empty_state() {
		$this->assertSame( array(), RoleList::listed() );
		$this->assertFalse( wp_roles()->is_role( 'perfwhole_dealer' ) );

		get_role( 'administrator' )->add_cap( 'manage_woocommerce' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		Settings::render();
		$html = ob_get_clean();
		$this->assertStringContainsString( esc_html( "No roles chosen. Prices are the store's own for everyone." ), $html );
		$this->assertStringContainsString( 'Add a Dealer role', $html );
		get_role( 'administrator' )->remove_cap( 'manage_woocommerce' );
	}

	public function test_sanitize_keeps_existing_roles_only() {
		add_role( 'wholesale', 'Wholesale' );
		add_role( 'contractor', 'Contractor' );

		$this->assertSame(
			array( 'wholesale', 'contractor' ),
			RoleList::sanitize( array( 'wholesale', 'contractor', 'nope', 'wholesale', array( 'x' ) ) )
		);
		$this->assertSame( array(), RoleList::sanitize( 'wholesale' ) );
	}

	public function test_saving_the_option_through_the_settings_api_changes_no_user_role() {
		add_role( 'wholesale', 'Wholesale' );
		add_role( 'contractor', 'Contractor' );
		self::factory()->user->create( array( 'role' => 'wholesale' ) );
		self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$before = $this->all_user_roles();

		Settings::register_setting();
		update_option( 'perfwhole_roles', array( 'wholesale', 'contractor', 'nope', 'wholesale', array( 'x' ) ) );

		$this->assertSame( array( 'wholesale', 'contractor' ), get_option( 'perfwhole_roles' ) );
		$this->assertSame( array( 'wholesale', 'contractor' ), RoleList::listed() );
		$this->assertSame( $before, $this->all_user_roles() );
	}

	public function test_unknown_stored_slug_is_ignored_not_deleted() {
		update_option( 'perfwhole_roles', array( 'ghost' ) );
		$this->assertSame( array(), RoleList::listed() );
		$this->assertSame( array( 'ghost' ), get_option( 'perfwhole_roles' ) );
	}

	public function test_add_dealer_role_creates_it_once() {
		$this->assertTrue( RoleList::add_dealer_role() );
		$role = get_role( 'perfwhole_dealer' );
		$this->assertSame( array( 'read' => true ), $role->capabilities );
		$this->assertSame( array( 'perfwhole_dealer' ), RoleList::listed() );

		$count = count( wp_roles()->roles );
		$this->assertFalse( RoleList::add_dealer_role() );
		$this->assertCount( $count, wp_roles()->roles );
	}

	public function test_user_roles() {
		add_role( 'wholesale', 'Wholesale' );
		update_option( 'perfwhole_roles', array( 'wholesale' ) );
		$user = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		get_userdata( $user )->add_role( 'wholesale' );

		$this->assertSame( array( 'wholesale' ), RoleList::user_roles( $user ) );
		$this->assertSame( array(), RoleList::user_roles( 0 ) );

		add_filter(
			'perfwhole_user_roles',
			function ( $roles, $id ) use ( $user ) {
				return array( 'x' . ( $id === $user ? '1' : '0' ) );
			},
			10,
			2
		);
		$this->assertSame( array( 'x1' ), RoleList::user_roles( $user ) );
	}

	public function test_a_subscriber_cannot_save_the_settings_but_a_shop_manager_can() {
		Settings::register();
		// options.php checks this capability for the option page; WordPress's own filter name.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook name for our page.
		$capability = (string) apply_filters( 'option_page_capability_perfwhole', 'manage_options' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertFalse( current_user_can( $capability ), 'options.php would refuse a subscriber.' );

		// A shop manager is the role WooCommerce gives manage_woocommerce; this test grants it so
		// it does not depend on the role set up in this database, and puts the role back after.
		$role    = get_role( 'shop_manager' );
		$created = null === $role;
		if ( $created ) {
			$role = add_role( 'shop_manager', 'Shop manager', array( 'read' => true ) );
		}
		$granted = ! $role->has_cap( 'manage_woocommerce' );
		$role->add_cap( 'manage_woocommerce' );
		try {
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
			$this->assertTrue( current_user_can( $capability ), 'options.php would accept a shop manager.' );
		} finally {
			if ( $granted ) {
				$role->remove_cap( 'manage_woocommerce' );
			}
			if ( $created ) {
				remove_role( 'shop_manager' );
			}
		}
	}

	public function test_button_refuses_a_subscriber_with_403() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( Settings::ACTION );
		$code                 = null;
		add_filter(
			'wp_die_handler',
			function () use ( &$code ) {
				return function ( $message, $title, $args ) use ( &$code ) {
					$code = $args['response'] ?? null;
					throw new \RuntimeException( 'died' );
				};
			}
		);
		try {
			Settings::handle_add_dealer_role();
			$this->fail( 'Expected wp_die.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 403, $code );
		}
		$this->assertFalse( wp_roles()->is_role( 'perfwhole_dealer' ) );
	}

	public function test_button_with_a_wrong_nonce_changes_nothing() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		get_role( 'administrator' )->add_cap( 'manage_woocommerce' );
		$_REQUEST['_wpnonce'] = 'bad';
		add_filter(
			'wp_die_handler',
			function () {
				return function () {
					throw new \RuntimeException( 'died' );
				};
			}
		);
		try {
			Settings::handle_add_dealer_role();
			$this->fail( 'Expected wp_die.' );
		} catch ( \RuntimeException $e ) {
			$this->assertFalse( wp_roles()->is_role( 'perfwhole_dealer' ) );
		}
		get_role( 'administrator' )->remove_cap( 'manage_woocommerce' );
	}

	private function all_user_roles(): array {
		$out = array();
		foreach ( get_users() as $user ) {
			$out[ $user->ID ] = $user->roles;
		}
		return $out;
	}
}
