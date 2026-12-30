<?php
/**
 * Reads a CSV file of role prices and quantity breaks, validates every row and writes it all or nothing (SPEC §7, §9).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Transfer;

use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;

/**
 * Every row goes through Prices\Store's rules. If any row has an error nothing is written: a half-applied
 * price list would charge dealers a mix of old and new prices. Writes only our own meta (Must never 1).
 */
final class Importer {

	/**
	 * Import a file.
	 *
	 * @param string $path    CSV file.
	 * @param bool   $dry_run Validate and report only.
	 * @return array{error: string, written: bool, rows: list<array{row: int, product_id: int, role: string, result: string, status: string}>, changes: array<int, array<string, array<string, mixed>>>}
	 */
	public static function run( string $path, bool $dry_run ): array {
		$handle = is_readable( $path ) ? fopen( $path, 'r' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $handle ) {
			return self::failure( "Cannot read {$path}." );
		}
		$header = fgetcsv( $handle, 0, ',', '"', '\\' );
		$map    = Csv::header_map( is_array( $header ) ? $header : array() );
		$error  = self::missing_column( $map );
		if ( '' !== $error ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return self::failure( $error );
		}
		$report  = array();
		$changes = array();
		$seen    = array();
		$line    = 1;
		while ( false !== ( $cells = fgetcsv( $handle, 0, ',', '"', '\\' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			++$line;
			if ( array( null ) === $cells ) {
				continue;
			}
			$report[] = self::row( $line, self::cells( $cells, $map ), $seen, $changes );
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$has_error = in_array( 'error', array_column( $report, 'status' ), true );
		$written   = ! $dry_run && ! $has_error;
		if ( $written ) {
			self::apply( $changes );
		}
		return array(
			'error'   => '',
			'written' => $written,
			'rows'    => $report,
			'changes' => $changes,
		);
	}

	/**
	 * The totals line: "N rows: X changes, Y unchanged, Z errors."
	 *
	 * @param list<array{status: string}> $rows Report rows.
	 */
	public static function totals( array $rows ): string {
		$count = array_count_values( array_column( $rows, 'status' ) );
		return sprintf( '%d rows: %d changes, %d unchanged, %d errors.', count( $rows ), $count['changed'] ?? 0, $count['unchanged'] ?? 0, $count['error'] ?? 0 );
	}

	/**
	 * A report for a file that could not be read at all.
	 *
	 * @param string $message Why.
	 * @return array{error: string, written: bool, rows: list<array{row: int, product_id: int, role: string, result: string, status: string}>, changes: array<int, array<string, array<string, mixed>>>}
	 */
	private static function failure( string $message ): array {
		return array(
			'error'   => $message,
			'written' => false,
			'rows'    => array(),
			'changes' => array(),
		);
	}

	/**
	 * The first required column the header lacks, as an error; '' when none.
	 *
	 * @param array<string, int> $map Column positions.
	 */
	private static function missing_column( array $map ): string {
		foreach ( array( 'role', 'price', 'breaks' ) as $name ) {
			if ( ! isset( $map[ $name ] ) ) {
				return "Missing column: {$name}";
			}
		}
		if ( ! isset( $map['product_id'] ) && ! isset( $map['sku'] ) ) {
			return 'Missing column: product_id or sku';
		}
		return '';
	}

	/**
	 * The cells this importer reads, by name, trimmed; '' for a missing column.
	 *
	 * @param array<int, string|null> $cells Row cells.
	 * @param array<string, int>      $map   Column positions.
	 * @return array{product_id: string, sku: string, role: string, price: string, breaks: string}
	 */
	private static function cells( array $cells, array $map ): array {
		$out = array();
		foreach ( array( 'product_id', 'sku', 'role', 'price', 'breaks' ) as $name ) {
			$out[ $name ] = isset( $map[ $name ] ) ? trim( (string) ( $cells[ $map[ $name ] ] ?? '' ) ) : '';
		}
		$out['sku'] = Csv::unescape_text( $out['sku'] );
		return $out;
	}

	/**
	 * Validate one row and record its changes.
	 *
	 * @param int   $line    File line.
	 * @param array $cells   Cells, from cells().
	 * @param array $seen    Item|role => first line.
	 * @param array $changes Item ID => 'prices'|'breaks' => role => value.
	 * @phpstan-param array{product_id: string, sku: string, role: string, price: string, breaks: string} $cells
	 * @phpstan-param array<string, int> $seen
	 * @phpstan-param array<int, array<string, array<string, mixed>>> $changes
	 * @return array{row: int, product_id: int, role: string, result: string, status: string}
	 */
	private static function row( int $line, array $cells, array &$seen, array &$changes ): array {
		$found = ImportRow::find( $cells['product_id'], $cells['sku'] );
		$id    = is_int( $found ) ? $found : 0;
		$role  = $cells['role'];
		$entry = array(
			'row'        => $line,
			'product_id' => $id,
			'role'       => $role,
			'result'     => '',
			'status'     => 'error',
		);
		$error = is_string( $found ) ? $found : self::role_error( $role );
		if ( '' === $error && isset( $seen[ "{$id}|{$role}" ] ) ) {
			$error = 'Duplicate of row ' . $seen[ "{$id}|{$role}" ];
		}
		if ( '' !== $error ) {
			$entry['result'] = $error;
			return $entry;
		}
		$seen[ "{$id}|{$role}" ] = $line;

		$diff = ImportRow::diff( $id, $role, $cells['price'], $cells['breaks'], self::role_name( $role ) );
		if ( is_string( $diff ) ) {
			$entry['result'] = $diff;
			return $entry;
		}
		foreach ( $diff['set'] as $kind => $value ) {
			$changes[ $id ][ $kind ][ $role ] = $value;
		}
		$entry['result'] = array() === $diff['said'] ? 'unchanged' : implode( '; ', $diff['said'] );
		$entry['status'] = array() === $diff['said'] ? 'unchanged' : 'changed';
		return $entry;
	}

	/**
	 * Why a role cannot be imported; '' when it can.
	 *
	 * @param string $role Role slug.
	 */
	private static function role_error( string $role ): string {
		return in_array( $role, RoleList::listed(), true ) ? '' : "Not a dealer role: {$role}";
	}

	/**
	 * A role's display name, for the F2 messages.
	 *
	 * @param string $role Role slug.
	 */
	private static function role_name( string $role ): string {
		$names = wp_roles()->get_names();
		return isset( $names[ $role ] ) ? translate_user_role( $names[ $role ] ) : $role;
	}

	/**
	 * Write the changes through Prices\Store and drop each changed item's cached ranges.
	 *
	 * @param array $changes Item ID => 'prices'|'breaks' => role => value, from row() or run()'s 'changes'.
	 * @phpstan-param array<int, array<string, array<string, mixed>>> $changes
	 */
	public static function apply( array $changes ): void {
		foreach ( $changes as $id => $change ) {
			if ( $id < 1 ) {
				continue;
			}
			if ( isset( $change['prices'] ) ) {
				Store::save_prices( $id, $change['prices'] );
			}
			if ( isset( $change['breaks'] ) ) {
				Store::save_breaks( $id, $change['breaks'] );
			}
			wc_delete_product_transients( $id );
		}
	}
}
