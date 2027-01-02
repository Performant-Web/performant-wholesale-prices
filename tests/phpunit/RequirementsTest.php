<?php
/**
 * Requirement checks: PHP 8.0+ and WordPress 6.8+ (DECISIONS.md row 29).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Plugin;
use Performant\WholesalePrices\Requirements;
use WP_UnitTestCase;

/**
 * Covers Requirements::unmet().
 */
class RequirementsTest extends WP_UnitTestCase {

	public function test_minimums_match_the_spec() {
		$this->assertSame( '8.0', Requirements::MIN_PHP );
		$this->assertSame( '6.8', Requirements::MIN_WP );
	}

	public function test_supported_versions_have_no_unmet_requirements() {
		$this->assertSame( array(), Requirements::unmet( '8.0.0', '6.8' ) );
		$this->assertSame( array(), Requirements::unmet( '8.5.1', '7.2-alpha-61000' ) );
	}

	public function test_old_php_is_reported() {
		$unmet = Requirements::unmet( '7.4.33', '6.8' );
		$this->assertCount( 1, $unmet );
		$this->assertStringContainsString( '8.0', $unmet[0] );
	}

	public function test_old_wordpress_is_reported() {
		$unmet = Requirements::unmet( '8.3.0', '6.7.2' );
		$this->assertCount( 1, $unmet );
		$this->assertStringContainsString( '6.8', $unmet[0] );
	}

	public function test_both_old_are_both_reported() {
		$this->assertCount( 2, Requirements::unmet( '7.4.0', '6.5' ) );
	}

	public function test_are_met_agrees_with_unmet() {
		$this->assertTrue( Requirements::are_met( '8.0.0', '6.8-RC1' ) );
		$this->assertFalse( Requirements::are_met( '7.4.33', '6.8' ) );
		$this->assertFalse( Requirements::are_met( '8.3.0', '6.7.2' ) );
	}

	public function test_plugin_header_matches_the_minimums() {
		$data = get_plugin_data( PERFWHOLE_FILE, false, false );
		$this->assertSame( Requirements::MIN_PHP, $data['RequiresPHP'] );
		$this->assertSame( Requirements::MIN_WP, $data['RequiresWP'] );
	}

	public function test_woocommerce_minimum_matches_the_spec_and_the_header() {
		$this->assertSame( '11.2', Requirements::MIN_WC );
		$header = (string) file_get_contents( PERFWHOLE_FILE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$this->assertMatchesRegularExpression( '/^\s*\*\s*WC requires at least:\s*' . preg_quote( Requirements::MIN_WC, '/' ) . '\s*$/m', $header );
	}

	public function test_missing_woocommerce_is_reported() {
		$unmet = Requirements::wc_unmet( null );
		$this->assertCount( 1, $unmet );
		$this->assertStringContainsString( 'WooCommerce to be installed', $unmet[0] );
	}

	public function test_old_woocommerce_is_reported_with_both_versions() {
		$unmet = Requirements::wc_unmet( '11.1.0' );
		$this->assertCount( 1, $unmet );
		$this->assertStringContainsString( '11.2', $unmet[0] );
		$this->assertStringContainsString( '11.1.0', $unmet[0] );
	}

	public function test_supported_woocommerce_has_no_unmet_requirement() {
		$this->assertSame( array(), Requirements::wc_unmet( '11.2.0' ) );
		$this->assertSame( array(), Requirements::wc_unmet( '11.3.0' ) );
		$this->assertTrue( Requirements::wc_met( '11.2.0-beta.1' ) );
		$this->assertFalse( Requirements::wc_met( null ) );
		$this->assertFalse( Requirements::wc_met( '11.1.0' ) );
	}

	public function test_woocommerce_gate_stops_boot_before_any_component_hooks() {
		$booted = perfwhole_accessible( new \ReflectionProperty( Plugin::class, 'booted' ) );
		$booted->setValue( null, false );
		$loaded_before = did_action( 'perfwhole_loaded' );

		Plugin::boot_for( '11.1.0' );

		$this->assertSame( $loaded_before, did_action( 'perfwhole_loaded' ) );
		$this->assertNotFalse( has_action( 'admin_notices', array( Requirements::class, 'render_wc_notice' ) ) );
		remove_action( 'admin_notices', array( Requirements::class, 'render_wc_notice' ) );
	}
}
