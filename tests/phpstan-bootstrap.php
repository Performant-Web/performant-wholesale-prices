<?php
/**
 * Constants PHPStan can't see (defined by WordPress at runtime).
 *
 * @package Performant\WholesalePrices
 */

define( 'WP_UNINSTALL_PLUGIN', 'performant-wholesale-prices-for-woocommerce/performant-wholesale-prices-for-woocommerce.php' );

// WooCommerce functions the plugin calls; WooCommerce is not a Composer dependency, so PHPStan can't see them.
if ( ! function_exists( 'wc_format_decimal' ) ) {
	/**
	 * @param string|int|float $number
	 * @param int|bool         $dp
	 * @param bool             $trim_zeros
	 */
	function wc_format_decimal( $number, $dp = false, $trim_zeros = false ): string {
		return (string) $number;
	}
}

if ( ! function_exists( 'wc_get_price_decimals' ) ) {
	function wc_get_price_decimals(): int {
		return 2;
	}
}
