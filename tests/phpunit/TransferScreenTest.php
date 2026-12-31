<?php
/**
 * The Wholesale import and export screen: refusals, the row limit, the kept check and the confirm (SPEC §7).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Admin\Transfer;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Product_Simple;
use WP_UnitTestCase;
use WPDieException;

/**
 * Covers Admin\Transfer's handlers and its check/confirm steps.
 */
class TransferScreenTest extends WP_UnitTestCase {

	private const HEADER = "product_id,parent_id,sku,name,role,price,breaks\n";

	/**
	 * Files written by the test.
	 *
	 * @var string[]
	 */
	private array $files = array();

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		get_role( 'administrator' )->add_cap( 'manage_woocommerce' );
	}

	public function tear_down() {
		foreach ( $this->files as $file ) {
			wp_delete_file( $file );
		}
		delete_option( RoleList::OPTION );
		remove_role( 'wholesale' );
		get_role( 'administrator' )->remove_cap( 'manage_woocommerce' );
		$_REQUEST = array();
		$_POST    = array();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function simple(): int {
		$product = new WC_Product_Simple();
		$product->set_name( 'Widget' );
		$product->set_regular_price( '100' );
		return $product->save();
	}

	private function file( string $text ): string {
		$path          = (string) wp_tempnam( 'perfwhole-transfer' );
		$this->files[] = $path;
		file_put_contents( $path, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		return $path;
	}

	private function admin(): int {
		$id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $id );
		return $id;
	}

	/**
	 * Run a handler and report whether it was refused with a 403.
	 *
	 * @param string $handler Method of Transfer.
	 */
	private function refused( string $handler ): bool {
		try {
			Transfer::$handler();
		} catch ( WPDieException $e ) {
			return 403 === $e->getCode();
		}
		return false;
	}

	public function test_export_and_import_posts_without_the_nonce_or_the_capability_are_refused_with_403(): void {
		$id = $this->simple();
		foreach ( array( 'handle_export', 'handle_import' ) as $handler ) {
			wp_set_current_user( 0 );
			$_REQUEST['_wpnonce'] = wp_create_nonce( 'perfwhole_' . ( 'handle_export' === $handler ? 'export' : 'import' ) );
			$this->assertTrue( $this->refused( $handler ), "{$handler}: anonymous" );

			wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			$_REQUEST['_wpnonce'] = wp_create_nonce( 'perfwhole_' . ( 'handle_export' === $handler ? 'export' : 'import' ) );
			$this->assertTrue( $this->refused( $handler ), "{$handler}: subscriber with their own nonce" );

			$this->admin();
			unset( $_REQUEST['_wpnonce'] );
			$this->assertTrue( $this->refused( $handler ), "{$handler}: administrator, no nonce" );
			$_REQUEST['_wpnonce'] = 'wrong';
			$this->assertTrue( $this->refused( $handler ), "{$handler}: administrator, wrong nonce" );
		}
		$this->assertSame( array(), Store::prices( $id ) );
		$this->assertFalse( get_transient( 'perfwhole_import_' . get_current_user_id() ) );
	}

	public function test_a_file_of_5001_data_rows_is_refused(): void {
		$rows = str_repeat( "1,0,,,wholesale,5,\n", Transfer::MAX_ROWS + 1 );
		$data = Transfer::check_file( $this->file( self::HEADER . $rows ), 'big.csv' );
		$this->assertStringContainsString( 'more than 5,000 rows', $data['error'] );
		$this->assertSame( array(), $data['rows'] );
	}

	public function test_a_file_that_is_not_csv_is_refused(): void {
		$data = Transfer::check_file( $this->file( self::HEADER ), 'prices.php' );
		$this->assertNotSame( '', $data['error'] );
	}

	public function test_a_valid_file_stores_the_transient_and_writes_nothing_until_confirmed(): void {
		$user = $this->admin();
		$id   = $this->simple();
		$data = Transfer::check_file( $this->file( self::HEADER . "{$id},0,,,wholesale,80,\n" ), 'p.csv' );
		$this->assertSame( '', $data['error'] );
		Transfer::keep( $user, $data );

		$this->assertIsArray( get_transient( 'perfwhole_import_' . $user ) );
		$this->assertSame( array(), Store::prices( $id ), 'the check wrote nothing' );

		$this->assertSame( 1, Transfer::confirm( $user, $data['token'] ) );
		$this->assertSame( array( 'wholesale' => '80' ), Store::prices( $id ) );
		$this->assertFalse( get_transient( 'perfwhole_import_' . $user ), 'the transient is deleted' );
	}

	public function test_an_expired_or_another_users_token_writes_nothing(): void {
		$user = $this->admin();
		$id   = $this->simple();
		$data = Transfer::check_file( $this->file( self::HEADER . "{$id},0,,,wholesale,80,\n" ), 'p.csv' );
		$this->assertSame( 0, Transfer::confirm( $user, $data['token'] ), 'nothing kept: expired' );

		Transfer::keep( $user, $data );
		$this->assertSame( 0, Transfer::confirm( $user, 'another-token' ), 'wrong token' );
		$this->assertSame( 0, Transfer::confirm( $user + 1, $data['token'] ), 'another user has nothing kept' );
		$this->assertSame( array(), Store::prices( $id ) );
	}

	public function test_a_file_with_an_error_row_cannot_be_confirmed(): void {
		$user = $this->admin();
		$id   = $this->simple();
		$data = Transfer::check_file( $this->file( self::HEADER . "{$id},0,,,wholesale,80,\n{$id},0,,,nobody,80,\n" ), 'p.csv' );
		Transfer::keep( $user, $data );
		$this->assertSame( 0, Transfer::confirm( $user, $data['token'] ) );
		$this->assertSame( array(), Store::prices( $id ) );
	}

	public function test_cancel_deletes_the_kept_check(): void {
		$user = $this->admin();
		$data = Transfer::check_file( $this->file( self::HEADER ), 'p.csv' );
		Transfer::keep( $user, $data );
		Transfer::cancel( $user, $data['token'] );
		$this->assertFalse( get_transient( 'perfwhole_import_' . $user ) );
	}

	public function test_the_screen_prints_no_id_twice_with_or_without_a_report(): void {
		$user = $this->admin();
		$id   = $this->simple();
		$this->assertNoRepeatedId( 'empty state' );

		Transfer::keep( $user, Transfer::check_file( $this->file( self::HEADER . "{$id},0,,,wholesale,80,\n" ), 'p.csv' ) );
		$this->assertNoRepeatedId( 'report' );
	}

	/**
	 * Render the screen and fail, naming each id, when one appears more than once.
	 *
	 * @param string $state Which state of the screen, for the failure message.
	 */
	private function assertNoRepeatedId( string $state ): void {
		ob_start();
		Transfer::render();
		$html = (string) ob_get_clean();
		preg_match_all( '/\sid="([^"]*)"/', $html, $matches );
		$repeated = array_keys( array_filter( array_count_values( $matches[1] ), static fn( int $n ) => $n > 1 ) );
		$this->assertSame( array(), $repeated, "{$state}: ids printed more than once" );
	}
}
