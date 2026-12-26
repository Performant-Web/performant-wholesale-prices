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
			$name     = translate_user_role( $names[ $role ] ?? $role );
			$variable = $product_object instanceof WC_Product && $product_object->is_type( 'variable' );
			self::render_role(
				$role,
				$name,
				$prices[ $role ] ?? '',
				$breaks[ $role ] ?? array(),
				array(
					'id'          => 'perfwhole_price_' . $role,
					'name'        => 'perfwhole_price[' . $role . ']',
					'breaks'      => 'perfwhole_breaks[' . $role . ']',
					'description' => $variable ? __( 'Used for every variation whose own field is blank.', 'performant-wholesale-prices-for-woocommerce' ) : '',
					'placeholder' => '',
					'empty'       => '',
				)
			);
		}
		if ( array() !== $roles ) {
			self::render_list_price( 'perfwhole_list_price', 'perfwhole_list_price', $id ? ( Store::list_price( $id ) ?? '' ) : '' );
		}
		echo '</div>';
	}

	/**
	 * Print the one list price field. It is shown once, not per role: it is the suggested retail price.
	 *
	 * @param string $id     Input id.
	 * @param string $name   Input name.
	 * @param string $stored Stored list price, or '' when none.
	 */
	public static function render_list_price( string $id, string $name, string $stored ): void {
		woocommerce_wp_text_input(
			array(
				'id'          => $id,
				'name'        => $name,
				/* translators: %s: currency symbol */
				'label'       => sprintf( __( 'List price (%s)', 'performant-wholesale-prices-for-woocommerce' ), get_woocommerce_currency_symbol() ),
				'value'       => '' === $stored ? '' : wc_format_localized_price( $stored ),
				'description' => __( 'Shown to dealers as the suggested retail price. Leave blank to use the regular price.', 'performant-wholesale-prices-for-woocommerce' ),
				'desc_tip'    => false,
			)
		);
	}

	/**
	 * Print one role's price field and break rows.
	 *
	 * @param string $role     Role slug.
	 * @param string $name     Role display name.
	 * @param string $price    Stored price.
	 * @param array  $rows     Stored break rows.
	 * @phpstan-param list<array{qty: int, price: string}> $rows
	 * @param array  $field    Field ids and names: id, name, breaks, description, placeholder, empty (summary note).
	 * @phpstan-param array<string, string> $field
	 */
	public static function render_role( string $role, string $name, string $price, array $rows, array $field ): void {
		woocommerce_wp_text_input(
			array(
				'id'          => $field['id'],
				'name'        => $field['name'],
				'placeholder' => $field['placeholder'],
				/* translators: 1: role name, 2: currency symbol */
				'label'       => sprintf( __( '%1$s price (%2$s)', 'performant-wholesale-prices-for-woocommerce' ), $name, get_woocommerce_currency_symbol() ),
				'value'       => '' === $price ? '' : wc_format_localized_price( $price ),
				'description' => $field['description'],
				'desc_tip'    => false,
			)
		);
		echo '<div class="form-field"><details><summary>';
		/* translators: %s: role name */
		echo esc_html( sprintf( __( 'Quantity breaks for %s', 'performant-wholesale-prices-for-woocommerce' ), $name ) );
		if ( array() === $rows && '' !== $field['empty'] ) {
			echo ' <em>(' . esc_html( $field['empty'] ) . ')</em>';
		}
		echo '</summary><table><thead><tr><th>' . esc_html__( 'From quantity', 'performant-wholesale-prices-for-woocommerce' ) . '</th><th>' . esc_html__( 'Price', 'performant-wholesale-prices-for-woocommerce' ) . '</th></tr></thead><tbody>';
		for ( $n = 0; $n < Store::MAX_BREAKS; $n++ ) {
			$qty   = isset( $rows[ $n ]['qty'] ) ? (string) $rows[ $n ]['qty'] : '';
			$value = isset( $rows[ $n ]['price'] ) ? (string) $rows[ $n ]['price'] : '';
			$base  = $field['breaks'] . '[' . $n . ']';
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
		if ( isset( $_POST['perfwhole_list_price'] ) && is_scalar( $_POST['perfwhole_list_price'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in may_save().
			self::apply_list_price( $product, sanitize_text_field( wp_unslash( (string) $_POST['perfwhole_list_price'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in may_save().
		}
	}

	/**
	 * Validate and apply the list price; blank deletes it, a rejected value keeps the old one and queues a message.
	 *
	 * The value goes through the product object, as the role prices do, so it is saved with the product.
	 *
	 * @param WC_Product $product Product or variation being saved.
	 * @param string     $raw     Posted value.
	 * @param string     $prefix  Text put before a message.
	 */
	public static function apply_list_price( WC_Product $product, string $raw, string $prefix = '' ): void {
		$clean = Store::parse_amount( $raw );
		if ( is_wp_error( $clean ) ) {
			WC_Admin_Meta_Boxes::add_error( $prefix . FieldMessages::list_price() );
			return;
		}
		if ( '' === $clean ) {
			$product->delete_meta_data( Store::META_LIST_PRICE );
			return;
		}
		$product->update_meta_data( Store::META_LIST_PRICE, $clean );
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
	 * @param string $prefix Text put before a message.
	 */
	public static function apply_price( array &$prices, string $role, string $name, string $raw, string $prefix = '' ): void {
		$clean = Store::parse_amount( $raw );
		if ( is_wp_error( $clean ) ) {
			WC_Admin_Meta_Boxes::add_error( $prefix . FieldMessages::amount( $clean, $name ) );
			return;
		}
		if ( '' === $clean ) {
			unset( $prices[ $role ] );
			return;
		}
		$prices[ $role ] = $clean;
		if ( 0.0 === (float) $clean ) {
			/* translators: %s: role name */
			WC_Admin_Meta_Boxes::add_error( $prefix . sprintf( __( '%1$s price is 0: %1$s customers get this product free.', 'performant-wholesale-prices-for-woocommerce' ), $name ) );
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
	 * @param string $prefix Text put before a message.
	 */
	public static function apply_breaks( array &$breaks, string $role, string $name, array $rows, string $prefix = '' ): void {
		$clean = Store::parse_breaks( $rows );
		if ( is_wp_error( $clean ) ) {
			$row = (int) ( $clean->get_error_data()['row'] ?? 0 );
			/* translators: 1: role name, 2: the reason, which names the row */
			WC_Admin_Meta_Boxes::add_error( $prefix . sprintf( __( 'Quantity breaks for %1$s were not saved: %2$s', 'performant-wholesale-prices-for-woocommerce' ), $name, FieldMessages::reason( $clean, $row, $rows ) ) );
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
	public static function set_meta( WC_Product $product, string $meta_key, array $map ): void {
		if ( array() === $map ) {
			$product->delete_meta_data( $meta_key );
			return;
		}
		$product->update_meta_data( $meta_key, $map );
	}
}
