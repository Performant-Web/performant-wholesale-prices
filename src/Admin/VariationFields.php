<?php
/**
 * Role price and quantity-break fields on each variation (SPEC §8 F3, F4; §9 row 13).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Admin;

use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Product;
use WP_Post;

/**
 * Shows the fields inside a variation and saves them with it; rendering and validation are ProductFields'.
 * It never touches _price or _regular_price.
 */
final class VariationFields {

	/**
	 * Hook the fields and the save.
	 */
	public static function register(): void {
		add_action( 'woocommerce_product_after_variable_attributes', array( self::class, 'render_variation' ), 10, 3 );
		add_action( 'woocommerce_admin_process_variation_object', array( self::class, 'save_variation' ), 10, 2 );
	}

	/**
	 * Print the role fields inside one variation.
	 *
	 * @param int     $loop           Index of the variation on the screen.
	 * @param array   $variation_data Variation data.
	 * @phpstan-param array<string, mixed> $variation_data
	 * @param WP_Post $variation      Variation post.
	 */
	public static function render_variation( $loop, $variation_data, $variation ): void {
		unset( $variation_data );
		$roles = RoleList::listed();
		if ( array() === $roles ) {
			return;
		}
		$parent_id = (int) $variation->post_parent;
		$parent    = Store::prices( $parent_id );
		$prices    = Store::prices( $variation->ID );
		$breaks    = Store::breaks( $variation->ID );
		$names     = wp_roles()->get_names();
		echo '<div class="perfwhole-variation-fields">';
		foreach ( $roles as $role ) {
			$loop_role = (int) $loop . '_' . $role;
			ProductFields::render_role(
				$role,
				translate_user_role( $names[ $role ] ?? $role ),
				$prices[ $role ] ?? '',
				$breaks[ $role ] ?? array(),
				array(
					'id'          => 'perfwhole_variation_price_' . $loop_role,
					'name'        => 'perfwhole_variation_price[' . (int) $loop . '][' . $role . ']',
					'breaks'      => 'perfwhole_variation_breaks[' . (int) $loop . '][' . $role . ']',
					'description' => '',
					/* translators: %s: the product's price for the role */
					'placeholder' => isset( $parent[ $role ] ) ? sprintf( __( 'Product price: %s', 'performant-wholesale-prices-for-woocommerce' ), wc_format_localized_price( $parent[ $role ] ) ) : __( 'Store price', 'performant-wholesale-prices-for-woocommerce' ),
					'empty'       => __( "Uses the product's quantity breaks", 'performant-wholesale-prices-for-woocommerce' ),
				)
			);
		}
		ProductFields::render_list_price(
			'perfwhole_variation_list_price_' . (int) $loop,
			'perfwhole_variation_list_price[' . (int) $loop . ']',
			Store::list_price( $variation->ID ) ?? ''
		);
		echo '</div>';
	}

	/**
	 * Save the posted fields onto the variation object WooCommerce is about to save.
	 *
	 * @param WC_Product $variation Variation being saved.
	 * @param int        $loop      Index of the variation on the screen.
	 */
	public static function save_variation( WC_Product $variation, $loop ): void {
		$roles = RoleList::listed();
		if ( array() === $roles || ! self::may_save_variation( $variation ) ) {
			return;
		}
		$loop = (int) $loop;
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in may_save_variation().
		$posted_prices = isset( $_POST['perfwhole_variation_price'][ $loop ] ) && is_array( $_POST['perfwhole_variation_price'][ $loop ] ) ? map_deep( wp_unslash( $_POST['perfwhole_variation_price'][ $loop ] ), 'sanitize_text_field' ) : array();
		$posted_breaks = isset( $_POST['perfwhole_variation_breaks'][ $loop ] ) && is_array( $_POST['perfwhole_variation_breaks'][ $loop ] ) ? map_deep( wp_unslash( $_POST['perfwhole_variation_breaks'][ $loop ] ), 'sanitize_text_field' ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$id     = $variation->get_id();
		$prices = $id ? Store::prices( $id ) : array();
		$breaks = $id ? Store::breaks( $id ) : array();
		$names  = wp_roles()->get_names();
		/* translators: %d: variation ID */
		$prefix = sprintf( __( 'Variation #%d: ', 'performant-wholesale-prices-for-woocommerce' ), $id );
		foreach ( $roles as $role ) {
			$name = translate_user_role( $names[ $role ] ?? $role );
			if ( isset( $posted_prices[ $role ] ) && is_scalar( $posted_prices[ $role ] ) ) {
				ProductFields::apply_price( $prices, $role, $name, (string) $posted_prices[ $role ], $prefix );
			}
			if ( isset( $posted_breaks[ $role ] ) && is_array( $posted_breaks[ $role ] ) ) {
				ProductFields::apply_breaks( $breaks, $role, $name, array_values( $posted_breaks[ $role ] ), $prefix );
			}
		}
		ProductFields::set_meta( $variation, Store::META_PRICES, $prices );
		ProductFields::set_meta( $variation, Store::META_BREAKS, $breaks );
		if ( isset( $_POST['perfwhole_variation_list_price'][ $loop ] ) && is_scalar( $_POST['perfwhole_variation_list_price'][ $loop ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in may_save_variation().
			ProductFields::apply_list_price( $variation, sanitize_text_field( wp_unslash( (string) $_POST['perfwhole_variation_list_price'][ $loop ] ) ), $prefix ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in may_save_variation().
		}
	}

	/**
	 * Whether this request may save variation fields: WooCommerce's save-variations nonce and edit rights on the parent.
	 *
	 * @param WC_Product $variation Variation being saved.
	 */
	private static function may_save_variation( WC_Product $variation ): bool {
		$nonce = isset( $_POST['security'] ) ? sanitize_text_field( wp_unslash( $_POST['security'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'save-variations' ) ) {
			return false;
		}
		$parent = (int) wp_get_post_parent_id( $variation->get_id() );
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers these for the product post type.
		return $parent ? current_user_can( 'edit_product', $parent ) : current_user_can( 'edit_products' );
	}
}
