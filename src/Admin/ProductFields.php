<?php
/**
 * Role price and quantity-break fields on a product's General tab (SPEC §8 F2, F4; §9 row 13).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Admin;

use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Admin_Meta_Boxes;
use WC_Product;
use WP_Error;

/**
 * Shows one block per listed role and saves it with the product, through the product object's meta so a
 * save costs no extra queries of its own (SPEC §10). It never touches _price or _regular_price.
 */
final class ProductFields {

	/**
	 * Hook the fields and the save.
	 */
	public static function register(): void {
		add_action( 'woocommerce_product_options_general_product_data', array( self::class, 'render' ) );
		add_action( 'woocommerce_admin_process_product_object', array( self::class, 'save' ) );
	}

	/**
	 * Whether the product type gets our fields.
	 *
	 * @param string $type Product type.
	 */
	private static function supports( string $type ): bool {
		return in_array( $type, array( 'simple', 'variable' ), true );
	}

	/**
	 * Print the block. Shown for simple and variable products by WooCommerce's own show_if classes.
	 */
	public static function render(): void {
		global $product_object;
		if ( $product_object instanceof WC_Product && ! self::supports( $product_object->get_type() ) ) {
			return;
		}
		$id    = $product_object instanceof WC_Product ? $product_object->get_id() : 0;
		$roles = RoleList::listed();
		echo '<div class="options_group show_if_simple show_if_variable">';
		if ( array() === $roles ) {
			printf(
				'<p class="form-field"><span>%s <a href="%s">%s</a></span></p>',
				esc_html__( 'Choose dealer roles in WooCommerce → Wholesale Prices to set their prices here.', 'performant-wholesale-prices-for-woocommerce' ),
				esc_url( admin_url( 'admin.php?page=' . Settings::PAGE ) ),
				esc_html__( 'Open settings', 'performant-wholesale-prices-for-woocommerce' )
			);
		}
		$prices = $id ? Store::prices( $id ) : array();
		$breaks = $id ? Store::breaks( $id ) : array();
		$names  = wp_roles()->get_names();
		foreach ( $roles as $role ) {
			$name = translate_user_role( $names[ $role ] ?? $role );
			self::render_role( $role, $name, $prices[ $role ] ?? '', $breaks[ $role ] ?? array(), $product_object instanceof WC_Product && $product_object->is_type( 'variable' ) );
		}
		echo '</div>';
	}

	/**
	 * Print one role's price field and break rows.
	 *
	 * @param string $role     Role slug.
	 * @param string $name     Role display name.
	 * @param string $price    Stored price.
	 * @param array  $rows     Stored break rows.
	 * @phpstan-param list<array{qty: int, price: string}> $rows
	 * @param bool   $variable Whether the product is variable.
	 */
	private static function render_role( string $role, string $name, string $price, array $rows, bool $variable ): void {
		$description = $variable ? __( 'Used for every variation whose own field is blank.', 'performant-wholesale-prices-for-woocommerce' ) : '';
		woocommerce_wp_text_input(
			array(
				'id'          => 'perfwhole_price_' . $role,
				'name'        => 'perfwhole_price[' . $role . ']',
				/* translators: 1: role name, 2: currency symbol */
				'label'       => sprintf( __( '%1$s price (%2$s)', 'performant-wholesale-prices-for-woocommerce' ), $name, get_woocommerce_currency_symbol() ),
				'value'       => $price,
				'description' => $description,
				'desc_tip'    => false,
			)
		);
		echo '<div class="form-field"><details><summary>';
		/* translators: %s: role name */
		echo esc_html( sprintf( __( 'Quantity breaks for %s', 'performant-wholesale-prices-for-woocommerce' ), $name ) );
		echo '</summary><table><thead><tr><th>' . esc_html__( 'From quantity', 'performant-wholesale-prices-for-woocommerce' ) . '</th><th>' . esc_html__( 'Price', 'performant-wholesale-prices-for-woocommerce' ) . '</th></tr></thead><tbody>';
		for ( $n = 0; $n < Store::MAX_BREAKS; $n++ ) {
			$qty   = isset( $rows[ $n ]['qty'] ) ? (string) $rows[ $n ]['qty'] : '';
			$value = isset( $rows[ $n ]['price'] ) ? (string) $rows[ $n ]['price'] : '';
			$base  = 'perfwhole_breaks[' . $role . '][' . $n . ']';
			/* translators: %d: row number */
			$qty_label = sprintf( __( 'From quantity, row %d', 'performant-wholesale-prices-for-woocommerce' ), $n + 1 );
			/* translators: %d: row number */
			$price_label = sprintf( __( 'Price, row %d', 'performant-wholesale-prices-for-woocommerce' ), $n + 1 );
			printf(
				'<tr><td><input type="text" inputmode="numeric" name="%1$s[qty]" value="%2$s" aria-label="%3$s"></td><td><input type="text" name="%1$s[price]" value="%4$s" aria-label="%5$s"></td></tr>',
				esc_attr( $base ),
				esc_attr( $qty ),
				esc_attr( $qty_label ),
				esc_attr( wc_format_localized_price( $value ) ),
				esc_attr( $price_label )
			);
		}
		echo '</tbody></table></details></div>';
	}

