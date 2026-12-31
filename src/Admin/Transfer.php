<?php
/**
 * The Wholesale import and export screen (SPEC §7, §9).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Admin;

use Performant\WholesalePrices\Transfer\Exporter;
use Performant\WholesalePrices\Transfer\Importer;

/**
 * WooCommerce → Wholesale import and export: download the CSV, check an uploaded file (a dry run), then import.
 * The upload is read from PHP's temporary file and never moved into uploads. The checked rows wait in one
 * transient per user for an hour, so the file is not uploaded twice.
 */
final class Transfer {

	public const PAGE          = 'perfwhole-transfer';
	public const EXPORT_ACTION = 'perfwhole_export';
	public const IMPORT_ACTION = 'perfwhole_import';
	public const MAX_ROWS      = 5000;
	private const CAP          = 'manage_woocommerce';
	private const KEY          = 'perfwhole_import_';

	/**
	 * Hook the screen and the two admin-post actions. Call only in the admin.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( self::class, 'handle_export' ) );
		add_action( 'admin_post_' . self::IMPORT_ACTION, array( self::class, 'handle_import' ) );
	}

	/**
	 * Add the submenu page.
	 */
	public static function add_menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Wholesale import and export', 'performant-wholesale-prices-for-woocommerce' ),
			__( 'Wholesale import and export', 'performant-wholesale-prices-for-woocommerce' ),
			self::CAP,
			self::PAGE,
			array( self::class, 'render' )
		);
	}

	/**
	 * Refuse with 403 unless the user may and the nonce is valid.
	 *
	 * @param string $action Nonce action.
	 */
	private static function authorize( string $action ): void {
		if ( ! current_user_can( self::CAP ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
			wp_die( esc_html__( 'You do not have permission to do this.', 'performant-wholesale-prices-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Stream the CSV.
	 */
	public static function handle_export(): void {
		self::authorize( self::EXPORT_ACTION );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="wholesale-prices-' . wp_date( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( $out ) {
			Exporter::write( $out );
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		exit;
	}

	/**
	 * The import form's three steps: check the file, confirm, cancel.
	 */
	public static function handle_import(): void {
		self::authorize( self::IMPORT_ACTION );
		$user = get_current_user_id();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		$step  = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$file  = isset( $_FILES['perfwhole_file'] ) && is_array( $_FILES['perfwhole_file'] ) ? $_FILES['perfwhole_file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		// phpcs:enable
		$args = array();
		if ( 'check' === $step ) {
			self::check_upload( $user, $file );
		} elseif ( 'confirm' === $step ) {
			$args = array( 'done' => self::confirm( $user, $token ) );
		} elseif ( 'cancel' === $step ) {
			self::cancel( $user, $token );
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) ) );
		exit;
	}

	/**
	 * Check an uploaded file and keep the report for the screen.
	 *
	 * @param int                  $user User ID.
	 * @param array<string, mixed> $file The $_FILES entry.
	 */
	private static function check_upload( int $user, array $file ): void {
		$tmp  = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$name = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
		if ( ! isset( $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $tmp ) ) {
			self::keep( $user, self::refusal( __( 'The file did not upload. Choose a CSV file and try again.', 'performant-wholesale-prices-for-woocommerce' ) ) );
			return;
		}
		self::keep( $user, self::check_file( $tmp, $name ) );
	}

	/**
	 * The dry run of a file, as the data kept for the screen.
	 *
	 * @param string $path Readable file.
	 * @param string $name Its name, for the extension check.
	 * @return array{error: string, rows: list<array{row: int, product_id: int, role: string, result: string, status: string}>, changes: array<int, array<string, array<string, mixed>>>, token: string}
	 */
	public static function check_file( string $path, string $name ): array {
		$type = wp_check_filetype_and_ext( $path, $name, array( 'csv' => 'text/csv' ) );
		if ( 'csv' !== $type['ext'] || filesize( $path ) > wp_max_upload_size() ) {
			return self::refusal( __( 'Choose a .csv file.', 'performant-wholesale-prices-for-woocommerce' ) );
		}
		if ( self::data_rows( $path ) > self::MAX_ROWS ) {
			return self::refusal( __( 'This file has more than 5,000 rows. Use `wp performant-wholesale import` for larger files.', 'performant-wholesale-prices-for-woocommerce' ) );
		}
		$result = Importer::run( $path, true );
		return array(
			'error'   => $result['error'],
			'rows'    => $result['rows'],
			'changes' => $result['changes'],
			'token'   => wp_generate_password( 20, false ),
		);
	}

	/**
	 * Data rows of a file: its non-empty lines less the header. This counts physical lines, so a quoted cell
	 * with a newline counts more than once; that can only refuse a file just under the cap, never admit one over it.
	 *
	 * @param string $path Readable file.
	 */
	private static function data_rows( string $path ): int {
		$count  = 0;
		$handle = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $handle ) {
			return 0;
		}
		while ( false !== ( $line = fgets( $handle ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$count += '' === trim( $line ) ? 0 : 1;
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return max( 0, $count - 1 );
	}

	/**
	 * Data for a file we did not read.
	 *
	 * @param string $message Why.
	 * @return array{error: string, rows: list<array{row: int, product_id: int, role: string, result: string, status: string}>, changes: array<int, array<string, array<string, mixed>>>, token: string}
	 */
	private static function refusal( string $message ): array {
		return array(
			'error'   => $message,
			'rows'    => array(),
			'changes' => array(),
			'token'   => '',
		);
	}

	/**
	 * Keep a user's checked file for an hour.
	 *
	 * @param int                  $user User ID.
	 * @param array<string, mixed> $data From check_file().
	 */
	public static function keep( int $user, array $data ): void {
		set_transient( self::KEY . $user, $data, HOUR_IN_SECONDS );
	}

	/**
	 * Write the kept changes when the token is this user's current one.
	 *
	 * @param int    $user  User ID.
	 * @param string $token Token from the form.
	 * @return int Changes written; 0 when nothing was (expired, another token, errors).
	 */
	public static function confirm( int $user, string $token ): int {
		$kept = get_transient( self::KEY . $user );
		if ( ! is_array( $kept ) || '' === $token || ! hash_equals( (string) ( $kept['token'] ?? '' ), $token ) || self::count( $kept, 'error' ) > 0 || '' !== $kept['error'] ) {
			return 0;
		}
		$changes = self::count( $kept, 'changed' );
		Importer::apply( $kept['changes'] );
		delete_transient( self::KEY . $user );
		return $changes;
	}

	/**
	 * Drop the kept file when the token is this user's.
	 *
	 * @param int    $user  User ID.
	 * @param string $token Token from the form.
	 */
	public static function cancel( int $user, string $token ): void {
		$kept = get_transient( self::KEY . $user );
		if ( is_array( $kept ) && '' !== $token && hash_equals( (string) ( $kept['token'] ?? '' ), $token ) ) {
			delete_transient( self::KEY . $user );
		}
	}

	/**
	 * Rows of a status in the kept report.
	 *
	 * @param array<string, mixed> $kept   Kept data.
	 * @param string               $status 'error', 'changed' or 'unchanged'.
	 */
	private static function count( array $kept, string $status ): int {
		return count( array_filter( (array) $kept['rows'], static fn( $row ) => ( $row['status'] ?? '' ) === $status ) );
	}

	/**
	 * Print the page.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-wholesale-prices-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Wholesale import and export', 'performant-wholesale-prices-for-woocommerce' ) . '</h1>';
		TransferView::render( self::kept_for_screen() );
		echo '</div>';
	}

	/**
	 * The current user's kept data, with the token, or null.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function kept_for_screen(): ?array {
		$kept = get_transient( self::KEY . get_current_user_id() );
		return is_array( $kept ) ? $kept : null;
	}
}
