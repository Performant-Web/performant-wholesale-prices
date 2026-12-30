<?php
/**
 * WP-CLI: wp performant-wholesale export and import (SPEC §7, §9).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Transfer;

use Performant\WholesalePrices\Roles\RoleList;
use WP_CLI;

/**
 * Role prices and quantity breaks, as CSV.
 */
final class Command {

	/**
	 * Hook the command; only inside WP-CLI.
	 */
	public static function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'performant-wholesale export', array( self::class, 'export' ) );
			WP_CLI::add_command( 'performant-wholesale import', array( self::class, 'import' ) );
		}
	}

	/**
	 * Export role prices and quantity breaks as CSV.
	 *
	 * ## OPTIONS
	 *
	 * [--file=<path>]
	 * : Write to this file instead of stdout. Refused if it exists, unless --force.
	 *
	 * [--force]
	 * : Overwrite the file.
	 *
	 * @param array<int, string>         $args       Positional arguments (none).
	 * @param array<string, string|bool> $assoc_args Flags.
	 */
	public static function export( $args, $assoc_args ): void {
		unset( $args );
		if ( array() === RoleList::listed() ) {
			WP_CLI::error( 'No dealer roles chosen. Choose them on WooCommerce → Wholesale Prices.' );
		}
		$file = isset( $assoc_args['file'] ) ? (string) $assoc_args['file'] : '';
		if ( '' !== $file && file_exists( $file ) && empty( $assoc_args['force'] ) ) {
			WP_CLI::error( "The file {$file} exists. Use --force to overwrite it." );
		}
		$handle = fopen( '' === $file ? 'php://output' : $file, 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $handle ) {
			WP_CLI::error( "Cannot write to {$file}." );
		}
		$rows = Exporter::write( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fwrite( STDERR, "Exported {$rows} rows.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	}

	/**
	 * Import role prices and quantity breaks from CSV. Every row is checked first; if any row has an error,
	 * nothing is written. A blank price or breaks cell removes that role's price or breaks.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : The CSV file, in the export's format.
	 *
	 * [--dry-run]
	 * : Check every row and report what would change; write nothing.
	 *
	 * [--format=<format>]
	 * : Report format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 * ---
	 *
	 * @param array<int, string>         $args       The file.
	 * @param array<string, string|bool> $assoc_args Flags.
	 */
	public static function import( $args, $assoc_args ): void {
		$dry_run = ! empty( $assoc_args['dry-run'] );
		$result  = Importer::run( (string) ( $args[0] ?? '' ), $dry_run );
		if ( '' !== $result['error'] ) {
			WP_CLI::error( $result['error'] );
		}
		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		if ( array() !== $result['rows'] ) {
			WP_CLI\Utils\format_items( $format, $result['rows'], array( 'row', 'product_id', 'role', 'result' ) );
		}
		WP_CLI::log( Importer::totals( $result['rows'] ) );
		if ( in_array( 'error', array_column( $result['rows'], 'status' ), true ) ) {
			if ( ! $dry_run ) {
				WP_CLI::warning( 'Nothing was written: fix the rows with errors and import again.' );
			}
			WP_CLI::halt( 1 );
		}
		if ( ! $dry_run ) {
			WP_CLI::success( 'Imported.' );
		}
	}
}
