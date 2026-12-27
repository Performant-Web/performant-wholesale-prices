<?php
/**
 * Shows a dealer their price in the shop and on the product page (SPEC F5, F14).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Prices;

use Performant\WholesalePrices\Roles\RoleList;
use SplObjectStorage;
use WC_Product;

/**
 * Filters WooCommerce's price getters, so WooCommerce builds the price HTML itself, with its own tax display.
 * View context only; it never writes anything (SPEC §6, §7).
 */
final class Display {

	/**
	 * WooCommerce admin AJAX actions that build or price order lines (checked against WooCommerce 11.4.1).
	 */
	private const ORDER_ACTIONS = array( 'woocommerce_add_order_item', 'woocommerce_calc_line_taxes', 'woocommerce_save_order_items' );

	/**
	 * Products the cart pricing has priced; these filters leave them alone.
	 *
	 * @var SplObjectStorage<WC_Product, null>|null
	 */
	private static $skipped = null;

	/**
	 * Whether the dealer prices are switched off for now, so WooCommerce reads the store's own prices.
	 *
	 * @var bool
	 */
	private static bool $suspended = false;

	/**
	 * Run a callback with the dealer prices switched off, as a visitor sees them (structured data, L7).
	 *
	 * @param callable $callback What to run.
	 * @return mixed What the callback returns.
	 */
	public static function without_dealer_prices( callable $callback ) {
		$was             = self::$suspended;
		self::$suspended = true;
		try {
			return $callback();
		} finally {
			self::$suspended = $was;
		}
	}

	/**
	 * Hook the getters. Safe to call more than once.
	 */
	public static function register(): void {
		foreach ( array( 'woocommerce_product_get_price', 'woocommerce_product_variation_get_price', 'woocommerce_product_get_sale_price', 'woocommerce_product_variation_get_sale_price' ) as $hook ) {
			add_filter( $hook, array( self::class, 'filter_price' ), 10, 2 );
		}
		add_filter( 'woocommerce_product_get_regular_price', array( self::class, 'filter_regular_price' ), 10, 2 );
		add_filter( 'woocommerce_product_variation_get_regular_price', array( self::class, 'filter_regular_price' ), 10, 2 );
		add_filter( 'woocommerce_product_is_on_sale', array( self::class, 'filter_on_sale' ), 10, 2 );
		foreach ( array( 'price', 'sale_price' ) as $field ) {
			add_filter( 'woocommerce_variation_prices_' . $field, array( self::class, 'filter_variation_price' ), 10, 2 );
		}
		add_filter( 'woocommerce_variation_prices_regular_price', array( self::class, 'filter_variation_regular_price' ), 10, 2 );
		add_filter( 'woocommerce_get_variation_prices_hash', array( self::class, 'filter_prices_hash' ) );
	}

	/**
	 * Inside WooCommerce's variation-prices cache: the dealer's price, as price, sale and regular alike (no sale range).
	 *
	 * @param mixed $value     The store's value.
	 * @param mixed $variation Variation.
	 * @return mixed
	 */
	public static function filter_variation_price( $value, $variation ) {
		$result = self::winner( $variation );
		return null === $result ? $value : $result->price;
	}

	/**
	 * Inside WooCommerce's variation-prices cache: the regular price is what the dealer pays, never a list price to strike.
	 *
	 * @param mixed $value     The store's value.
	 * @param mixed $variation Variation.
	 * @return mixed
	 */
	public static function filter_variation_regular_price( $value, $variation ) {
		return self::filter_regular_price( $value, $variation );
	}

	/**
	 * Key WooCommerce's variation-prices cache by role set, so a visitor never reuses a dealer's range (L12).
	 *
	 * @param mixed $hash Hash parts.
	 * @return mixed
	 */
	public static function filter_prices_hash( $hash ) {
		$roles = self::viewer_roles();
		if ( array() === $roles || ! is_array( $hash ) ) {
			return $hash;
		}
		sort( $roles );
		$hash['perfwhole_roles'] = $roles;
		return $hash;
	}

	/**
	 * Leave this product object to the cart pricing.
	 *
	 * @param WC_Product $product Product.
	 */
	public static function skip( WC_Product $product ): void {
		if ( null === self::$skipped ) {
			self::$skipped = new SplObjectStorage();
		}
		self::$skipped->attach( $product );
	}

	/**
	 * Price and sale price getters: the dealer's price when a role or break price won.
	 *
	 * @param mixed $value   The store's value.
	 * @param mixed $product Product.
	 * @return mixed
	 */
	public static function filter_price( $value, $product ) {
		$result = self::winner( $product );
		return null === $result ? $value : $result->price;
	}

	/**
	 * The regular price a dealer sees is their own price, so WooCommerce never strikes through a list price (SPEC §7).
	 * View context only: the stored _regular_price is never changed.
	 *
	 * @param mixed $value   The store's value.
	 * @param mixed $product Product.
	 * @return mixed
	 */
	public static function filter_regular_price( $value, $product ) {
		$result = self::dealer_result( $product );
		return null === $result ? $value : $result->price;
	}

	/**
	 * A dealer's price is not a sale, so no strike-through regular price.
	 *
	 * @param mixed $on_sale Whether on sale.
	 * @param mixed $product Product.
	 * @return mixed
	 */
	public static function filter_on_sale( $on_sale, $product ) {
		return null === self::dealer_result( $product ) ? $on_sale : false;
	}

	/**
	 * The result when a role or break price applies to this viewer and product; otherwise null.
	 *
	 * @param mixed $product Product.
	 */
	private static function winner( $product ): ?Result {
		$result = self::dealer_result( $product );
		return null === $result || 'store' === $result->source ? null : $result;
	}

	/**
	 * What a dealer pays for this simple product or variation, whoever sets it (role, break, the store's sale or the cap);
	 * null for a visitor, a customer of no dealer role, excluded requests, cart-priced and other product types.
	 *
	 * @param mixed $product Product.
	 */
	private static function dealer_result( $product ): ?Result {
		if ( ! $product instanceof WC_Product || self::excluded() || ! $product->is_type( array( 'simple', 'variation' ) ) ) {
			return null;
		}
		if ( null !== self::$skipped && self::$skipped->contains( $product ) ) {
			return null;
		}
		$roles = self::viewer_roles();
		return array() === $roles ? null : Resolver::resolve( $product, $roles, 1 );
	}

	/**
	 * The dealer roles of the viewer; empty for a visitor and on requests where an owner prices orders.
	 *
	 * @return string[]
	 */
	private static function viewer_roles(): array {
		if ( self::$suspended || 0 === get_current_user_id() || self::excluded() ) {
			return array();
		}
		return RoleList::user_roles();
	}

	/**
	 * Requests where an owner prices orders: the admin, the order AJAX actions and the orders REST routes (F14).
	 */
	private static function excluded(): bool {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return true;
		}
		if ( wp_doing_ajax() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- Only compares the action name.
			$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
			if ( in_array( $action, self::ORDER_ACTIONS, true ) ) {
				return true;
			}
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$route = isset( $_GET['rest_route'] ) ? sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ) : '';
			return str_contains( $uri, '/wc/v3/orders' ) || str_contains( $route, '/wc/v3/orders' );
		}
		return false;
	}
}
