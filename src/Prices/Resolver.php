<?php
/**
 * Works out the unit price of a product for a set of dealer roles and a quantity (SPEC F5).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Prices;

use WC_Product;

/**
 * Reads only: it never writes meta, options or transients, and never returns more than the store price (SPEC §6, §7).
 */
final class Resolver {

	/**
	 * Resolve the unit price.
	 *
	 * @param WC_Product $product  A simple product or a variation; other types get the store price.
	 * @param string[]   $roles    The viewer's dealer roles.
	 * @param int        $quantity Quantity; below 1 counts as 1.
	 */
	public static function resolve( WC_Product $product, array $roles, int $quantity = 1 ): Result {
		$quantity = max( 1, $quantity );
		$store    = (string) $product->get_price( 'edit' );
		$steps    = array();
		if ( '' === $store ) {
			return new Result( '', null, 'store', $steps );
		}
		$steps[] = self::step( 'store', null, $store, true );
		if ( $product->is_on_sale( 'edit' ) && '' !== (string) $product->get_sale_price( 'edit' ) ) {
			$steps[] = self::step( 'sale', null, (string) $product->get_sale_price( 'edit' ), true );
		}

		if ( self::is_quote_only( $product ) ) {
			$steps[] = self::step( 'quote-only', null, $store, true );
			return new Result( $store, null, 'store', $steps );
		}

		$best = new Result( $store, null, 'store', array() );
		if ( $product->is_type( array( 'simple', 'variation' ) ) ) {
			foreach ( array_unique( $roles ) as $role ) {
				list( $winner, $role_steps ) = self::candidate( $product, (string) $role, $quantity, $store );
				$steps                       = array_merge( $steps, $role_steps );
				if ( null === $winner ) {
					continue;
				}
				list( $amount, $source ) = $winner;
				if ( 'store' === $best->source || (float) $amount < (float) $best->price ) {
					$best = new Result( $amount, (string) $role, $source, array() );
				}
			}
		}

		return self::filtered( $best, $store, $product, $roles, $quantity, $steps );
	}

	/**
	 * Whether Request a Quote marks the product quote-only; such a product is left to that plugin (SPEC §11).
	 * Read through its own function, so a variation, category flags and its filter are handled there.
	 *
	 * @param WC_Product $product Product or variation.
	 */
	public static function is_quote_only( WC_Product $product ): bool {
		$class = '\\Performant\\RequestAQuote\\Catalog\\QuoteOnly';
		$check = array( $class, 'is_quote_only' );
		return is_callable( $check ) && (bool) call_user_func( $check, $product );
	}

	/**
	 * Apply the perfwhole_price filter, then cap the result at the store price (Must never 4).
	 *
	 * @param Result     $best     The winner so far.
	 * @param string     $store    The store price.
	 * @param WC_Product $product  Product.
	 * @param string[]   $roles    Roles.
	 * @param int        $quantity Quantity.
	 * @param array      $steps    Steps so far.
	 * @phpstan-param list<array{rule: string, role: string|null, amount: string, applied: bool, term_id?: int}> $steps
	 */
	private static function filtered( Result $best, string $store, WC_Product $product, array $roles, int $quantity, array $steps ): Result {
		/**
		 * The unit price a dealer pays. It is capped at the store price afterwards.
		 *
		 * @param string     $price    The price.
		 * @param WC_Product $product  The product or variation.
		 * @param string[]   $roles    The viewer's dealer roles.
		 * @param int        $quantity The quantity.
		 */
		$price = (string) apply_filters( 'perfwhole_price', $best->price, $product, $roles, $quantity );
		if ( $price !== $best->price && ( ! is_numeric( $price ) || (float) $price > (float) $store ) ) {
			$steps[] = self::step( 'cap', null, $store, true );
			return new Result( $store, null, 'store', $steps );
		}
		return new Result( $price, $price === $best->price ? $best->role : null, $best->source, $steps );
	}

