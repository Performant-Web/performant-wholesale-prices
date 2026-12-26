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

	public function tear_down() {
		remove_action( 'admin_notices', array( \Performant\WholesalePrices\Requirements::class, 'render_wc_notice' ) );
		parent::tear_down();
	}

	public function test_boot_on_a_fresh_site_stores_nothing() {
		$before = $this->snapshot();
		$this->reset_boot();

		Plugin::boot_for( '11.3.0' );

		$this->assertSame( $before, $this->snapshot() );
	}

	public function test_boot_without_woocommerce_stores_nothing() {
		$before = $this->snapshot();
		$this->reset_boot();

		Plugin::boot_for( null );

		$this->assertSame( $before, $this->snapshot() );
	}

	private function reset_boot() {
		$booted = new \ReflectionProperty( Plugin::class, 'booted' );
		$booted->setValue( null, false );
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
