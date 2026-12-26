<?php
/**
 * Storage for role prices, quantity breaks and the list price, on products and variations (SPEC §9, §14).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Prices;

use WP_Error;

/**
 * Reads and writes our own post meta and validates amounts and break rows. It never writes the prices
 * WooCommerce charges (_price, _regular_price, _sale_price): SPEC §7. The fields and the resolver call it.
 */
final class Store {

	public const META_PRICES     = '_perfwhole_prices';
	public const META_BREAKS     = '_perfwhole_breaks';
	public const META_LIST_PRICE = '_perfwhole_list_price';

	/**
	 * Most quantity-break rows per role (SPEC F4).
	 */
	public const MAX_BREAKS = 10;

	/**
	 * Role prices: role slug => price string.
	 *
	 * @param int $id Product or variation ID.
	 * @return array
	 * @phpstan-return array<string, string>
	 */
	public static function prices( int $id ): array {
		return self::read_map( $id, self::META_PRICES );
	}

	/**
	 * Quantity breaks: role slug => list of array( 'qty' => int, 'price' => string ).
	 *
	 * @param int $id Product or variation ID.
	 * @return array
	 * @phpstan-return array<string, list<array{qty: int, price: string}>>
	 */
	public static function breaks( int $id ): array {
		return self::read_map( $id, self::META_BREAKS );
	}

	/**
	 * The list price, or null when none is stored.
	 *
	 * @param int $id Product or variation ID.
	 * @return string|null
	 */
	public static function list_price( int $id ): ?string {
		$price = get_post_meta( $id, self::META_LIST_PRICE, true );
		return is_string( $price ) && '' !== $price ? $price : null;
	}

	/**
	 * Replace the given roles' prices; a blank price removes that role. Other roles are kept.
	 *
	 * @param int   $id      Product or variation ID.
	 * @param array $by_role Role slug => clean price string (see parse_amount()).
	 * @phpstan-param positive-int $id
	 * @phpstan-param array<string, string> $by_role
	 */
	public static function save_prices( int $id, array $by_role ): void {
		self::merge_map( $id, self::META_PRICES, $by_role );
	}

	/**
	 * Replace the given roles' break rows; an empty list removes that role. Other roles are kept.
	 *
	 * @param int   $id      Product or variation ID.
	 * @param array $by_role Role slug => rows from parse_breaks().
	 * @phpstan-param positive-int $id
	 * @phpstan-param array<string, list<array{qty: int, price: string}>> $by_role
	 */
	public static function save_breaks( int $id, array $by_role ): void {
		self::merge_map( $id, self::META_BREAKS, $by_role );
	}

	/**
	 * Store the list price, or delete it when blank.
	 *
	 * @param int         $id    Product or variation ID.
	 * @param string|null $price Clean price string, or null/'' to delete.
	 * @phpstan-param positive-int $id
	 */
	public static function save_list_price( int $id, ?string $price ): void {
		if ( null === $price || '' === $price ) {
			delete_post_meta( $id, self::META_LIST_PRICE );
			return;
		}
		update_post_meta( $id, self::META_LIST_PRICE, $price );
	}

	/**
	 * Validate one amount typed by a merchant.
	 *
	 * @param string $raw What was typed.
	 * @return string|WP_Error '' when blank, the amount in WooCommerce's decimal format, or an error code.
	 */
	public static function parse_amount( string $raw ) {
		$amount = trim( $raw );
		if ( '' === $amount ) {
			return '';
		}
		// Letters and other symbols are refused before WooCommerce strips them away.
		if ( 1 !== preg_match( '/^-?[0-9.,]+$/', $amount ) ) {
			return new WP_Error( 'perfwhole_not_a_number' );
		}
		$value = wc_format_decimal( $amount );
		if ( 1 !== preg_match( '/^-?[0-9]*\.?[0-9]+$/', $value ) ) {
			return new WP_Error( 'perfwhole_not_a_number' );
		}
		if ( str_starts_with( $value, '-' ) ) {
			return new WP_Error( 'perfwhole_negative' );
		}
		$parts = explode( '.', $value );
		if ( isset( $parts[1] ) && strlen( $parts[1] ) > wc_get_price_decimals() ) {
			return new WP_Error( 'perfwhole_too_many_decimals' );
		}
		return $value;
	}

