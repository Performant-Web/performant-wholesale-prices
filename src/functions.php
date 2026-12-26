<?php
/**
 * Global functions for developers.
 *
 * @package Performant\WholesalePrices
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'perfwhole_get_price' ) ) {
	/**
	 * The unit price a user pays for a product at a quantity, with the steps that explain it.
	 *
	 * @param WC_Product|int $product  Product object or id.
	 * @param int|null       $user_id  User id; null for the current user.
	 * @param int            $quantity Quantity.
	 * @return array|null array( 'price' => string, 'steps' => array ), or null for an unknown product.
	 * @phpstan-return array{price: string, steps: array<int, array<string, mixed>>}|null
	 */
	function perfwhole_get_price( $product, $user_id = null, $quantity = 1 ) {
		return Performant\WholesalePrices\Api::get_price( $product, null === $user_id ? null : (int) $user_id, (int) $quantity );
	}
}
