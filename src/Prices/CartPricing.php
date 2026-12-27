<?php
/**
 * Prices cart lines by their own quantity (SPEC F4, F6, §9 row 5, L4).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Prices;

use Performant\WholesalePrices\Roles\RoleList;
use WC_Product;
use WeakMap;

/**
 * Sets the unit price on each cart line's product object, in memory. Never writes (SPEC §6, §7).
 */
final class CartPricing {

	/**
	 * The store price of each cart product object, taken before we first changed it, so a second
	 * calculation starts from the store price and never from our own.
	 *
	 * @var WeakMap<WC_Product, string>|null
	 */
	private static $originals = null;

	/**
	 * Hook the cart. Safe to call more than once.
	 */
	public static function register(): void {
		add_action( 'woocommerce_before_calculate_totals', array( self::class, 'price_cart' ), 20 );
		add_action( 'woocommerce_before_mini_cart', array( self::class, 'price_mini_cart' ) );
		add_filter( 'woocommerce_cart_hash', array( self::class, 'cart_hash' ) );
	}

	/**
	 * The mini-cart renders from a cart loaded from the session, before any totals run. Price its lines
	 * with the same code as the cart, so each line shows the break for its own quantity (#117).
	 */
	public static function price_mini_cart(): void {
		if ( function_exists( 'WC' ) ) {
			self::price_cart( WC()->cart );
		}
	}

	/**
	 * Price every simple and variation line by its quantity.
	 *
	 * @param mixed $cart The cart.
	 */
	public static function price_cart( $cart ): void {
		if ( ! is_object( $cart ) || ! method_exists( $cart, 'get_cart' ) || ( is_admin() && ! wp_doing_ajax() && ! defined( 'REST_REQUEST' ) ) ) {
			return;
		}
		$roles = RoleList::user_roles();
		if ( 0 === get_current_user_id() || array() === $roles ) {
			// A viewer without a dealer role: put back the store price on lines we priced before (logout).
			$roles = array();
			if ( null === self::$originals || 0 === count( self::$originals ) ) {
				return;
			}
		}
		$lines = (array) $cart->get_cart();
		// One query for every line's meta, instead of one per line when the prices are read.
		update_meta_cache( 'post', array_filter( array_map( array( self::class, 'line_id' ), $lines ) ) );
		foreach ( $lines as $item ) {
			$product = $item['data'] ?? null;
			if ( ! $product instanceof WC_Product || ! $product->is_type( array( 'simple', 'variation' ) ) ) {
				continue;
			}
			self::price_line( $product, $roles, (int) $item['quantity'] );
		}
	}

	/**
	 * The product id of a cart line.
	 *
	 * @param mixed $item Cart line.
	 */
	private static function line_id( $item ): int {
		$product = $item['data'] ?? null;
		return $product instanceof WC_Product ? $product->get_id() : 0;
	}

	/**
	 * Price one line from the store price.
	 *
	 * @param WC_Product $product  The line's product object.
	 * @param string[]   $roles    Dealer roles; empty restores the store price.
	 * @param int        $quantity The line's quantity.
	 */
	private static function price_line( WC_Product $product, array $roles, int $quantity ): void {
		self::$originals ??= new WeakMap();
		if ( ! isset( self::$originals[ $product ] ) ) {
			if ( array() === $roles ) {
				return;
			}
			self::$originals[ $product ] = (string) $product->get_price( 'edit' );
		}
		$store = self::$originals[ $product ];
		$price = $store;
		if ( array() !== $roles ) {
			self::set_unit_price( $product, $store );
			$price = Resolver::resolve( $product, $roles, $quantity )->price;
		}
		self::set_unit_price( $product, '' === $price ? $store : $price );
		Display::skip( $product );
	}

	/**
	 * Set the price on the in-memory product object (never saved).
	 *
	 * @param WC_Product $product Product.
	 * @param string     $price   Price.
	 */
	private static function set_unit_price( WC_Product $product, string $price ): void {
		// @phpstan-ignore-next-line WooCommerce has no stubs here.
		$product->set_price( $price );
	}

	/**
	 * Add the viewer's dealer roles to the cart hash, so cached fragments are refreshed when they change.
	 *
	 * @param mixed $hash The hash.
	 * @return mixed
	 */
	public static function cart_hash( $hash ) {
		$roles = array_unique( RoleList::user_roles() );
		if ( ! is_string( $hash ) || '' === $hash || array() === $roles ) {
			return $hash;
		}
		sort( $roles );
		return $hash . '-' . md5( implode( ',', $roles ) );
	}
}
