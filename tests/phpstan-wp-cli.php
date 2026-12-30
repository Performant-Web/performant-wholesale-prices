<?php
/**
 * WP-CLI's Utils functions, for PHPStan only: WP-CLI is not a Composer dependency.
 *
 * @package Performant\WholesalePrices
 */

namespace WP_CLI\Utils;

if ( ! function_exists( 'WP_CLI\Utils\format_items' ) ) {
	/**
	 * @param string                           $format
	 * @param array<int, array<string, mixed>> $items
	 * @param string[]                         $fields
	 */
	function format_items( $format, $items, $fields ): void {
	}
}
