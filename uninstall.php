<?php
/**
 * Uninstall: removes the options, role prices, breaks, list prices and cached ranges of every site,
 * unless "Keep data on uninstall" was ticked. Products and orders are never touched, and the Dealer
 * role stays, because users may hold it (SPEC §14).
 *
 * @package Performant\WholesalePrices
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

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

	// Each site keeps or loses its own data, by its own "Keep data" choice.
	if ( ! in_array( get_option( 'perfwhole_keep_data', 'no' ), array( '1', 1, true, 'yes', 'on' ), true ) ) {
		foreach ( array( 'perfwhole_roles', 'perfwhole_visibility', 'perfwhole_visibility_roles', 'perfwhole_login_text', 'perfwhole_denied_text', 'perfwhole_dealer_coupons', 'perfwhole_keep_data' ) as $perfwhole_option ) {
			delete_option( $perfwhole_option );
		}

		// The price range cache, `perfwhole_vp_{product id}` (Prices\Cache); a timeout row goes with its value.
		foreach ( array( '_transient_perfwhole_', '_transient_timeout_perfwhole_' ) as $perfwhole_prefix ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup of rows that no cache group holds.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $perfwhole_prefix ) . '%' ) );
		}

		// Role prices, breaks and list prices, on products and variations. Only our own rows go.
		foreach ( array( '_perfwhole_prices', '_perfwhole_breaks', '_perfwhole_list_price' ) as $perfwhole_meta_key ) {
			delete_post_meta_by_key( $perfwhole_meta_key );
		}
	}

	if ( is_multisite() ) {
		restore_current_blog();
	}
}
