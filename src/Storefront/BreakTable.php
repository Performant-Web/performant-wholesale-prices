<?php
/**
 * The "Buy more, pay less" table on the product page, for the viewer's own role only (SPEC F4, §9 row 12, L2, L3).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Storefront;

use Performant\WholesalePrices\Prices\Resolver;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Product;

/**
 * Builds the rows from the same resolver the cart uses, then renders them. Reads only.
 */
final class BreakTable {

	private const SCRIPT = 'perfwhole-break-table';

	/**
	 * Hook the product page. Safe to call more than once.
	 */
	public static function register(): void {
		add_action( 'woocommerce_before_add_to_cart_form', array( self::class, 'print_table' ) );
		add_filter( 'woocommerce_available_variation', array( self::class, 'add_variation_table' ), 10, 3 );
	}

	/**
	 * The table of a simple product, or the empty slot the script fills for a variable one.
	 */
	public static function print_table(): void {
		global $product;
		$roles = self::viewer_roles();
		if ( ! $product instanceof WC_Product || array() === $roles ) {
			return;
		}
		if ( $product->is_type( 'variable' ) ) {
			echo '<div class="perfwhole-breaks-slot"></div>';
			return;
		}
		if ( $product->is_type( 'simple' ) ) {
			// Already escaped by render().
			echo self::render( $product, self::rows( $product, $roles ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Put the variation's table in its data, for a viewer with a dealer role only.
	 *
	 * @param mixed $data      Variation data.
	 * @param mixed $product   Variable product.
	 * @param mixed $variation Variation.
	 * @return mixed
	 */
	public static function add_variation_table( $data, $product, $variation ) {
		$roles = self::viewer_roles();
		if ( array() === $roles || ! is_array( $data ) || ! $variation instanceof WC_Product ) {
			return $data;
		}
		$rows = self::rows( $variation, $roles );
		if ( count( $rows ) >= 2 ) {
			wp_enqueue_script( self::SCRIPT, plugins_url( 'assets/break-table.js', PERFWHOLE_FILE ), array( 'jquery', 'wc-add-to-cart-variation' ), PERFWHOLE_VERSION, true );
		}
		$data['perfwhole_breaks'] = self::render( $variation, $rows );
		return $data;
	}

	/**
	 * The unit price from each quantity: quantity 1, then each break quantity of the roles, in order. A row
	 * that is not lower than the one before is dropped.
	 *
	 * @param WC_Product $product A simple product or a variation.
	 * @param string[]   $roles   The viewer's dealer roles.
	 * @return array
	 * @phpstan-return list<array{from: int, price: float}>
	 */
	public static function rows( WC_Product $product, array $roles ): array {
		$ids = array( $product->get_id() );
		if ( $product->get_parent_id() > 0 ) {
			$ids[] = $product->get_parent_id();
		}
		$quantities = array( 1 );
		foreach ( $ids as $id ) {
			$by_role = Store::breaks( $id );
			foreach ( $roles as $role ) {
				foreach ( $by_role[ $role ] ?? array() as $row ) {
					$quantities[] = (int) $row['qty'];
				}
			}
		}
		$quantities = array_unique( $quantities );
		sort( $quantities );

		$rows = array();
		$last = null;
		foreach ( $quantities as $from ) {
			$price = Resolver::resolve( $product, $roles, $from )->price;
			if ( '' === $price || ! is_numeric( $price ) || ( null !== $last && (float) $price >= $last ) ) {
				continue;
			}
			$last   = (float) $price;
			$rows[] = array(
				'from'  => $from,
				'price' => $last,
			);
		}
		return $rows;
	}

	/**
	 * The table markup; empty with fewer than two rows.
	 *
	 * @param WC_Product $product Product the prices are shown for (tax display).
	 * @param array      $rows    Rows from rows().
	 * @phpstan-param list<array{from: int, price: float}> $rows
	 */
	public static function render( WC_Product $product, array $rows ): string {
		if ( count( $rows ) < 2 ) {
			return '';
		}
		$text  = static fn( string $key, string $text ): string => (string) apply_filters( 'perfwhole_message', $text, $key );
		$html  = '<table class="perfwhole-breaks"><caption>' . esc_html( $text( 'breaks_caption', __( 'Buy more, pay less', 'performant-wholesale-prices-for-woocommerce' ) ) ) . '</caption>';
		$html .= '<thead><tr><th scope="col">' . esc_html( $text( 'breaks_quantity', __( 'Quantity', 'performant-wholesale-prices-for-woocommerce' ) ) ) . '</th>';
		$html .= '<th scope="col">' . esc_html( $text( 'breaks_price', __( 'Price per unit', 'performant-wholesale-prices-for-woocommerce' ) ) ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			/* translators: %d: the quantity the price starts at */
			$from  = sprintf( $text( 'breaks_from', __( 'From %d', 'performant-wholesale-prices-for-woocommerce' ) ), $row['from'] );
			$cost  = wc_price( (float) wc_get_price_to_display( $product, array( 'price' => $row['price'] ) ) );
			$html .= '<tr><td>' . esc_html( $from ) . '</td><td>' . wp_kses_post( $cost ) . '</td></tr>';
		}
		return $html . '</tbody></table>';
	}

	/**
	 * The viewer's dealer roles; empty for a visitor and in the admin.
	 *
	 * @return string[]
	 */
	private static function viewer_roles(): array {
		if ( 0 === get_current_user_id() || ( is_admin() && ! wp_doing_ajax() ) ) {
			return array();
		}
		/**
		 * The dealer roles a break table is shown for. The visibility setting empties it for a viewer who may not see prices.
		 *
		 * @param string[] $roles The viewer's dealer roles.
		 */
		$roles = apply_filters( 'perfwhole_break_table_roles', RoleList::user_roles() );
		return $roles;
	}
}
