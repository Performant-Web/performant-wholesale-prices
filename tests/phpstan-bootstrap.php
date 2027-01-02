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

if ( ! function_exists( 'wc_get_price_decimal_separator' ) ) {
	function wc_get_price_decimal_separator(): string {
		return '.';
	}
}

if ( ! function_exists( 'wc_get_product_cat_ids' ) ) {
	/**
	 * @return int[]
	 */
	function wc_get_product_cat_ids( int $product_id ): array {
		return array();
	}
}

// WooCommerce classes and functions the product fields and the resolver call, for PHPStan only.
if ( ! class_exists( 'WC_Product' ) ) {
	class WC_Product {
		public function get_id(): int {
			return 0;
		}
		public function get_parent_id(): int {
			return 0;
		}
		public function get_type(): string {
			return 'simple';
		}
		public function get_name(): string {
			return '';
		}
		public function get_sku(): string {
			return '';
		}
		public function get_regular_price(): string {
			return '';
		}
		/** @return int[] */
		public function get_children(): array {
			return array();
		}
		/** @param string $context */
		public function get_price( $context = 'view' ): string {
			return '';
		}
		/** @param string $context */
		public function get_sale_price( $context = 'view' ): string {
			return '';
		}
		/** @param string $context */
		public function is_on_sale( $context = 'view' ): bool {
			return false;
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

if ( ! class_exists( 'WC_Product_Variation' ) ) {
	class WC_Product_Variation extends WC_Product {}
}

if ( ! function_exists( 'wc_get_formatted_variation' ) ) {
	/**
	 * @param mixed $variation Variation.
	 * @param bool  $flat      Flat text.
	 */
	function wc_get_formatted_variation( $variation, $flat = false ): string {
		return '';
	}
}

if ( ! class_exists( 'WC_Admin_Meta_Boxes' ) ) {
	class WC_Admin_Meta_Boxes {
		public static function add_error( string $text ): void {}
	}
}

if ( ! function_exists( 'wc_get_product' ) ) {
	/**
	 * @param mixed $the_product Product or id.
	 * @return WC_Product|false
	 */
	function wc_get_product( $the_product = false ) {
		return false;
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

// Price display helpers the break table calls, for PHPStan only.
if ( ! function_exists( 'wc_get_price_to_display' ) ) {
	/**
	 * @param WC_Product           $product Product.
	 * @param array<string, mixed> $args    Arguments.
	 */
	function wc_get_price_to_display( $product, $args = array() ): float {
		return 0.0;
	}
}

if ( ! function_exists( 'wc_price' ) ) {
	/**
	 * @param float $price Price.
	 */
	function wc_price( $price ): string {
		return (string) $price;
	}
}

// Used by Visibility\Storefront.
if ( ! function_exists( 'wc_get_page_permalink' ) ) {
	function wc_get_page_permalink( string $page ): string {
		return '';
	}
}

if ( ! function_exists( 'wc_add_notice' ) ) {
	function wc_add_notice( string $message, string $type = 'success' ): void {
	}
}

// WP-CLI, for PHPStan only: the command class calls it and WP-CLI is not a Composer dependency.
if ( ! class_exists( 'WP_CLI' ) ) {
	class WP_CLI {
		/**
		 * @param string $name
		 * @param mixed  $callable
		 */
		public static function add_command( $name, $callable ): void {}

		/**
		 * @param string $message
		 * @return never
		 */
		public static function error( $message ) {
			exit( 1 );
		}

		/**
		 * @param string $message
		 */
		public static function log( $message ): void {}

		/**
		 * @param string $message
		 */
		public static function warning( $message ): void {}

		/**
		 * @param string $message
		 */
		public static function success( $message ): void {}

		/**
		 * @param int $code
		 * @return never
		 */
		public static function halt( $code ) {
			exit( $code );
		}
	}
}

if ( ! function_exists( 'wc_get_product_id_by_sku' ) ) {
	function wc_get_product_id_by_sku( string $sku ): int {
		return 0;
	}
}

if ( ! function_exists( 'wc_delete_product_transients' ) ) {
	function wc_delete_product_transients( int $post_id = 0 ): void {
	}
}