	/**
	 * Validate one role's break rows. Blank rows are dropped; the result is sorted by quantity.
	 *
	 * @param array $rows Rows of array( 'qty' => ..., 'price' => ... ), as typed.
	 * @return array|WP_Error Clean rows, or an error whose data names the 1-based row in sorted order.
	 * @phpstan-param list<mixed> $rows
	 * @phpstan-return list<array{qty: int, price: string}>|WP_Error
	 */
	public static function parse_breaks( array $rows ) {
		$rows = array_values( array_filter( $rows, static fn( $row ) => ! self::is_blank_break( $row ) ) );
		if ( count( $rows ) > self::MAX_BREAKS ) {
			return new WP_Error( 'perfwhole_break_too_many', '', array( 'row' => self::MAX_BREAKS + 1 ) );
		}
		// Sorting before the row checks makes the row numbers in errors match the sorted table.
		usort( $rows, static fn( $a, $b ) => (int) self::cell( $a, 'qty' ) <=> (int) self::cell( $b, 'qty' ) );

		$clean = array();
		foreach ( $rows as $index => $row ) {
			$entry = self::parse_break_row( $row, $index + 1 );
			if ( is_wp_error( $entry ) ) {
				return $entry;
			}
			$clean[] = $entry;
		}
		return self::check_order( $clean );
	}

	/**
	 * Read one stored map, treating anything that is not an array as empty.
	 *
	 * @param int    $id       Product or variation ID.
	 * @param string $meta_key Meta key.
	 * @return array
	 * @phpstan-return array<string, mixed>
	 */
	private static function read_map( int $id, string $meta_key ): array {
		$map = get_post_meta( $id, $meta_key, true );
		return is_array( $map ) ? $map : array();
	}

	/**
	 * Apply new values for some roles to the stored map, and delete the meta when nothing is left.
	 *
	 * @param int    $id       Product or variation ID.
	 * @param string $meta_key Meta key.
	 * @param array  $by_role  Role slug => new value; a blank value removes that role.
	 * @phpstan-param positive-int $id
	 * @phpstan-param array<string, mixed> $by_role
	 */
	private static function merge_map( int $id, string $meta_key, array $by_role ): void {
		$map = self::read_map( $id, $meta_key );
		foreach ( $by_role as $role => $value ) {
			if ( self::is_blank( $value ) ) {
				unset( $map[ $role ] );
			} else {
				$map[ $role ] = $value;
			}
		}
		if ( array() === $map ) {
			delete_post_meta( $id, $meta_key );
			return;
		}
		update_post_meta( $id, $meta_key, $map );
	}

	/**
	 * Whether a value means "no value" for a role.
	 *
	 * @param mixed $value Value to test.
	 * @return bool Whether it means "no value" for a role.
	 */
	private static function is_blank( $value ): bool {
		return null === $value || '' === $value || array() === $value;
	}

	/**
	 * Whether a break row has both cells blank.
	 *
	 * @param mixed $row Break row as typed.
	 */
	private static function is_blank_break( $row ): bool {
		return '' === self::cell( $row, 'qty' ) && '' === self::cell( $row, 'price' );
	}

	/**
	 * Validate one break row.
	 *
	 * @param mixed $row    Break row as typed.
	 * @param int   $number 1-based row number, for the error data.
	 * @return array|WP_Error
	 * @phpstan-return array{qty: int, price: string}|WP_Error
	 */
	private static function parse_break_row( $row, int $number ) {
		$qty = self::cell( $row, 'qty' );
		if ( 1 !== preg_match( '/^[0-9]+$/', $qty ) || (int) $qty < 1 ) {
			return new WP_Error( 'perfwhole_break_quantity', '', array( 'row' => $number ) );
		}
		$price = self::parse_amount( self::cell( $row, 'price' ) );
		if ( is_wp_error( $price ) ) {
			return new WP_Error( $price->get_error_code(), '', array( 'row' => $number ) );
		}
		if ( '' === $price ) {
			return new WP_Error( 'perfwhole_break_price', '', array( 'row' => $number ) );
		}
		return array(
			'qty'   => (int) $qty,
			'price' => $price,
		);
	}

	/**
	 * Check that the sorted rows have no repeated quantity and no price above the row before.
	 *
	 * @param array $rows Clean rows, sorted by quantity.
	 * @return array|WP_Error
	 * @phpstan-param list<array{qty: int, price: string}> $rows
	 * @phpstan-return list<array{qty: int, price: string}>|WP_Error
	 */
	private static function check_order( array $rows ) {
		foreach ( $rows as $index => $row ) {
			if ( 0 === $index ) {
				continue;
			}
			$previous = $rows[ $index - 1 ];
			$number   = $index + 1;
			if ( $row['qty'] === $previous['qty'] ) {
				return new WP_Error( 'perfwhole_break_duplicate', '', array( 'row' => $number ) );
			}
			if ( (float) $row['price'] > (float) $previous['price'] ) {
				return new WP_Error( 'perfwhole_break_rising', '', array( 'row' => $number ) );
			}
		}
		return $rows;
	}

	/**
	 * One cell of a break row, trimmed; '' when missing or not a scalar.
	 *
	 * @param mixed  $row Break row as typed.
	 * @param string $key 'qty' or 'price'.
	 * @return string
	 */
	private static function cell( $row, string $key ): string {
		if ( ! is_array( $row ) || ! isset( $row[ $key ] ) || ! is_scalar( $row[ $key ] ) ) {
			return '';
		}
		return trim( (string) $row[ $key ] );
	}
}
