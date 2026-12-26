<?php
/**
 * The storefront when prices are hidden (SPEC §8 F8, F9; §9 row 8; L2, L4, L9, L11).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Visibility;

use Performant\WholesalePrices\Prices\Resolver;
use WC_Product;

/**
 * Prints the line instead of the price, offers no add to cart and refuses adds. Registered only when
 * the mode is not "everyone"; every callback asks the Gate and returns its input when the viewer may see prices.
 */
final class Storefront {

	/**
	 * Hook the storefront. Nothing is hooked when prices are shown to everyone.
	 */
	public static function register(): void {
		if ( ! self::is_hiding() ) {
			return;
		}
		// Late, so the line wins over any other price HTML.
		add_filter( 'woocommerce_get_price_html', array( self::class, 'price_html' ), 9999, 2 );
		add_filter( 'woocommerce_is_purchasable', array( self::class, 'purchasable' ), 9999, 2 );
		add_filter( 'woocommerce_variation_is_purchasable', array( self::class, 'purchasable' ), 9999, 2 );
		add_filter( 'woocommerce_loop_add_to_cart_link', array( self::class, 'loop_link' ), 9999, 2 );
		add_filter( 'woocommerce_add_to_cart_validation', array( self::class, 'validate_add' ), 9999, 4 );
		add_filter( 'woocommerce_available_variation', array( self::class, 'variation_data' ), 9999, 3 );
		add_filter( 'perfwhole_break_table_roles', array( self::class, 'break_table_roles' ) );
		add_action( 'woocommerce_login_form_end', array( self::class, 'login_redirect_field' ) );
	}

	/**
	 * Whether the setting hides prices from anyone. Reads the autoloaded options, so a store that never saved
	 * the setting costs no query (SPEC §10); the settings screen saves the option autoloaded.
	 */
	private static function is_hiding(): bool {
		$all = wp_load_alloptions();
		return isset( $all[ Gate::MODE_OPTION ] ) && 'everyone' !== Gate::mode();
	}

	/**
	 * The line instead of the price: a link to My Account for a visitor, plain text for a logged-in viewer.
	 *
	 * @param mixed $html    Price HTML.
	 * @param mixed $product The product, when WooCommerce passes it.
	 * @return mixed
	 */
	public static function price_html( $html, $product = null ) {
		if ( Gate::can_see_prices() || self::quote_only( $product ) ) {
			return $html;
		}
		$text = Gate::message();
		if ( get_current_user_id() > 0 ) {
			return '<span class="perfwhole-price-line">' . esc_html( $text ) . '</span>';
		}
		$url = add_query_arg( 'redirect_to', rawurlencode( self::current_url() ), wc_get_page_permalink( 'myaccount' ) );
		return '<span class="perfwhole-price-line"><a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a></span>';
	}

	/**
	 * Nothing can be bought by a viewer who may not see prices.
	 *
	 * @param mixed $purchasable Whether the product can be bought.
	 * @param mixed $product     The product, when WooCommerce passes it.
	 * @return mixed
	 */
	public static function purchasable( $purchasable, $product = null ) {
		return Gate::can_see_prices() || self::quote_only( $product ) ? $purchasable : false;
	}

	/**
	 * No add to cart link in a product loop.
	 *
	 * @param mixed $link    Link HTML.
	 * @param mixed $product The product, when WooCommerce passes it.
	 * @return mixed
	 */
	public static function loop_link( $link, $product = null ) {
		return Gate::can_see_prices() || self::quote_only( $product ) ? $link : '';
	}

	/**
	 * Refuse an add by URL or form, with a notice.
	 *
	 * @param mixed $passed       Whether the add passed validation.
	 * @param mixed $product_id   Product id, when WooCommerce passes it.
	 * @param mixed $quantity     Quantity (unused).
	 * @param mixed $variation_id Variation id, when there is one.
	 * @return mixed
	 */
	public static function validate_add( $passed, $product_id = 0, $quantity = 1, $variation_id = 0 ) {
		if ( Gate::can_see_prices() ) {
			return $passed;
		}
		$id = (int) $variation_id > 0 ? (int) $variation_id : (int) $product_id;
		if ( $id > 0 && self::quote_only( wc_get_product( $id ) ) ) {
			return $passed;
		}
		if ( get_current_user_id() > 0 ) {
			wc_add_notice( Gate::message(), 'error' );
		} else {
			wc_add_notice( __( 'Log in to buy', 'performant-wholesale-prices-for-woocommerce' ), 'error' );
		}
		return false;
	}

	/**
	 * No price in the variation data WooCommerce prints into data-product_variations.
	 *
	 * @param mixed $data      Variation data.
	 * @param mixed $product   Variable product (unused).
	 * @param mixed $variation The variation, when WooCommerce passes it.
	 * @return mixed
	 */
	public static function variation_data( $data, $product = null, $variation = null ) {
		if ( Gate::can_see_prices() || ! is_array( $data ) || self::quote_only( $variation ) ) {
			return $data;
		}
		$data['display_price']         = '';
		$data['display_regular_price'] = '';
		$data['price_html']            = self::price_html( '' );
		$data['is_purchasable']        = false;
		return $data;
	}

	/**
	 * The break table is for viewers who may see prices only.
	 *
	 * @param mixed $roles The viewer's dealer roles.
	 * @return mixed
	 */
	public static function break_table_roles( $roles ) {
		return Gate::can_see_prices() ? $roles : array();
	}

	/**
	 * Carry the page the visitor came from through WooCommerce's login, which honours a posted redirect.
	 */
	public static function login_redirect_field(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only, validated below.
		$target = isset( $_GET['redirect_to'] ) ? esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ) : '';
		if ( '' === $target || wp_validate_redirect( $target, '' ) !== $target ) {
			return;
		}
		echo '<input type="hidden" name="redirect" value="' . esc_url( $target ) . '" />';
	}

	/**
	 * Whether the argument is a product Request a Quote marks quote-only; this plugin adds nothing to it.
	 *
	 * @param mixed $product Product, or anything else.
	 */
	private static function quote_only( $product ): bool {
		return $product instanceof WC_Product && Resolver::is_quote_only( $product );
	}

	/**
	 * The URL of the page being viewed.
	 */
	private static function current_url(): string {
		if ( is_singular( 'product' ) ) {
			return (string) get_permalink();
		}
		return (string) wc_get_page_permalink( 'shop' );
	}
}
