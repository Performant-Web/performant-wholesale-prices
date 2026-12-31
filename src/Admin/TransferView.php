<?php
/**
 * The markup of the Wholesale import and export screen (SPEC §7, §9).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Admin;

use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Transfer\Importer;

/**
 * Prints the export button, the upload form and the dry-run report. Every cell is escaped on output.
 */
final class TransferView {

	/**
	 * Print the screen body.
	 *
	 * @param array<string, mixed>|null $kept The user's kept check, or null.
	 */
	public static function render( ?array $kept ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice.
		if ( isset( $_GET['done'] ) ) {
			$done = absint( wp_unslash( $_GET['done'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$text = $done > 0
				/* translators: %d: number of changes written. */
				? sprintf( _n( 'Imported %d change.', 'Imported %d changes.', $done, 'performant-wholesale-prices-for-woocommerce' ), $done )
				: __( 'Nothing was imported. Check the file again.', 'performant-wholesale-prices-for-woocommerce' );
			echo '<div class="notice notice-' . ( $done > 0 ? 'success' : 'warning' ) . '"><p>' . esc_html( $text ) . '</p></div>';
		}
		self::export();
		echo '<h2>' . esc_html__( 'Import', 'performant-wholesale-prices-for-woocommerce' ) . '</h2>';
		if ( null === $kept ) {
			echo '<p>' . esc_html__( 'Download the CSV, fill in the price and breaks columns, and upload it here. Nothing changes until you confirm.', 'performant-wholesale-prices-for-woocommerce' ) . '</p>';
		} else {
			self::report( $kept );
		}
		self::upload_form();
	}

	/**
	 * The export button, or the way to choose roles.
	 */
	private static function export(): void {
		echo '<h2>' . esc_html__( 'Export', 'performant-wholesale-prices-for-woocommerce' ) . '</h2>';
		if ( array() === RoleList::listed() ) {
			echo '<p>' . esc_html__( 'No dealer roles chosen.', 'performant-wholesale-prices-for-woocommerce' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=' . Settings::PAGE ) ) . '">' . esc_html__( 'Choose them in the settings.', 'performant-wholesale-prices-for-woocommerce' ) . '</a></p>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( Transfer::EXPORT_ACTION ) . '">';
		self::nonce( Transfer::EXPORT_ACTION );
		submit_button( __( 'Download CSV', 'performant-wholesale-prices-for-woocommerce' ), 'secondary', 'perfwhole_download', false );
		echo '</form>';
	}

	/**
	 * The file field and Check file.
	 */
	private static function upload_form(): void {
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( Transfer::IMPORT_ACTION ) . '"><input type="hidden" name="step" value="check">';
		self::nonce( Transfer::IMPORT_ACTION );
		echo '<p><label for="perfwhole_file">' . esc_html__( 'CSV file', 'performant-wholesale-prices-for-woocommerce' ) . '</label> ';
		echo '<input type="file" id="perfwhole_file" name="perfwhole_file" accept=".csv,text/csv"></p>';
		/* translators: %s: largest upload size, such as 64 MB. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Up to %s.', 'performant-wholesale-prices-for-woocommerce' ), size_format( wp_max_upload_size() ) ) ) . '</p>';
		submit_button( __( 'Check file', 'performant-wholesale-prices-for-woocommerce' ), 'primary', 'perfwhole_check', false );
		echo '</form>';
	}

	/**
	 * A nonce field with no id. The page has three forms, and an id must be unique on a page; the name and the
	 * check are unchanged, so check_admin_referer() passes for each form.
	 *
	 * @param string $action   Nonce action.
	 * @param bool   $referer  Whether to add the referer field.
	 */
	private static function nonce( string $action, bool $referer = true ): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_nonce_field() escapes its own output.
		echo str_replace( ' id="_wpnonce"', '', (string) wp_nonce_field( $action, '_wpnonce', $referer, false ) );
	}

	/**
	 * The dry-run report and the confirm form.
	 *
	 * @param array<string, mixed> $kept Kept check.
	 */
	private static function report( array $kept ): void {
		if ( '' !== $kept['error'] ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $kept['error'] ) . '</p></div>';
			return;
		}
		/**
		 * The report rows.
		 *
		 * @var list<array{row: int, product_id: int, role: string, result: string, status: string}> $rows
		 */
		$rows    = (array) $kept['rows'];
		$errors  = self::of( $rows, 'error' );
		$changes = self::of( $rows, 'changed' );
		$same    = self::of( $rows, 'unchanged' );
		echo '<p><strong>' . esc_html( Importer::totals( $rows ) ) . '</strong></p>';
		self::table( array_merge( $errors, $changes ) );
		if ( array() !== $same ) {
			/* translators: %d: number of unchanged rows. */
			echo '<details><summary>' . esc_html( sprintf( __( 'Show %d unchanged rows', 'performant-wholesale-prices-for-woocommerce' ), count( $same ) ) ) . '</summary>';
			self::table( $same );
			echo '</details>';
		}
		self::actions( (string) $kept['token'], array() === $errors ? count( $changes ) : -1 );
	}

	/**
	 * Rows of a status.
	 *
	 * @param list<array{row: int, product_id: int, role: string, result: string, status: string}> $rows   Report rows.
	 * @param string                                                                               $status Status.
	 * @return list<array{row: int, product_id: int, role: string, result: string, status: string}>
	 */
	private static function of( array $rows, string $status ): array {
		return array_values( array_filter( $rows, static fn( $row ) => $row['status'] === $status ) );
	}

	/**
	 * A table of report rows.
	 *
	 * @param list<array{row: int, product_id: int, role: string, result: string, status: string}> $rows Report rows.
	 */
	private static function table( array $rows ): void {
		if ( array() === $rows ) {
			return;
		}
		echo '<table class="widefat striped" style="max-width:60em"><thead><tr><th>' . esc_html__( 'Row', 'performant-wholesale-prices-for-woocommerce' ) . '</th><th>' . esc_html__( 'Product ID', 'performant-wholesale-prices-for-woocommerce' ) . '</th><th>' . esc_html__( 'Role', 'performant-wholesale-prices-for-woocommerce' ) . '</th><th>' . esc_html__( 'Result', 'performant-wholesale-prices-for-woocommerce' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( (string) $row['row'] ) . '</td><td>' . esc_html( $row['product_id'] > 0 ? (string) $row['product_id'] : '' ) . '</td><td>' . esc_html( $row['role'] ) . '</td><td>' . esc_html( $row['result'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * The Import and Cancel buttons; no Import when any row has an error.
	 *
	 * @param string $token   Kept-check token.
	 * @param int    $changes Changes to import; -1 when a row has an error.
	 */
	private static function actions( string $token, int $changes ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( Transfer::IMPORT_ACTION ) . '"><input type="hidden" name="token" value="' . esc_attr( $token ) . '">';
		self::nonce( Transfer::IMPORT_ACTION );
		if ( $changes > 0 ) {
			/* translators: %d: number of changes. */
			$label = sprintf( _n( 'Import %d change', 'Import %d changes', $changes, 'performant-wholesale-prices-for-woocommerce' ), $changes );
			echo '<button type="submit" name="step" value="confirm" class="button button-primary">' . esc_html( $label ) . '</button> ';
		} elseif ( 0 === $changes ) {
			echo '<p>' . esc_html__( 'Nothing to change.', 'performant-wholesale-prices-for-woocommerce' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Fix the rows with errors and check the file again. Nothing is imported while any row has an error.', 'performant-wholesale-prices-for-woocommerce' ) . '</p>';
		}
		echo '<button type="submit" name="step" value="cancel" class="button">' . esc_html__( 'Cancel', 'performant-wholesale-prices-for-woocommerce' ) . '</button></form>';
	}
}
