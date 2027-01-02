<?php
/**
 * Uninstall (SPEC §14): removes the options, role prices, breaks, list prices, percent rules (v0.3) and our transients,
 * unless the owner ticked "Keep data on uninstall"; then only that option goes. Products, categories, orders, every
 * WooCommerce price and the Dealer role (users may hold it) are never touched. On a network, each site
 * is handled by its own box.
 *
 * @package Performant\WholesalePrices
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// A closure, not a named function: tests include this file more than once.
$perfwhole_uninstall_site = static function () {
	global $wpdb;

	$keep = 'yes' === get_option( 'perfwhole_keep_data', 'no' );
	delete_option( 'perfwhole_keep_data' );
	if ( $keep ) {
		return;
	}

	$options = array( 'perfwhole_roles', 'perfwhole_visibility', 'perfwhole_visibility_roles', 'perfwhole_login_text', 'perfwhole_denied_text', 'perfwhole_dealer_coupons', 'perfwhole_global_percent', 'perfwhole_cat_percent_terms' );
	foreach ( $options as $option ) {
		delete_option( $option );
	}
	foreach ( array( '_perfwhole_prices', '_perfwhole_breaks', '_perfwhole_list_price' ) as $meta_key ) {
		delete_post_meta_by_key( $meta_key );
	}
	delete_metadata( 'term', 0, '_perfwhole_cat_percent', '', true );

	// One query for every price-range and import transient and its timeout; there is no API to delete transients by prefix.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_perfwhole_vp_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_perfwhole_vp_' ) . '%',
			$wpdb->esc_like( '_transient_perfwhole_import_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_perfwhole_import_' ) . '%'
		)
	);
	wp_cache_delete( 'alloptions', 'options' );
	// With a persistent object cache the transients live in the cache, not the table.
	if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
		wp_cache_flush_group( 'transient' );
	}
};

if ( ! is_multisite() ) {
	$perfwhole_uninstall_site();
	return;
}

$perfwhole_offset = 0;
do {
	$perfwhole_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 100,
			'offset' => $perfwhole_offset,
		)
	);
	foreach ( $perfwhole_sites as $perfwhole_site ) {
		switch_to_blog( (int) $perfwhole_site );
		$perfwhole_uninstall_site();
		restore_current_blog();
	}
	$perfwhole_offset += 100;
	$perfwhole_more    = 100 === count( $perfwhole_sites );
} while ( $perfwhole_more );
