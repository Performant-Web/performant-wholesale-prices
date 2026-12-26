<?php
/**
 * Lifecycle: booting on a fresh site stores nothing (SPEC §14, F1 criterion 1).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Plugin;
use WP_UnitTestCase;

/**
 * Covers that the requirement gate and boot create no role, option or meta.
 */
class LifecycleTest extends WP_UnitTestCase {

	/**
	 * Whether Plugin::boot() had already run before this test, so tear_down can put that state back.
	 *
	 * @var bool
	 */
	private $was_booted = false;

	public function setUp(): void {
		parent::setUp();
		$this->was_booted = $this->booted_flag()->getValue( null );
	}

	public function tear_down() {
		remove_action( 'admin_notices', array( \Performant\WholesalePrices\Requirements::class, 'render_wc_notice' ) );
		// Later tests in this process must see the boot state they would see without this class.
		$this->booted_flag()->setValue( null, $this->was_booted );
		parent::tear_down();
	}

	public function test_boot_on_a_fresh_site_stores_nothing() {
		$before = $this->fresh_snapshot();
		$this->assert_snapshot_sees_a_write( $before );
		$this->reset_boot();

		Plugin::boot_for( '11.3.0' );

		$this->assertSame( $before, $this->snapshot() );
	}

	public function test_boot_without_woocommerce_stores_nothing() {
		$before = $this->fresh_snapshot();
		$this->assert_snapshot_sees_a_write( $before );
		$this->reset_boot();

		Plugin::boot_for( null );

		$this->assertSame( $before, $this->snapshot() );
	}

	/**
	 * The snapshot before boot, which must hold no perfwhole_ option or meta. Otherwise a write made while the
	 * test bootstrap loads would sit in the baseline and hide from the before-equals-after comparison.
	 *
	 * @return array
	 */
	private function fresh_snapshot() {
		$before = $this->snapshot();
		$this->assertSame( array(), $before['options'], 'A perfwhole_ option exists before boot.' );
		$this->assertSame( array(), $before['meta'], 'A _perfwhole_ meta key exists before boot.' );
		return $before;
	}

	/**
	 * Proves the snapshot would see a stored option, so "before equals after" means nothing was stored.
	 *
	 * @param array $before Snapshot taken before the canary write.
	 */
	private function assert_snapshot_sees_a_write( array $before ) {
		update_option( 'perfwhole_canary', 'yes' );
		$this->assertNotSame( $before, $this->snapshot() );
		delete_option( 'perfwhole_canary' );
	}

	private function reset_boot() {
		$this->booted_flag()->setValue( null, false );
	}

	/**
	 * The static flag that makes Plugin::boot_for() run once.
	 *
	 * @return \ReflectionProperty
	 */
	private function booted_flag() {
		$booted = new \ReflectionProperty( Plugin::class, 'booted' );
		$booted->setAccessible( true );
		return $booted;
	}

	/**
	 * Roles, perfwhole_ options and _perfwhole_ post meta, as sets.
	 *
	 * @return array
	 */
	private function snapshot() {
		global $wpdb;
		// Direct queries on purpose: the test must see every row, not what the options or meta caches hold.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$snapshot = array(
			'roles'   => array_keys( wp_roles()->roles ),
			'options' => $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'perfwhole_' ) . '%' ) ),
			'meta'    => $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_perfwhole_' ) . '%' ) ),
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $snapshot;
	}
}
