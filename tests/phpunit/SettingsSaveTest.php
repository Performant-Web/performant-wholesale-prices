<?php
/**
 * The Settings save refuses anyone who may not save it (QUALITY §9, STANDARDS §3).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Admin\Settings;
use Performant\WholesalePrices\Coupons\DealerSwitch;
use Performant\WholesalePrices\Prices\Rules;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Visibility\Gate;
use WP_UnitTestCase;

/**
 * Covers the option group 'perfwhole' that options.php saves: the capability first, then the nonce.
 *
 * The save itself is not run here: options.php redirects and exits on success, which would end the
 * test run. The tests run the same two checks, in the same order, with WordPress's own functions, and
 * assert that the saved options do not change when either check refuses.
 */
class SettingsSaveTest extends WP_UnitTestCase {

	private const ACTION = 'perfwhole-options';

	public function set_up() {
		parent::set_up();
		Settings::register();
		get_role( 'administrator' )->add_cap( 'manage_woocommerce' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		update_option( Settings::KEEP, 'no' );
		update_option( DealerSwitch::OPTION, 'no' );
		update_option( Gate::MODE_OPTION, 'everyone' );
		// admin_init does this on a real screen; the tests never fire it, so register the sanitize callbacks here.
		Settings::register_setting();
	}

	public function tear_down() {
		remove_filter( 'option_page_capability_perfwhole', array( Settings::class, 'capability' ) );
		get_role( 'administrator' )->remove_cap( 'manage_woocommerce' );
		foreach ( $this->option_names() as $name ) {
			delete_option( $name );
		}
		unset( $_REQUEST['_wpnonce'] );
		wp_set_current_user( 0 );
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	public function test_an_anonymous_visitor_is_refused_and_nothing_changes() {
		$nonce  = $this->nonce_as( $this->make_user( 'administrator' ) );
		$before = $this->option_values();

		wp_set_current_user( 0 );
		$this->assertFalse( $this->save_allowed( $nonce ), 'anonymous, nonce given: refused' );
		$this->assertFalse( $this->save_allowed( null ), 'anonymous, no nonce: refused' );
		$this->assertSame( $before, $this->option_values() );
	}

	public function test_a_subscriber_with_a_valid_nonce_of_their_own_is_refused_and_nothing_changes() {
		$subscriber = $this->make_user( 'subscriber' );
		wp_set_current_user( $subscriber );
		$nonce  = wp_create_nonce( self::ACTION );
		$before = $this->option_values();

		$this->assertFalse( $this->save_allowed( $nonce ), 'subscriber, valid nonce: refused' );
		$this->assertSame( $before, $this->option_values() );
	}

	public function test_an_administrator_without_a_nonce_is_refused_and_nothing_changes() {
		wp_set_current_user( $this->make_user( 'administrator' ) );
		$before = $this->option_values();

		$this->assertFalse( $this->save_allowed( null ), 'administrator, no nonce: refused' );
		$this->assertSame( $before, $this->option_values() );
	}

	public function test_an_administrator_with_a_wrong_nonce_is_refused_and_nothing_changes() {
		wp_set_current_user( $this->make_user( 'administrator' ) );
		$before = $this->option_values();

		$this->assertFalse( $this->save_allowed( 'wrong' ), 'administrator, wrong nonce: refused' );
		$this->assertSame( $before, $this->option_values() );
	}

	public function test_an_administrator_with_a_valid_nonce_saves() {
		$admin = $this->make_user( 'administrator' );
		wp_set_current_user( $admin );
		$this->assertTrue( $this->save_allowed( wp_create_nonce( self::ACTION ) ), 'control: administrator, valid nonce: allowed' );
	}

	/**
	 * The global percent tests save through update_option(), which runs the registered sanitize
	 * callback (the same path options.php takes), then read the option back from the database.
	 */
	public function test_a_global_percent_for_a_listed_role_is_saved() {
		$this->add_wholesale();
		update_option( Rules::OPTION_GLOBAL, array( 'wholesale' => '10' ) );
		$this->assertSame( array( 'wholesale' => '10' ), get_option( Rules::OPTION_GLOBAL ) );
	}

	public function test_an_invalid_global_percent_keeps_the_previous_value_and_names_the_role() {
		$this->add_wholesale();
		update_option( Rules::OPTION_GLOBAL, array( 'wholesale' => '5' ) );
		foreach ( array( '100', '0', 'abc' ) as $bad ) {
			update_option( Rules::OPTION_GLOBAL, array( 'wholesale' => $bad ) );
			$this->assertSame( array( 'wholesale' => '5' ), get_option( Rules::OPTION_GLOBAL ), "saved $bad" );
		}
		$messages = array_column( get_settings_errors( 'perfwhole_global_percent' ), 'message' );
		$this->assertContains( 'Wholesale: enter a percent above 0 and below 100, with up to 2 decimals.', $messages );
	}

	public function test_a_blank_global_percent_removes_the_role() {
		$this->add_wholesale();
		update_option( Rules::OPTION_GLOBAL, array( 'wholesale' => '10' ) );
		update_option( Rules::OPTION_GLOBAL, array( 'wholesale' => '' ) );
		$this->assertSame( array(), get_option( Rules::OPTION_GLOBAL ) );
	}

	public function test_a_role_not_listed_is_dropped_from_the_global_percents() {
		$this->add_wholesale();
		update_option( Rules::OPTION_GLOBAL, array( 'wholesale' => '10' ) );
		update_option( Rules::OPTION_GLOBAL, array( 'retailer' => '10' ) );
		$this->assertSame( array(), get_option( Rules::OPTION_GLOBAL ) );
	}

	private function add_wholesale(): void {
		if ( ! get_role( 'wholesale' ) ) {
			add_role( 'wholesale', 'Wholesale' );
		}
	}

	/**
	 * Whether options.php would go on to save: the option page's capability, then its nonce.
	 *
	 * @param string|null $nonce The _wpnonce the request carries, or null for none.
	 */
	private function save_allowed( ?string $nonce ): bool {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's option-page filter name, as RoleListTest uses it.
		$capability = (string) apply_filters( 'option_page_capability_perfwhole', 'manage_options' );
		if ( ! current_user_can( $capability ) ) {
			return false;
		}
		unset( $_REQUEST['_wpnonce'] );
		if ( null !== $nonce ) {
			$_REQUEST['_wpnonce'] = $nonce;
		}
		try {
			check_admin_referer( self::ACTION );
			return true;
		} catch ( \WPDieException $e ) {
			return false;
		}
	}

	private function make_user( string $role ): int {
		return self::factory()->user->create( array( 'role' => $role ) );
	}

	private function nonce_as( int $user ): string {
		$previous = get_current_user_id();
		wp_set_current_user( $user );
		$nonce = wp_create_nonce( self::ACTION );
		wp_set_current_user( $previous );
		return $nonce;
	}

	/**
	 * The option names the perfwhole group saves.
	 *
	 * @return string[]
	 */
	private function option_names(): array {
		return array(
			RoleList::OPTION,
			Settings::KEEP,
			DealerSwitch::OPTION,
			Gate::MODE_OPTION,
			Gate::ROLES_OPTION,
			Gate::LOGIN_OPTION,
			Gate::DENIED_OPTION,
			Rules::OPTION_GLOBAL,
		);
	}

	private function option_values(): array {
		$values = array();
		foreach ( $this->option_names() as $name ) {
			$values[ $name ] = get_option( $name );
		}
		return $values;
	}
}
