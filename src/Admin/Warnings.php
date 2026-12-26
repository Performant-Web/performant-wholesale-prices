<?php
/**
 * Editor warnings for prices that will not do what they look like (SPEC §8 F12, F4, F10; §9 row 16).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Admin;

use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Admin_Meta_Boxes;
use WC_Product;
use WC_Product_Variation;

/**
 * Checks a saved product and its variations and queues a message for each problem. It stores nothing and
 * changes no value: every price stays as typed.
 */
final class Warnings {

	/**
	 * Hook the checks after our fields are saved.
	 */
	public static function register(): void {
		add_action( 'woocommerce_process_product_meta', array( self::class, 'after_product_save' ), 99 );
		add_action( 'woocommerce_save_product_variation', array( self::class, 'after_variation_save' ), 99 );
	}

	/**
	 * Queue the warnings for a product that was just saved.
	 *
	 * @param int $post_id Product ID.
	 */
	public static function after_product_save( $post_id ): void {
		$product = wc_get_product( (int) $post_id );
		if ( $product instanceof WC_Product ) {
			self::queue( self::for_product( $product ) );
		}
	}

	/**
	 * Queue the warnings for a variation that was just saved.
	 *
	 * @param int $variation_id Variation ID.
	 */
	public static function after_variation_save( $variation_id ): void {
		$variation = wc_get_product( (int) $variation_id );
		if ( $variation instanceof WC_Product_Variation ) {
			self::queue( self::for_item( $variation ) );
		}
	}

