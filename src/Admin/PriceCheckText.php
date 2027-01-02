<?php
/**
 * The texts of the Wholesale price check screen (SPEC §8 F11).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Admin;

use Performant\WholesalePrices\Prices\Rules;
use Performant\WholesalePrices\Prices\Store;
use WC_Product;

/**
 * The store, role and break texts and the step lines. Output only; the screen decides what to show.
 */
final class PriceCheckText {

	/**
	 * The store's price with its regular and sale parts.
	 *
	 * @param WC_Product $product Product.
	 */
	public static function store_text( WC_Product $product ): string {
		$price = (string) $product->get_price( 'edit' );
		if ( '' === $price ) {
			return '—';
		}
		$text = wc_price( (float) $price );
		if ( $product->is_on_sale( 'edit' ) ) {
			$text .= ' ' . esc_html(
				sprintf(
					/* translators: 1: regular price, 2: sale price, as plain text */
					__( '(regular %1$s, sale %2$s)', 'performant-wholesale-prices-for-woocommerce' ),
					wp_strip_all_tags( wc_price( (float) get_post_meta( $product->get_id(), '_regular_price', true ) ) ),
					wp_strip_all_tags( wc_price( (float) $product->get_sale_price( 'edit' ) ) )
				)
			);
		}
		return $text;
	}

	/**
	 * The role's fixed price on the product (or its parent), as the screen shows it.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $role    Role or ''.
	 */
	public static function role_price( WC_Product $product, string $role ): string {
		if ( '' === $role ) {
			return '—';
		}
		foreach ( self::ids( $product ) as $id ) {
			$price = Store::prices( $id )[ $role ] ?? '';
			if ( '' !== $price ) {
				return wc_price( (float) $price );
			}
		}
		return '—';
	}

	/**
	 * The break row that applies at the quantity, with its quantity.
	 *
	 * @param WC_Product $product  Product.
	 * @param string     $role     Role or ''.
	 * @param int        $quantity Quantity.
	 */
	public static function break_text( WC_Product $product, string $role, int $quantity ): string {
		if ( '' === $role ) {
			return '—';
		}
		foreach ( self::ids( $product ) as $id ) {
			$rows = Store::breaks( $id )[ $role ] ?? array();
			if ( array() === $rows ) {
				continue;
			}
			$found = null;
			foreach ( $rows as $row ) {
				if ( (int) $row['qty'] <= $quantity && ( null === $found || (int) $row['qty'] > (int) $found['qty'] ) ) {
					$found = $row;
				}
			}
			if ( null === $found ) {
				return '—';
			}
			/* translators: 1: price, 2: quantity */
			return wc_price( (float) $found['price'] ) . ' ' . esc_html( sprintf( __( '(from %d)', 'performant-wholesale-prices-for-woocommerce' ), (int) $found['qty'] ) );
		}
		return '—';
	}

	/**
	 * The product id and its parent's, in the order the resolver reads them.
	 *
	 * @param WC_Product $product Product.
	 * @return int[]
	 */
	private static function ids( WC_Product $product ): array {
		$ids = array( $product->get_id() );
		if ( $product->get_parent_id() > 0 ) {
			$ids[] = $product->get_parent_id();
		}
		return $ids;
	}

	/**
	 * One step of the explanation as a line of HTML.
	 *
	 * @param array $step A resolver step.
	 * @phpstan-param array{rule: string, role: string|null, amount: string, applied: bool, term_id?: int} $step
	 */
	public static function step_text( array $step ): string {
		$amount = wp_strip_all_tags( wc_price( (float) $step['amount'] ) );
		$role   = (string) $step['role'];
		switch ( $step['rule'] ) {
			case 'store':
				/* translators: %s: price */
				$text = sprintf( __( 'Applied: the store price is %s.', 'performant-wholesale-prices-for-woocommerce' ), $amount );
				break;
			case 'sale':
				/* translators: %s: price */
				$text = sprintf( __( 'Applied: the product is on sale at %s.', 'performant-wholesale-prices-for-woocommerce' ), $amount );
				break;
			case 'break':
				/* translators: 1: role, 2: price */
				$text = sprintf( __( 'Applied: a quantity break for %1$s gives %2$s.', 'performant-wholesale-prices-for-woocommerce' ), $role, $amount );
				break;
			case 'role':
				/* translators: 1: role, 2: price */
				$text = sprintf( __( 'Applied: the %1$s role price is %2$s.', 'performant-wholesale-prices-for-woocommerce' ), $role, $amount );
				break;
			case 'role-ignored':
				/* translators: 1: role, 2: price */
				$text = sprintf( __( 'Ignored: the %1$s price %2$s is above the store\'s current price.', 'performant-wholesale-prices-for-woocommerce' ), $role, $amount );
				break;
			case 'category':
			case 'global':
				$text = self::percent_text( $step, $amount );
				break;
			case 'quote-only':
				$text = __( 'Not priced by this plugin: Request a Quote marks this product quote-only.', 'performant-wholesale-prices-for-woocommerce' );
				break;
			default:
				/* translators: %s: price */
				$text = sprintf( __( 'Applied: a filter asked for more than the store price, so the store price %s is used.', 'performant-wholesale-prices-for-woocommerce' ), $amount );
		}
		return esc_html( $text );
	}

	/**
	 * A category or global percent step as plain text: "Category "Tools": 10% off, 76.50".
	 *
	 * @param array  $step   A resolver step with rule category or global.
	 * @param string $amount The step's price as plain text.
	 * @phpstan-param array{rule: string, role: string|null, amount: string, applied: bool, term_id?: int} $step
	 */
	private static function percent_text( array $step, string $amount ): string {
		$role    = (string) $step['role'];
		$percent = '';
		if ( 'category' === $step['rule'] ) {
			$term    = get_term( (int) ( $step['term_id'] ?? 0 ), 'product_cat' );
			$name    = $term instanceof \WP_Term ? $term->name : '';
			$percent = Rules::category_percents( (int) ( $step['term_id'] ?? 0 ) )[ $role ] ?? '';
			/* translators: 1: category name, 2: percent, 3: price */
			$text = sprintf( __( 'Category "%1$s": %2$s%% off, %3$s', 'performant-wholesale-prices-for-woocommerce' ), $name, $percent, $amount );
		} else {
			$percent = Rules::global_percents()[ $role ] ?? '';
			/* translators: 1: percent, 2: price */
			$text = sprintf( __( 'Every product: %1$s%% off, %2$s', 'performant-wholesale-prices-for-woocommerce' ), $percent, $amount );
		}
		if ( ! $step['applied'] ) {
			$text .= ' ' . __( '(not applied: a role price or category percent comes first)', 'performant-wholesale-prices-for-woocommerce' );
		}
		return $role . ': ' . $text;
	}
}
