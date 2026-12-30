<?php
/**
 * WP-CLI: wp performant-wholesale export (SPEC §7, §9).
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
}
