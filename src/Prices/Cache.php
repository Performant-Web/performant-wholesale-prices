<?php
/**
 * Price caches that differ by role set, and private dealer pages (SPEC §9 row 6, L1, L12).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Prices;

use Performant\WholesalePrices\Roles\RoleList;
use WC_Product;

/**
 * Makes sure a dealer's price is never served from a cache filled for someone else.
 */
final class Cache {

	private const PREFIX = 'perfwhole_vp_';

	/**
	 * Hook the cache behaviour.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_get_variation_prices_hash', array( self::class, 'prices_hash' ) );
		add_action( 'woocommerce_delete_product_transients', array( self::class, 'delete_for_product' ) );
		add_action( 'update_option_' . RoleList::OPTION, array( self::class, 'bump_version' ) );
		add_action( 'update_option_' . Rules::OPTION_GLOBAL, array( self::class, 'bump_version' ) );
		add_action( 'add_option_' . Rules::OPTION_GLOBAL, array( self::class, 'bump_version' ) );
		add_action( 'added_term_meta', array( self::class, 'term_meta_changed' ), 10, 3 );
		add_action( 'updated_term_meta', array( self::class, 'term_meta_changed' ), 10, 3 );
		add_action( 'deleted_term_meta', array( self::class, 'term_meta_changed' ), 10, 3 );
		add_action( 'template_redirect', array( self::class, 'mark_dealer_page_private' ) );
	}

	/**
	 * Add the viewer's dealer roles to WooCommerce's variation prices hash, so each role set has its own entry.
	 *
	 * @param mixed $hash Hash parts from WooCommerce.
	 * @return mixed
	 */
	public static function prices_hash( $hash ) {
		$roles = self::role_key( RoleList::user_roles() );
		if ( '' === $roles || ! is_array( $hash ) ) {
			return $hash;
		}
		$hash[] = 'perfwhole_roles:' . $roles;
		// WooCommerce 11 no longer drops stored prices when the product transient version changes, so key by it.
		$hash[] = 'perfwhole_version:' . self::version( false );
		return $hash;
	}

	/**
	 * The cached min and max of a variable product's prices for a role set; computed and stored on a miss.
	 *
	 * @param WC_Product $product Product.
	 * @param string[]   $roles   The viewer's dealer roles.
	 * @param callable   $compute Returns the array to store.
	 * @return array<string, mixed>
	 */
	public static function range( WC_Product $product, array $roles, callable $compute ): array {
		$name   = self::PREFIX . $product->get_id();
		$key    = md5( self::role_key( $roles ) . '|' . self::version( false ) );
		$stored = get_transient( $name );
		$stored = is_array( $stored ) ? $stored : array();
		if ( isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ) {
			return $stored[ $key ];
		}
		$value          = (array) $compute();
		$stored[ $key ] = $value;
		set_transient( $name, $stored, DAY_IN_SECONDS );
		return $value;
	}

	/**
	 * Drop a product's stored ranges; for a variation, its parent's too.
	 *
	 * @param int $product_id Product or variation id.
	 */
	public static function delete_for_product( $product_id ): void {
		$product_id = (int) $product_id;
		delete_transient( self::PREFIX . $product_id );
		$parent = wp_get_post_parent_id( $product_id );
		if ( $parent ) {
			delete_transient( self::PREFIX . $parent );
		}
	}

	/**
	 * Make every stored role-set key stale (the dealer roles changed).
	 */
	public static function bump_version(): void {
		self::version( true );
	}

	/**
	 * A category percent changed: make every stored range stale.
	 *
	 * @param mixed $meta_id  Meta id (or ids).
	 * @param mixed $term_id  Term id.
	 * @param mixed $meta_key Meta key.
	 */
	public static function term_meta_changed( $meta_id, $term_id = 0, $meta_key = '' ): void {
		unset( $meta_id, $term_id );
		if ( Rules::META_CATEGORY === $meta_key ) {
			self::bump_version();
		}
	}

	/**
	 * WooCommerce's product transient version, optionally bumped.
	 *
	 * @param bool $refresh Bump it.
	 */
	private static function version( bool $refresh ): string {
		// @phpstan-ignore-next-line WooCommerce has no stubs here.
		return (string) \WC_Cache_Helper::get_transient_version( 'product', $refresh );
	}

	/**
	 * Send a dealer's front-end page as private and tell page caches to skip it (L1).
	 */
	public static function mark_dealer_page_private(): void {
		if ( is_admin() || array() === RoleList::user_roles() ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- the constant page caches look for.
		}
		add_filter( 'wp_headers', array( self::class, 'private_headers' ) );
	}

	/**
	 * The Cache-Control header for a dealer page.
	 *
	 * @param array<string, string> $headers Headers WordPress will send.
	 * @return array<string, string>
	 */
	public static function private_headers( $headers ) {
		$headers                  = (array) $headers;
		$headers['Cache-Control'] = 'private, no-store, max-age=0';
		return $headers;
	}

	/**
	 * A stable string for a role set, whatever the order.
	 *
	 * @param string[] $roles Roles.
	 */
	private static function role_key( array $roles ): string {
		$roles = array_unique( array_map( 'strval', $roles ) );
		sort( $roles );
		return implode( ',', $roles );
	}
}