	/**
	 * Save the posted fields onto the product object WooCommerce is about to save.
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public static function save( WC_Product $product ): void {
		if ( ! self::supports( $product->get_type() ) || ! self::may_save( $product ) ) {
			return;
		}
		$roles = RoleList::listed();
		if ( array() === $roles ) {
			return;
		}
		$id     = $product->get_id();
		$prices = $id ? Store::prices( $id ) : array();
		$breaks = $id ? Store::breaks( $id ) : array();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in may_save().
		$posted_prices = isset( $_POST['perfwhole_price'] ) && is_array( $_POST['perfwhole_price'] ) ? map_deep( wp_unslash( $_POST['perfwhole_price'] ), 'sanitize_text_field' ) : array();
		$posted_breaks = isset( $_POST['perfwhole_breaks'] ) && is_array( $_POST['perfwhole_breaks'] ) ? map_deep( wp_unslash( $_POST['perfwhole_breaks'] ), 'sanitize_text_field' ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$names = wp_roles()->get_names();

		foreach ( $roles as $role ) {
			$name = translate_user_role( $names[ $role ] ?? $role );
			if ( isset( $posted_prices[ $role ] ) && is_scalar( $posted_prices[ $role ] ) ) {
				self::apply_price( $prices, $role, $name, (string) $posted_prices[ $role ] );
			}
			if ( isset( $posted_breaks[ $role ] ) && is_array( $posted_breaks[ $role ] ) ) {
				self::apply_breaks( $breaks, $role, $name, array_values( $posted_breaks[ $role ] ) );
			}
		}
		self::set_meta( $product, Store::META_PRICES, $prices );
		self::set_meta( $product, Store::META_BREAKS, $breaks );
	}

	/**
	 * Whether this request may save our fields: capability and WooCommerce's meta-box nonce.
	 *
	 * @param WC_Product $product Product being saved.
	 */
	private static function may_save( WC_Product $product ): bool {
		$nonce = isset( $_POST['woocommerce_meta_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'woocommerce_save_data' ) ) {
			return false;
		}
		$id = $product->get_id();
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers these for the product post type.
		return $id ? current_user_can( 'edit_product', $id ) : current_user_can( 'edit_products' );
	}

	/**
	 * Validate and apply one role's price; on error the old value stays and a message is queued.
	 *
	 * @param array  $prices Prices map, changed in place.
	 * @phpstan-param array<string, string> $prices
	 * @param string $role   Role slug.
	 * @param string $name   Role display name.
	 * @param string $raw    Posted value.
	 */
	private static function apply_price( array &$prices, string $role, string $name, string $raw ): void {
		$clean = Store::parse_amount( $raw );
		if ( is_wp_error( $clean ) ) {
			WC_Admin_Meta_Boxes::add_error( self::amount_message( $clean, $name ) );
			return;
		}
		if ( '' === $clean ) {
			unset( $prices[ $role ] );
			return;
		}
		$prices[ $role ] = $clean;
		if ( 0.0 === (float) $clean ) {
			/* translators: %s: role name */
			WC_Admin_Meta_Boxes::add_error( sprintf( __( '%1$s price is 0: %1$s customers get this product free.', 'performant-wholesale-prices-for-woocommerce' ), $name ) );
		}
	}

	/**
	 * Validate and apply one role's break rows; on error the old rows stay and a message is queued.
	 *
	 * @param array  $breaks Breaks map, changed in place.
	 * @phpstan-param array<string, list<array{qty: int, price: string}>> $breaks
	 * @param string $role   Role slug.
	 * @param string $name   Role display name.
	 * @param array  $rows   Posted rows.
	 * @phpstan-param list<mixed> $rows
	 */
	private static function apply_breaks( array &$breaks, string $role, string $name, array $rows ): void {
		$clean = Store::parse_breaks( $rows );
		if ( is_wp_error( $clean ) ) {
			$row = (int) ( $clean->get_error_data()['row'] ?? 0 );
			/* translators: 1: role name, 2: the reason, which names the row */
			WC_Admin_Meta_Boxes::add_error( sprintf( __( 'Quantity breaks for %1$s were not saved: %2$s', 'performant-wholesale-prices-for-woocommerce' ), $name, self::break_message( $clean, $row, $rows ) ) );
			return;
		}
		if ( array() === $clean ) {
			unset( $breaks[ $role ] );
			return;
		}
		$breaks[ $role ] = $clean;
	}

	/**
	 * Store a map on the product object, or remove it when empty.
	 *
	 * @param WC_Product $product  Product.
	 * @param string     $meta_key Meta key.
	 * @param array      $map      Map to store.
	 * @phpstan-param array<string, mixed> $map
	 */
	private static function set_meta( WC_Product $product, string $meta_key, array $map ): void {
		if ( array() === $map ) {
			$product->delete_meta_data( $meta_key );
			return;
		}
		$product->update_meta_data( $meta_key, $map );
	}

	/**
	 * The message for a rejected amount.
	 *
	 * @param WP_Error $error Error from Store::parse_amount().
	 * @param string   $name  Role display name.
	 */
	private static function amount_message( WP_Error $error, string $name ): string {
		/* translators: 1: role name, 2: number of decimals */
		return sprintf( __( '%1$s price was not saved: enter a number of 0 or more with up to %2$d decimals.', 'performant-wholesale-prices-for-woocommerce' ), $name, wc_get_price_decimals() );
	}

	/**
	 * The reason a break table was rejected, naming the row.
	 *
	 * @param WP_Error $error Error from Store::parse_breaks().
	 * @param int      $row   1-based row number.
	 * @param array    $rows  Posted rows.
	 * @phpstan-param list<mixed> $rows
	 */
	private static function break_message( WP_Error $error, int $row, array $rows ): string {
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
