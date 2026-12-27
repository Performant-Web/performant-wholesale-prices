<?php
/**
 * Prices out of the Store API and the REST product responses (SPEC §8 F9; §9 row 9; L5, L6).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Visibility;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;

/**
 * Hides prices from a viewer the Gate refuses and refuses their Store API adds. The hiding callbacks are
 * registered only when the mode is not "everyone"; the meta check is always on.
 */
final class Api {

	private const META_PREFIX = '_perfwhole_';

	/**
	 * Hook the callbacks.
	 */
	public static function register(): void {
		// Our role prices are never part of a REST response for someone who cannot manage the store.
		add_filter( 'woocommerce_rest_prepare_product_object', array( self::class, 'rest_product' ), 9999 );
		add_filter( 'woocommerce_rest_prepare_product_variation_object', array( self::class, 'rest_product' ), 9999 );

		$all = wp_load_alloptions();
		if ( ! isset( $all[ Gate::MODE_OPTION ] ) || 'everyone' === Gate::mode() ) {
			return;
		}
		// After the route's callback, so it also holds for internal dispatches, not only served requests.
		add_filter( 'rest_request_after_callbacks', array( self::class, 'store_api_response' ), 9999, 3 );
		add_action( 'woocommerce_store_api_validate_add_to_cart', array( self::class, 'validate_add' ), 1 );
		// Before the checkout route runs, so a cart filled before the setting changed is never ordered.
		add_filter( 'rest_request_before_callbacks', array( self::class, 'drop_hidden_checkout_items' ), 9999, 3 );
	}

	/**
	 * Remove the hidden products from the cart of a visitor who may not see prices, before a Store API checkout.
	 *
	 * @param mixed $response Response, or null before the route runs.
	 * @param mixed $handler  Route handler (unused).
	 * @param mixed $request  Request.
	 * @return mixed
	 */
	public static function drop_hidden_checkout_items( $response, $handler = null, $request = null ) {
		unset( $handler );
		if ( ! $request instanceof \WP_REST_Request || 'POST' !== $request->get_method() || Gate::can_see_prices() ) {
			return $response;
		}
		if ( 1 !== preg_match( '#^/wc/store(/v\d+)?/checkout$#', untrailingslashit( $request->get_route() ) ) ) {
			return $response;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return $response;
		}
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			$product = $item['data'] ?? null;
			if ( $product instanceof \WC_Product && false === Storefront::purchasable( true, $product ) ) {
				WC()->cart->remove_cart_item( $key );
			}
		}
		return $response;
	}

	/**
	 * Blank the prices of a Store API product read.
	 *
	 * @param mixed $response Response.
	 * @param mixed $handler  Route handler.
	 * @param mixed $request  Request.
	 * @return mixed
	 */
	public static function store_api_response( $response, $handler = null, $request = null ) {
		unset( $handler );
		if ( ! $response instanceof \WP_REST_Response || ! $request instanceof \WP_REST_Request || Gate::can_see_prices() ) {
			return $response;
		}
		// Any product route of the Store API, versioned or not, by shape rather than a list of routes.
		$route = untrailingslashit( $request->get_route() );
		if ( 'GET' !== $request->get_method() || 1 !== preg_match( '#^/wc/store(/v\d+)?/products(/|$)#', $route ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( ! is_array( $data ) ) {
			return $response;
		}
		if ( 1 === preg_match( '#/products/collection-data$#', $route ) ) {
			$data['price_range'] = null;
		} elseif ( isset( $data['prices'] ) ) {
			$data = self::hide_store_product( $data );
		} else {
			$data = array_map( array( self::class, 'hide_store_product' ), $data );
		}
		$response->set_data( $data );
		return $response;
	}

	/**
	 * One Store API product without its prices.
	 *
	 * @param mixed $product Product data.
	 * @return mixed
	 */
	private static function hide_store_product( $product ) {
		if ( ! is_array( $product ) || ! isset( $product['prices'] ) ) {
			return $product;
		}
		// The Store API hands the prices over as an object; keep its type.
		$prices = (array) $product['prices'];
		foreach ( array( 'price', 'regular_price', 'sale_price' ) as $key ) {
			if ( isset( $prices[ $key ] ) ) {
				$prices[ $key ] = '';
			}
		}
		$prices['price_range'] = null;
		$product['prices']     = is_object( $product['prices'] ) ? (object) $prices : $prices;
		$product['price_html'] = esc_html( Gate::message() );
		return $product;
	}

	/**
	 * Refuse a Store API add, with our message.
	 *
	 * @throws RouteException Always, for a viewer the Gate refuses.
	 */
	public static function validate_add(): void {
		if ( Gate::can_see_prices() ) {
			return;
		}
		$message = get_current_user_id() > 0
			? Gate::message()
			: __( 'Log in to buy', 'performant-wholesale-prices-for-woocommerce' );
		throw new RouteException( 'perfwhole_log_in_to_buy', esc_html( $message ), 403 );
	}

	/**
	 * Blank the prices for a viewer the Gate refuses; drop our meta for anyone who cannot manage the store.
	 *
	 * @param mixed $response REST response.
	 * @return mixed
	 */
	public static function rest_product( $response ) {
		if ( ! $response instanceof \WP_REST_Response ) {
			return $response;
		}
		$data = $response->get_data();
		if ( ! is_array( $data ) ) {
			return $response;
		}
		if ( ! Gate::can_see_prices() ) {
			foreach ( array( 'price', 'regular_price', 'sale_price', 'price_html' ) as $key ) {
				if ( array_key_exists( $key, $data ) ) {
					$data[ $key ] = '';
				}
			}
		}
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
		if ( isset( $data['meta_data'] ) && is_array( $data['meta_data'] ) && ! current_user_can( 'manage_woocommerce' ) ) {
			$data['meta_data'] = array_values( array_filter( $data['meta_data'], array( self::class, 'is_public_meta' ) ) );
		}
		$response->set_data( $data );
		return $response;
	}

	/**
	 * Whether a REST meta entry is not ours.
	 *
	 * @param mixed $entry A meta_data entry (object or array).
	 */
	private static function is_public_meta( $entry ): bool {
		$key = is_object( $entry ) ? ( $entry->key ?? '' ) : ( is_array( $entry ) ? ( $entry['key'] ?? '' ) : '' );
		return ! ( is_string( $key ) && 0 === strpos( $key, self::META_PREFIX ) );
	}
}
