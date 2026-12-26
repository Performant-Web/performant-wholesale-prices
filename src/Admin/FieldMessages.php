<?php
/**
 * The texts shown when a price or break field is rejected (SPEC §8 F2, F3, F4; §9 row 13).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Admin;

use Performant\WholesalePrices\Prices\Store;
use WP_Error;

/**
 * Shared by the product fields and the variation fields so both say the same thing.
 */
final class FieldMessages {

	/**
	 * The message for a rejected amount.
	 *
	 * @param WP_Error $error Error from Store::parse_amount().
	 * @param string   $name  Role display name.
	 */
	public static function amount( WP_Error $error, string $name ): string {
		/* translators: 1: role name, 2: number of decimals */
		return sprintf( __( '%1$s price was not saved: enter a number of 0 or more with up to %2$d decimals.', 'performant-wholesale-prices-for-woocommerce' ), $name, wc_get_price_decimals() );
	}

	/**
	 * The message for a rejected list price. The list price is one field, so it names no role.
	 */
	public static function list_price(): string {
		/* translators: %d: number of decimals */
		return sprintf( __( 'List price was not saved: enter a number of 0 or more with up to %d decimals.', 'performant-wholesale-prices-for-woocommerce' ), wc_get_price_decimals() );
	}

	/**
	 * The reason a break table was rejected, naming the row.
	 *
	 * @param WP_Error $error Error from Store::parse_breaks().
	 * @param int      $row   1-based row number.
	 * @param array    $rows  Posted rows.
	 * @phpstan-param list<mixed> $rows
	 */
	public static function reason( WP_Error $error, int $row, array $rows ): string {
		switch ( $error->get_error_code() ) {
			case 'perfwhole_break_too_many':
				/* translators: %d: most rows */
				return sprintf( __( 'enter at most %d rows.', 'performant-wholesale-prices-for-woocommerce' ), Store::MAX_BREAKS );
			case 'perfwhole_break_quantity':
				/* translators: %d: row number */
				return sprintf( __( 'row %d: the quantity must be a whole number of 1 or more.', 'performant-wholesale-prices-for-woocommerce' ), $row );
			case 'perfwhole_break_duplicate':
				$qty = self::row_quantity( $rows, $row );
				/* translators: 1: row number, 2: quantity */
				return sprintf( __( 'row %1$d: quantity %2$d is used twice.', 'performant-wholesale-prices-for-woocommerce' ), $row, $qty );
			case 'perfwhole_break_rising':
				/* translators: %d: row number */
				return sprintf( __( 'row %d: the price is above the row before it.', 'performant-wholesale-prices-for-woocommerce' ), $row );
			case 'perfwhole_break_price':
				/* translators: %d: row number */
				return sprintf( __( 'row %d: enter a price.', 'performant-wholesale-prices-for-woocommerce' ), $row );
			default:
				/* translators: 1: row number, 2: number of decimals */
				return sprintf( __( 'row %1$d: enter a price of 0 or more with up to %2$d decimals.', 'performant-wholesale-prices-for-woocommerce' ), $row, wc_get_price_decimals() );
		}
	}

	/**
	 * The quantity of a row in the sorted table, for the duplicate message.
	 *
	 * @param array $rows   Posted rows.
	 * @phpstan-param list<mixed> $rows
	 * @param int   $number 1-based row number in sorted order.
	 */
	private static function row_quantity( array $rows, int $number ): int {
		$rows = array_values(
			array_filter(
				$rows,
				static fn( $r ) => is_array( $r ) && ( '' !== trim( (string) ( $r['qty'] ?? '' ) ) || '' !== trim( (string) ( $r['price'] ?? '' ) ) )
			)
		);
		usort( $rows, static fn( $a, $b ) => (int) ( $a['qty'] ?? 0 ) <=> (int) ( $b['qty'] ?? 0 ) );
		return (int) ( $rows[ $number - 1 ]['qty'] ?? 0 );
	}
}
