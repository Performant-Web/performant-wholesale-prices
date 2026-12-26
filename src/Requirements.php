<?php
/**
 * Minimum PHP and WordPress versions.
 *
 * Loaded before the version check, so it must parse on old PHP: no PHP 8 syntax.
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices;

/**
 * Checks the running PHP and WordPress against the minimums (80% rule, factory DECISIONS.md row 29).
 */
final class Requirements {

	const MIN_PHP = '8.0';
	const MIN_WP  = '6.8';
	const MIN_WC  = '11.2';

	/**
	 * Whether the running versions meet the minimums. No translation calls, so it is safe while plugins load.
	 *
	 * @param string $php_version Running PHP version.
	 * @param string $wp_version  Running WordPress version (pre-release suffixes allowed).
	 * @return bool
	 */
	public static function are_met( $php_version, $wp_version ) {
		return version_compare( $php_version, self::MIN_PHP, '>=' )
			&& version_compare( self::release( $wp_version ), self::MIN_WP, '>=' );
	}

	/**
	 * Unmet requirements as human-readable messages; empty when all are met.
	 *
	 * @param string $php_version Running PHP version.
	 * @param string $wp_version  Running WordPress version (pre-release suffixes allowed).
	 * @return string[]
	 */
	public static function unmet( $php_version, $wp_version ) {
		$unmet = array();
		if ( version_compare( $php_version, self::MIN_PHP, '<' ) ) {
			/* translators: 1: required PHP version, 2: running PHP version. */
			$unmet[] = sprintf( __( 'Performant Wholesale Prices for WooCommerce needs PHP %1$s or newer; this site runs %2$s.', 'performant-wholesale-prices-for-woocommerce' ), self::MIN_PHP, $php_version );
		}
		if ( version_compare( self::release( $wp_version ), self::MIN_WP, '<' ) ) {
			/* translators: 1: required WordPress version, 2: running WordPress version. */
			$unmet[] = sprintf( __( 'Performant Wholesale Prices for WooCommerce needs WordPress %1$s or newer; this site runs %2$s.', 'performant-wholesale-prices-for-woocommerce' ), self::MIN_WP, $wp_version );
		}
		return $unmet;
	}

	/**
	 * Whether WooCommerce is present and at least MIN_WC. No translation calls, so it is safe at plugins_loaded.
	 *
	 * @param string|null $wc_version Running WooCommerce version, or null when WooCommerce is not loaded.
	 * @return bool
	 */
	public static function wc_met( $wc_version ) {
		return null !== $wc_version && version_compare( self::release( $wc_version ), self::MIN_WC, '>=' );
	}

	/**
	 * Unmet WooCommerce requirement as a human-readable message; empty when met.
	 *
	 * @param string|null $wc_version Running WooCommerce version, or null when WooCommerce is not loaded.
	 * @return string[]
	 */
	public static function wc_unmet( $wc_version ) {
		if ( null === $wc_version ) {
			return array( __( 'Performant Wholesale Prices for WooCommerce needs WooCommerce to be installed and active.', 'performant-wholesale-prices-for-woocommerce' ) );
		}
		if ( self::wc_met( $wc_version ) ) {
			return array();
		}
		/* translators: 1: required WooCommerce version, 2: running WooCommerce version. */
		return array( sprintf( __( 'Performant Wholesale Prices for WooCommerce needs WooCommerce %1$s or newer; this site runs %2$s.', 'performant-wholesale-prices-for-woocommerce' ), self::MIN_WC, $wc_version ) );
	}

	/**
	 * The running WooCommerce version, or null when WooCommerce is not loaded. Read at plugins_loaded, after WooCommerce's files are in.
	 *
	 * @return string|null
	 */
	public static function wc_version() {
		return defined( 'WC_VERSION' ) ? (string) constant( 'WC_VERSION' ) : null;
	}

	/**
	 * Show the unmet PHP and WordPress requirements on the Plugins screen only.
	 *
	 * @return void
	 */
	public static function render_notice() {
		self::print_notices( self::unmet( PHP_VERSION, get_bloginfo( 'version' ) ) );
	}

	/**
	 * Show the unmet WooCommerce requirement on the Plugins screen only.
	 *
	 * @return void
	 */
	public static function render_wc_notice() {
		self::print_notices( self::wc_unmet( self::wc_version() ) );
	}

	/**
	 * Print each message as an error notice, but only on the Plugins screen.
	 *
	 * @param string[] $messages Already translated messages.
	 * @return void
	 */
	private static function print_notices( array $messages ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		foreach ( $messages as $message ) {
			printf( '<div class="notice notice-error" data-perfwhole-notice><p>%s</p></div>', esc_html( $message ) );
		}
	}

	/**
	 * The release number without a pre-release suffix, so 6.8-RC1 counts as 6.8.
	 *
	 * @param string $wp_version WordPress version.
	 * @return string
	 */
	private static function release( $wp_version ) {
		return (string) preg_replace( '/-.*$/', '', $wp_version );
	}
}
