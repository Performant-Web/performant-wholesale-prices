<?php
/**
 * The CSV format of the export and import of role prices and breaks (SPEC §7, §9).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Transfer;

/**
 * The columns, and how a row is written. UTF-8 with a BOM, comma separated, "\n" line ends.
 */
final class Csv {

	public const BOM = "\xEF\xBB\xBF";

	/**
	 * The columns, in file order.
	 *
	 * @return string[]
	 */
	public static function columns(): array {
		return array( 'product_id', 'parent_id', 'sku', 'name', 'role', 'price', 'breaks' );
	}

	/**
	 * Write the BOM and the header row.
	 *
	 * @param resource $handle Open stream.
	 */
	public static function write_header( $handle ): void {
		fwrite( $handle, self::BOM ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		self::write_row( $handle, self::columns() );
	}

	/**
	 * Write one row.
	 *
	 * @param resource               $handle Open stream.
	 * @param array<int, int|string> $row    Cells, in column order.
	 */
	public static function write_row( $handle, array $row ): void {
		fputcsv( $handle, $row, ',', '"', '\\' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
	}

	/**
	 * Make a text cell safe to open in a spreadsheet: a leading = + - @ tab or carriage return gets a ' in front,
	 * as WooCommerce's own exporter does (WC_CSV_Exporter::escape_data).
	 *
	 * @param string $text Cell text.
	 * @return string
	 */
	public static function escape_text( string $text ): string {
		if ( '' !== $text && in_array( $text[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $text;
		}
		return $text;
	}

	/**
	 * The breaks cell: qty:price pairs joined by ";" in ascending quantity.
	 *
	 * @param array<int, array{qty: int, price: string}> $rows Break rows of one role.
	 * @return string
	 */
	public static function format_breaks( array $rows ): string {
		usort( $rows, static fn( $a, $b ) => $a['qty'] <=> $b['qty'] );
		$pairs = array();
		foreach ( $rows as $row ) {
			$pairs[] = $row['qty'] . ':' . $row['price'];
		}
		return implode( ';', $pairs );
	}

	/**
	 * Undo escape_text(): a leading ' before = + - @ tab or carriage return is removed.
	 *
	 * @param string $text Cell text as read.
	 * @return string
	 */
	public static function unescape_text( string $text ): string {
		if ( strlen( $text ) > 1 && "'" === $text[0] && self::escape_text( substr( $text, 1 ) ) === $text ) {
			return substr( $text, 1 );
		}
		return $text;
	}

	/**
	 * Read the breaks cell back into rows as typed, for Store::parse_breaks().
	 *
	 * @param string $cell The breaks cell, "12:72;48:65".
	 * @return list<array{qty: string, price: string}>
	 */
	public static function parse_breaks( string $cell ): array {
		$rows = array();
		foreach ( explode( ';', $cell ) as $pair ) {
			$parts  = explode( ':', $pair, 2 );
			$rows[] = array(
				'qty'   => trim( $parts[0] ),
				'price' => trim( $parts[1] ?? '' ),
			);
		}
		return $rows;
	}

	/**
	 * Map column names to positions from the header row; a UTF-8 BOM on the first cell is removed.
	 *
	 * @param array<int, string|null> $header Header cells.
	 * @return array<string, int>
	 */
	public static function header_map( array $header ): array {
		$map = array();
		foreach ( $header as $index => $name ) {
			$name = strtolower( trim( (string) $name ) );
			if ( 0 === $index && str_starts_with( $name, self::BOM ) ) {
				$name = trim( substr( $name, strlen( self::BOM ) ) );
			}
			if ( '' !== $name && ! isset( $map[ $name ] ) ) {
				$map[ $name ] = $index;
			}
		}
		return $map;
	}
}
