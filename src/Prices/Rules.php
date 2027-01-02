<?php
/**
 * Category and global percent prices per role (SPEC §7, F5).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Prices;

use WC_Product;
use WP_Error;

/**
 * Reads, validates and writes the two percent rules, and works out the percent price for a product and role.
 * It never writes the prices WooCommerce charges (SPEC §7).
 */
final class Rules {

	public const OPTION_GLOBAL = 'perfwhole_global_percent';
	public const META_CATEGORY = '_perfwhole_cat_percent';

	/**
	 * Autoloaded list of the category ids that hold a percent, so a store with none reads no categories.
	 */
	public const OPTION_CATEGORIES = 'perfwhole_cat_percent_terms';

	/**
	 * The global percent per role: role slug => percent string.
	 *
	 * @return array<string, string>
	 */
	public static function global_percents(): array {
		return self::clean_map( self::autoloaded( self::OPTION_GLOBAL ) );
	}

	/**
	 * The ids of the categories that hold a percent for some role.
	 *
	 * @return int[]
	 */
	public static function category_ids(): array {
		$ids = self::autoloaded( self::OPTION_CATEGORIES );
		return is_array( $ids ) ? array_values( array_filter( array_map( 'intval', $ids ) ) ) : array();
	}

	/**
	 * A product category's percent per role.
	 *
	 * @param int $term_id A product_cat term id.
	 * @return array<string, string>
	 */
	public static function category_percents( int $term_id ): array {
		return self::clean_map( get_term_meta( $term_id, self::META_CATEGORY, true ) );
	}

	/**
	 * Replace the given roles' global percents; a blank value removes that role. Other roles are kept.
	 *
	 * @param array<string, string> $by_role Role slug => clean percent (see parse_percent()).
	 */
	public static function save_global( array $by_role ): void {
		$map = self::merged( self::global_percents(), $by_role );
		if ( array() === $map ) {
			delete_option( self::OPTION_GLOBAL );
			return;
		}
		update_option( self::OPTION_GLOBAL, $map, true );
	}

	/**
	 * Replace the given roles' percents on a category; a blank value removes that role.
	 *
	 * @param int                   $term_id A product_cat term id.
	 * @param array<string, string> $by_role Role slug => clean percent.
	 * @phpstan-param positive-int $term_id
	 */
	public static function save_category( int $term_id, array $by_role ): void {
		$map = self::merged( self::category_percents( $term_id ), $by_role );
		$ids = array_diff( self::category_ids(), array( $term_id ) );
		if ( array() === $map ) {
			delete_term_meta( $term_id, self::META_CATEGORY );
		} else {
			update_term_meta( $term_id, self::META_CATEGORY, $map );
			$ids[] = $term_id;
		}
		if ( array() === $ids ) {
			delete_option( self::OPTION_CATEGORIES );
			return;
		}
		update_option( self::OPTION_CATEGORIES, array_values( $ids ), true );
	}

	/**
	 * Validate one percent typed by a merchant: above 0, below 100, at most 2 decimals.
	 *
	 * @param string $raw What was typed.
	 * @return string|WP_Error '' when blank, the percent with a dot decimal, or perfwhole_percent_invalid.
	 */
	public static function parse_percent( string $raw ) {
		$value = trim( $raw );
		if ( '' === $value ) {
			return '';
		}
		$value = str_replace( wc_get_price_decimal_separator(), '.', $value );
		if ( 1 !== preg_match( '/^[0-9]+(\.[0-9]{1,2})?$/', $value ) || (float) $value <= 0 || (float) $value >= 100 ) {
			return new WP_Error( 'perfwhole_percent_invalid' );
		}
		return $value;
	}

	/**
	 * The lowest category percent price for a role, with the category that gives it; null when none applies.
	 * A variation uses its parent's categories; ancestor categories count (wc_get_product_cat_ids()).
	 *
	 * @param WC_Product $product Simple product or variation.
	 * @param string     $role    Role slug.
	 * @param string     $base    The store's current price.
	 * @return array{0: string, 1: int}|null
	 */
	public static function category_price( WC_Product $product, string $role, string $base ): ?array {
		$with = self::category_ids();
		if ( array() === $with ) {
			return null;
		}
		$id   = $product->get_parent_id() > 0 ? $product->get_parent_id() : $product->get_id();
		$best = null;
		foreach ( array_intersect( wc_get_product_cat_ids( $id ), $with ) as $term_id ) {
			$percent = self::category_percents( (int) $term_id )[ $role ] ?? '';
			if ( '' === $percent ) {
				continue;
			}
			$price = self::percent_price( $base, $percent, $product, $role );
			if ( null === $best || (float) $price < (float) $best[0] ) {
				$best = array( $price, (int) $term_id );
			}
		}
		return $best;
	}

	/**
	 * The global percent price for a role; null when the role has none.
	 *
	 * @param WC_Product $product Simple product or variation.
	 * @param string     $role    Role slug.
	 * @param string     $base    The store's current price.
	 */
	public static function global_price( WC_Product $product, string $role, string $base ): ?string {
		$percent = self::global_percents()[ $role ] ?? '';
		return '' === $percent ? null : self::percent_price( $base, $percent, $product, $role );
	}

	/**
	 * Base less the percent, rounded half up to the store's price decimals, as WooCommerce rounds.
	 *
	 * @param string     $base    The store's current price.
	 * @param string     $percent Percent off.
	 * @param WC_Product $product Product, for the filter.
	 * @param string     $role    Role, for the filter.
	 */
	private static function percent_price( string $base, string $percent, WC_Product $product, string $role ): string {
		$raw     = (float) $base * ( 100 - (float) $percent ) / 100;
		$rounded = (string) wc_format_decimal( $raw, wc_get_price_decimals() );
		/**
		 * The percent price after rounding. The resolver still caps it at the store price.
		 *
		 * @param string     $rounded The rounded price.
		 * @param float      $raw     The unrounded price.
		 * @param string     $percent The percent off.
		 * @param WC_Product $product The product or variation.
		 * @param string     $role    The role.
		 */
		return (string) apply_filters( 'perfwhole_percent_price_rounded', $rounded, $raw, $percent, $product, $role );
	}

	/**
	 * An option we always save autoloaded, read from the autoloaded set so a missing one costs no query.
	 *
	 * @param string $name Option name.
	 * @return mixed The value, or null when not set.
	 */
	private static function autoloaded( string $name ) {
		$all = wp_load_alloptions();
		return isset( $all[ $name ] ) ? maybe_unserialize( $all[ $name ] ) : null;
	}

	/**
	 * Keep only string role slugs with valid percents as stored.
	 *
	 * @param mixed $map Stored value.
	 * @return array<string, string>
	 */
	private static function clean_map( $map ): array {
		$out = array();
		if ( ! is_array( $map ) ) {
			return $out;
		}
		foreach ( $map as $role => $percent ) {
			if ( is_string( $role ) && is_scalar( $percent ) && is_numeric( $percent ) && (float) $percent > 0 && (float) $percent < 100 ) {
				$out[ $role ] = (string) $percent;
			}
		}
		return $out;
	}

	/**
	 * Apply new values to a map; blank removes a role.
	 *
	 * @param array<string, string> $map     Stored map.
	 * @param array<string, string> $by_role New values.
	 * @return array<string, string>
	 */
	private static function merged( array $map, array $by_role ): array {
		foreach ( $by_role as $role => $percent ) {
			if ( '' === $percent ) {
				unset( $map[ $role ] );
			} else {
				$map[ $role ] = $percent;
			}
		}
		return $map;
	}
}
