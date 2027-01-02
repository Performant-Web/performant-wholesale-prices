<?php
/**
 * Editor warning for a quantity break that is not below the percent price (SPEC §8 F12).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Admin;

use Performant\WholesalePrices\Prices\Rules;
use WC_Product;

/**
 * Compares a role's break rows with the price a category or global percent gives at quantity 1.
 * It changes no value: breaks stay as typed.
 */
final class BreakWarnings {

	/**
	 * Warnings for one role whose price at quantity 1 comes from a percent (no role price of its own).
	 *
	 * @param WC_Product $item  Product or variation.
	 * @param string     $role  Role slug.
	 * @param string     $name  Role display name.
	 * @param array      $rows  Break rows.
	 * @phpstan-param list<array{qty: int, price: string}> $rows
	 * @return array
	 * @phpstan-return list<string>
	 */
	public static function for_role( WC_Product $item, string $role, string $name, array $rows ): array {
		if ( array() === $rows ) {
			return array();
		}
		$base = (string) $item->get_price( 'edit' );
		if ( '' === $base ) {
			return array();
		}
		$found = self::percent_price( $item, $role, $base );
		if ( null === $found ) {
			return array();
		}
		$warnings = array();
		foreach ( $rows as $row ) {
			if ( (float) $row['price'] >= (float) $found[0] ) {
				/* translators: 1: quantity, 2: "category" or "every product", 3: role name, 4: the percent price */
				$warnings[] = sprintf( __( 'Break from %1$d is not below the %2$s price for %3$s (%4$s).', 'performant-wholesale-prices-for-woocommerce' ), (int) $row['qty'], $found[1], $name, $found[0] );
			}
		}
		return $warnings;
	}

	/**
	 * The percent price at quantity 1 and where it comes from, as the resolver orders them: category, then global.
	 *
	 * @param WC_Product $item Product or variation.
	 * @param string     $role Role slug.
	 * @param string     $base The store's current price.
	 * @return array{0: string, 1: string}|null
	 */
	private static function percent_price( WC_Product $item, string $role, string $base ): ?array {
		$category = Rules::category_price( $item, $role, $base );
		if ( null !== $category && (float) $category[0] <= (float) $base ) {
			return array( $category[0], __( 'category', 'performant-wholesale-prices-for-woocommerce' ) );
		}
		$global = Rules::global_price( $item, $role, $base );
		if ( null !== $global && (float) $global <= (float) $base ) {
			return array( $global, __( 'every product', 'performant-wholesale-prices-for-woocommerce' ) );
		}
		return null;
	}
}
