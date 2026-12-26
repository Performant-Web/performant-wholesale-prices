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

// WooCommerce classes and functions the product fields call, for PHPStan only.
if ( ! class_exists( 'WC_Product' ) ) {
	class WC_Product {
		public function get_id(): int {
			return 0;
		}
		public function get_type(): string {
			return 'simple';
		}
		/** @param string|string[] $type */
		public function is_type( $type ): bool {
			return true;
		}
		/** @param mixed $value */
		public function update_meta_data( string $key, $value ): void {}
		public function delete_meta_data( string $key ): void {}
	}
}

if ( ! class_exists( 'WC_Admin_Meta_Boxes' ) ) {
	class WC_Admin_Meta_Boxes {
		public static function add_error( string $text ): void {}
	}
}

if ( ! function_exists( 'woocommerce_wp_text_input' ) ) {
	/** @param array<string, mixed> $field */
	function woocommerce_wp_text_input( array $field ): void {}
}

if ( ! function_exists( 'get_woocommerce_currency_symbol' ) ) {
	function get_woocommerce_currency_symbol(): string {
		return '$';
	}
}

if ( ! function_exists( 'wc_format_localized_price' ) ) {
	/** @param string|float $value */
	function wc_format_localized_price( $value ): string {
		return (string) $value;
	}
}