	/**
	 * The warnings for a simple or variable product and each of its variations.
	 *
	 * @param WC_Product $product Product.
	 * @return array
	 * @phpstan-return list<string>
	 */
	public static function for_product( WC_Product $product ): array {
		if ( ! in_array( $product->get_type(), array( 'simple', 'variable' ), true ) ) {
			return array();
		}
		$warnings = self::for_item( $product );
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child instanceof WC_Product_Variation ) {
					$warnings = array_merge( $warnings, self::for_item( $child ) );
				}
			}
		}
		return $warnings;
	}

	/**
	 * The warnings for one product or variation, for every listed role.
	 *
	 * @param WC_Product $item Product or variation.
	 * @return array
	 * @phpstan-return list<string>
	 */
	public static function for_item( WC_Product $item ): array {
		$roles = RoleList::listed();
		if ( array() === $roles ) {
			return array();
		}
		$ids = array( $item->get_id() );
		if ( $item->get_parent_id() > 0 ) {
			$ids[] = $item->get_parent_id();
		}
		$label    = self::label( $item );
		$regular  = (string) $item->get_regular_price();
		$list     = self::first_list_price( $ids );
		$rules    = function_exists( 'perfqr_get_rules' ) ? perfqr_get_rules( $item ) : null;
		$names    = wp_roles()->get_names();
		$warnings = array();
		foreach ( $roles as $role ) {
			$name  = translate_user_role( $names[ $role ] ?? $role );
			$price = self::first_price( $ids, $role );
			$rows  = self::first_breaks( $ids, $role );
			if ( '' !== $price && '' !== $regular && (float) $price > (float) $regular ) {
				/* translators: 1: role name, 2: product name */
				$warnings[] = sprintf( __( "%1\$s price on %2\$s is above the regular price, so %1\$s customers pay the store's price.", 'performant-wholesale-prices-for-woocommerce' ), $name, $label );
			}
			array_push( $warnings, ...self::break_warnings( $rows, $price, $name, $label, $rules ) );
			if ( '' !== $price && null !== $list && (float) $list <= (float) $price ) {
				/* translators: 1: product name, 2: role name */
				$warnings[] = sprintf( __( 'List price on %1$s is not above the %2$s price, so dealers see no margin.', 'performant-wholesale-prices-for-woocommerce' ), $label, $name );
			}
		}
		return $warnings;
	}

	/**
	 * Warnings for one role's break rows.
	 *
	 * @param array  $rows  Rows, sorted by quantity.
	 * @phpstan-param list<array{qty: int, price: string}> $rows
	 * @param string $price Role price, or ''.
	 * @param string $name  Role display name.
	 * @param string $label Item name.
	 * @param mixed  $rules Quantity Rules result, or null.
	 * @return array
	 * @phpstan-return list<string>
	 */
	private static function break_warnings( array $rows, string $price, string $name, string $label, $rules ): array {
		$warnings = array();
		$before   = '' === $price ? null : (float) $price;
		foreach ( $rows as $row ) {
			$qty = (int) $row['qty'];
			if ( null !== $before && (float) $row['price'] >= $before ) {
				/* translators: 1: role name, 2: quantity, 3: product name */
				$warnings[] = sprintf( __( '%1$s quantity break from %2$d on %3$s is not below the price before it, so it changes nothing.', 'performant-wholesale-prices-for-woocommerce' ), $name, $qty, $label );
			}
			$before = null === $before ? (float) $row['price'] : min( $before, (float) $row['price'] );
			$rule   = self::disallowed_by( $qty, $rules );
			if ( '' !== $rule ) {
				/* translators: 1: role name, 2: quantity, 3: product name, 4: the rule, such as "step 10" */
				$warnings[] = sprintf( __( '%1$s quantity break from %2$d on %3$s cannot be bought: Quantity Rules allows %4$s.', 'performant-wholesale-prices-for-woocommerce' ), $name, $qty, $label, $rule );
			}
		}
		return $warnings;
	}

	/**
	 * The Quantity Rules rule that stops a quantity being bought, or '' when none does.
	 *
	 * @param int   $qty   Break quantity.
	 * @param mixed $rules Result of perfqr_get_rules(), or null.
	 */
	private static function disallowed_by( int $qty, $rules ): string {
		if ( ! is_array( $rules ) ) {
			return '';
		}
		$min  = (int) ( $rules['min'] ?? 0 );
		$max  = (int) ( $rules['max'] ?? 0 );
		$step = (int) ( $rules['step'] ?? 0 );
		if ( $min > 0 && $qty < $min ) {
			/* translators: %d: minimum quantity */
			return sprintf( __( 'a minimum of %d', 'performant-wholesale-prices-for-woocommerce' ), $min );
		}
		if ( $max > 0 && $qty > $max ) {
			/* translators: %d: maximum quantity */
			return sprintf( __( 'a maximum of %d', 'performant-wholesale-prices-for-woocommerce' ), $max );
		}
		if ( $step > 1 && 0 !== $qty % $step ) {
			/* translators: %d: step */
			return sprintf( __( 'multiples of %d', 'performant-wholesale-prices-for-woocommerce' ), $step );
		}
		return '';
	}

	/**
	 * The item's name; a variation adds its attributes.
	 *
	 * @param WC_Product $item Product or variation.
	 */
	private static function label( WC_Product $item ): string {
		if ( $item instanceof WC_Product_Variation ) {
			$parent = wc_get_product( $item->get_parent_id() );
			$name   = $parent instanceof WC_Product ? $parent->get_name() : $item->get_name();
			$attrs  = wc_get_formatted_variation( $item, true );
			return '' === $attrs ? $name : $name . ' (' . $attrs . ')';
		}
		return $item->get_name();
	}

	/**
	 * The role price from the item, else its parent.
	 *
	 * @param array  $ids  Item ID, then parent ID.
	 * @phpstan-param list<int> $ids
	 * @param string $role Role slug.
	 */
	private static function first_price( array $ids, string $role ): string {
		foreach ( $ids as $id ) {
			$price = Store::prices( $id )[ $role ] ?? '';
			if ( '' !== $price ) {
				return (string) $price;
			}
		}
		return '';
	}

	/**
	 * The break rows from the item, else its parent.
	 *
	 * @param array  $ids  Item ID, then parent ID.
	 * @phpstan-param list<int> $ids
	 * @param string $role Role slug.
	 * @return array
	 * @phpstan-return list<array{qty: int, price: string}>
	 */
	private static function first_breaks( array $ids, string $role ): array {
		foreach ( $ids as $id ) {
			$rows = Store::breaks( $id )[ $role ] ?? array();
			if ( array() !== $rows ) {
				return $rows;
			}
		}
		return array();
	}

	/**
	 * The list price from the item, else its parent.
	 *
	 * @param array $ids Item ID, then parent ID.
	 * @phpstan-param list<int> $ids
	 */
	private static function first_list_price( array $ids ): ?string {
		foreach ( $ids as $id ) {
			$list = Store::list_price( $id );
			if ( null !== $list ) {
				return $list;
			}
		}
		return null;
	}

	/**
	 * Show each warning the way the rejection messages are shown.
	 *
	 * @param array $warnings Messages.
	 * @phpstan-param list<string> $warnings
	 */
	private static function queue( array $warnings ): void {
		foreach ( $warnings as $warning ) {
			WC_Admin_Meta_Boxes::add_error( $warning );
		}
	}
}
