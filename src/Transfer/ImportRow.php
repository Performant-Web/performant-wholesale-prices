<?php
/**
 * One import row: which item it names, and what it would change (SPEC §7, §9).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Transfer;

use Performant\WholesalePrices\Admin\FieldMessages;
use Performant\WholesalePrices\Prices\Store;
use WP_Error;

/**
 * Finding the item and comparing the row with what is stored. Writes nothing; Importer writes.
 */
final class ImportRow {

	/**
	 * The item a row names, by product_id, else by SKU.
	 *
	 * @param string $product_id The product_id cell.
	 * @param string $sku        The sku cell, unescaped.
	 * @return int|string The ID, or the row error.
	 */
	public static function find( string $product_id, string $sku ) {
		if ( '' === $product_id && '' === $sku ) {
			return 'No product_id or sku';
		}
		$by_sku = '' === $sku ? 0 : (int) wc_get_product_id_by_sku( $sku );
		if ( '' === $product_id ) {
			return $by_sku ? self::check_type( $by_sku ) : "Unknown SKU: {$sku}";
		}
		if ( 1 !== preg_match( '/^[0-9]+$/', $product_id ) ) {
			return "Unknown product ID: {$product_id}";
		}
		$id = (int) $product_id;
		if ( '' !== $sku && $by_sku !== $id ) {
			return 'product_id and sku name different items';
		}
		return self::check_type( $id );
	}

	/**
	 * What the row changes for one item and role.
	 *
	 * @param int    $id     Item ID.
	 * @param string $role   Role slug.
	 * @param string $price  The price cell.
	 * @param string $breaks The breaks cell.
	 * @param string $name   Role display name.
	 * @return array{set: array<string, mixed>, said: list<string>}|string The values to save and their report, or the row error.
	 */
	public static function diff( int $id, string $role, string $price, string $breaks, string $name ) {
		$new_price = Store::parse_amount( $price );
		if ( is_wp_error( $new_price ) ) {
			return FieldMessages::amount( $new_price, $name );
		}
		$typed      = '' === $breaks ? array() : Csv::parse_breaks( $breaks );
		$new_breaks = Store::parse_breaks( $typed );
		if ( is_wp_error( $new_breaks ) ) {
			return self::breaks_error( $new_breaks, $typed );
		}
		$out       = array(
			'set'  => array(),
			'said' => array(),
		);
		$old_price = Store::prices( $id )[ $role ] ?? '';
		if ( (string) $old_price !== $new_price ) {
			$out['set']['prices'] = $new_price;
			$out['said'][]        = self::price_said( (string) $old_price, $new_price );
		}
		$old_breaks = Store::breaks( $id )[ $role ] ?? array();
		if ( $old_breaks != $new_breaks ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- stored qty may be a string.
			$out['set']['breaks'] = $new_breaks;
			$out['said'][]        = array() === $new_breaks ? 'cleared breaks' : 'set ' . count( $new_breaks ) . ' breaks';
		}
		return $out;
	}

	/**
	 * The item ID when it is a simple product, a variable product or a variation; else the row error.
	 *
	 * @param int $id Item ID.
	 * @return int|string
	 */
	private static function check_type( int $id ) {
		$product = $id > 0 ? wc_get_product( $id ) : false;
		if ( ! $product ) {
			return "Unknown product ID: {$id}";
		}
		if ( ! in_array( $product->get_type(), array( 'simple', 'variable', 'variation' ), true ) ) {
			return 'Not a simple product, variable product or variation';
		}
		return $id;
	}

	/**
	 * The report of a price change.
	 *
	 * @param string $was Stored price, '' for none.
	 * @param string $now New price, '' to clear.
	 */
	private static function price_said( string $was, string $now ): string {
		if ( '' === $now ) {
			return 'cleared price';
		}
		return '' === $was ? "set price {$now}" : "set price {$now} (was {$was})";
	}

	/**
	 * The F4 message for rejected breaks.
	 *
	 * @param WP_Error $error From Store::parse_breaks().
	 * @param array    $typed Rows as read.
	 * @phpstan-param list<array{qty: string, price: string}> $typed
	 */
	private static function breaks_error( WP_Error $error, array $typed ): string {
		$data = $error->get_error_data();
		$row  = is_array( $data ) && isset( $data['row'] ) ? (int) $data['row'] : 1;
		return 'Breaks were not saved: ' . FieldMessages::reason( $error, $row, $typed );
	}
}
