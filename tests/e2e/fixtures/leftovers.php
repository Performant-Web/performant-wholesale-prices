<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\WholesalePrices
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfwhole_like  = '%' . $wpdb->esc_like( 'perfwhole' ) . '%';
$perfwhole_found = array();
$perfwhole_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfwhole_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfwhole_found[] = $where . ':' . $name;
	}
};

$perfwhole_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfwhole_sites as $perfwhole_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfwhole_site );
	}
	$perfwhole_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfwhole_like ) );
	$perfwhole_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfwhole_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfwhole_hooks ) {
		foreach ( array_keys( (array) $perfwhole_hooks ) as $perfwhole_hook ) {
			if ( false !== strpos( (string) $perfwhole_hook, 'perfwhole' ) ) {
				$perfwhole_found[] = 'cron:' . $perfwhole_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfwhole_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfwhole' ) . '%' ) );
	$perfwhole_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfwhole_groups ) ) ) ) {
		$perfwhole_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfwhole_groups} WHERE slug LIKE %s", $perfwhole_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfwhole_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfwhole_like ) );
}
$perfwhole_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfwhole_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfwhole*' ) as $perfwhole_path ) {
	$perfwhole_found[] = 'uploads:' . basename( (string) $perfwhole_path );
}

$perfwhole_found = array_values( array_unique( $perfwhole_found ) );
sort( $perfwhole_found );
echo wp_json_encode( $perfwhole_found );