	/**
	 * One role's price and the steps that explain it. In order: a break reached at this quantity, the product or
	 * variation role price, the category percent, the global percent (SPEC §7). A break or role price above the
	 * store price is ignored as if blank; later rules are recorded as not applied.
	 *
	 * @param WC_Product $product  Product or variation.
	 * @param string     $role     Role slug.
	 * @param int        $quantity Quantity.
	 * @param string     $store    The store's current price.
	 * @return array
	 * @phpstan-return array{0: array{0: string, 1: string}|null, 1: list<array{rule: string, role: string|null, amount: string, applied: bool, term_id?: int}>}
	 */
	private static function candidate( WC_Product $product, string $role, int $quantity, string $store ): array {
		$winner = null;
		$steps  = array();
		foreach ( self::fixed( $product, $role, $quantity ) as $found ) {
			$wins    = (float) $found[0] <= (float) $store;
			$steps[] = self::step( $wins ? $found[1] : 'role-ignored', $role, $found[0], $wins );
			if ( $wins ) {
				$winner = $found;
				break;
			}
		}

		$category = Rules::category_price( $product, $role, $store );
		if ( null !== $category ) {
			$wins            = null === $winner && (float) $category[0] <= (float) $store;
			$step            = self::step( 'category', $role, $category[0], $wins );
			$step['term_id'] = $category[1];
			$steps[]         = $step;
			$winner          = $wins ? array( $category[0], 'category' ) : $winner;
		}

		$global = Rules::global_price( $product, $role, $store );
		if ( null !== $global ) {
			$wins    = null === $winner && (float) $global <= (float) $store;
			$steps[] = self::step( 'global', $role, $global, $wins );
			$winner  = $wins ? array( $global, 'global' ) : $winner;
		}
		return array( $winner, $steps );
	}

	/**
	 * The role's break reached at this quantity and its role price, in that order, each where set.
	 *
	 * @param WC_Product $product  Product or variation.
	 * @param string     $role     Role slug.
	 * @param int        $quantity Quantity.
	 * @return array
	 * @phpstan-return list<array{0: string, 1: string}>
	 */
	private static function fixed( WC_Product $product, string $role, int $quantity ): array {
		$ids = array( $product->get_id() );
		if ( $product->get_parent_id() > 0 ) {
			$ids[] = $product->get_parent_id();
		}

		$found = array();
		foreach ( $ids as $id ) {
			$rows = Store::breaks( $id )[ $role ] ?? array();
			if ( array() !== $rows ) {
				$break = self::break_price( $rows, $quantity );
				if ( null !== $break ) {
					$found[] = array( $break, 'break' );
				}
				break;
			}
		}
		foreach ( $ids as $id ) {
			$price = Store::prices( $id )[ $role ] ?? '';
			if ( '' !== $price ) {
				$found[] = array( $price, 'role' );
				break;
			}
		}
		return $found;
	}

	/**
	 * The price of the row with the largest quantity not above the one asked for.
	 *
	 * @param array $rows     Rows of array( 'qty' => int, 'price' => string ).
	 * @param int   $quantity Quantity.
	 * @return string|null
	 * @phpstan-param list<array{qty: int, price: string}> $rows
	 */
	private static function break_price( array $rows, int $quantity ): ?string {
		$found = null;
		$best  = 0;
		foreach ( $rows as $row ) {
			if ( (int) $row['qty'] <= $quantity && (int) $row['qty'] > $best ) {
				$best  = (int) $row['qty'];
				$found = (string) $row['price'];
			}
		}
		return $found;
	}

	/**
	 * One step of the explanation.
	 *
	 * @param string      $rule    Rule name.
	 * @param string|null $role    Role.
	 * @param string      $amount  Amount.
	 * @param bool        $applied Whether it was used.
	 * @return array
	 * @phpstan-return array{rule: string, role: string|null, amount: string, applied: bool, term_id?: int}
	 */
	private static function step( string $rule, ?string $role, string $amount, bool $applied ): array {
		return array(
			'rule'    => $rule,
			'role'    => $role,
			'amount'  => $amount,
			'applied' => $applied,
		);
	}
}
