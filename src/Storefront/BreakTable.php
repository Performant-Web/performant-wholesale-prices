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
	 * Print the table of a simple product, or the empty slot the script fills for a variable one; nothing where
	 * the Wholesale break table block is placed (it prints the table itself).
	 */
	public static function print_table(): void {
		global $product;
		if ( ! $product instanceof WC_Product || self::block_is_placed( $product ) ) {
			return;
		}
		echo self::markup( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by margin_lines() and render().
	}

	/**
	 * The table (with the margin lines) of a simple product, or the slot of a variable one, for the viewer's own
	 * roles; an empty string for anyone without a dealer role and for a quote-only product.
	 *
	 * @param WC_Product $product Product.
	 */
	public static function markup( WC_Product $product ): string {
		$roles = self::viewer_roles();
		if ( array() === $roles || Resolver::is_quote_only( $product ) ) {
			return '';
		}
		if ( $product->is_type( 'variable' ) ) {
			if ( self::loads_variations_by_ajax( $product ) && self::has_variation_breaks( $product->get_id() ) ) {
				// No variation data on page load, so add_variation_table() has not run; get_variation's AJAX call applies it.
				self::enqueue();
			}
			return '<div class="perfwhole-breaks-slot"></div>';
		}
		if ( $product->is_type( 'simple' ) ) {
			return self::margin_lines( $product, $roles ) . self::render( $product, self::rows( $product, $roles ) );
		}
		return '';
	}

	/**
	 * Whether the product's page content or the current block template holds the break table block.
	 *
	 * @param WC_Product $product Product.
	 */
	private static function block_is_placed( WC_Product $product ): bool {
		if ( has_block( BreakTableBlock::NAME, (string) get_post_field( 'post_content', $product->get_id() ) ) ) {
			return true;
		}
		$template = $GLOBALS['_wp_current_template_content'] ?? '';
		return is_string( $template ) && has_block( BreakTableBlock::NAME, $template );
	}

	/**
	 * Put the variation's table in its data, and its margin lines in the price, for a viewer with a dealer role only.
	 * WooCommerce's variation script shows the price HTML, so the margin lines need no script of their own.
	 *
	 * @param mixed $data      Variation data.
	 * @param mixed $product   Variable product.
	 * @param mixed $variation Variation.
	 * @return mixed
	 */
	public static function add_variation_table( $data, $product, $variation ) {
		$roles = self::viewer_roles();
		if ( array() === $roles || ! is_array( $data ) || ! $variation instanceof WC_Product || Resolver::is_quote_only( $variation ) ) {
			return $data;
		}
		$rows = self::rows( $variation, $roles );
		if ( count( $rows ) >= 2 ) {
			self::enqueue();
		}
		$data['perfwhole_breaks'] = self::render( $variation, $rows );
		$data['price_html']       = ( $data['price_html'] ?? '' ) . self::margin_lines( $variation, $roles );
		return $data;
	}

	/**
	 * Enqueue the script that swaps the table.
	 */
	private static function enqueue(): void {
		wp_enqueue_script( self::SCRIPT, plugins_url( 'assets/break-table.js', PERFWHOLE_FILE ), array( 'jquery', 'wc-add-to-cart-variation' ), PERFWHOLE_VERSION, true );
	}

	/**
	 * Whether WooCommerce leaves the variations to its get_variation AJAX call (more than the threshold).
	 *
	 * @param WC_Product $product Variable product.
	 */
	private static function loads_variations_by_ajax( WC_Product $product ): bool {
		// WooCommerce's own filter.
		$threshold = (int) apply_filters( 'woocommerce_ajax_variation_threshold', 30, $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		return count( $product->get_children() ) > $threshold;
	}

	/**
	 * One query: does the product or any of its variations have a break table stored?
	 *
	 * @param int $product_id Variable product id.
	 */
	private static function has_variation_breaks( int $product_id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return null !== $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND ( p.ID = %d OR p.post_parent = %d ) LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				Store::META_BREAKS,
				$product_id,
				$product_id
			)
		);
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
		$text   = static fn( string $key, string $text ): string => (string) apply_filters( 'perfwhole_message', $text, $key );
		$html   = '<table class="perfwhole-breaks"><caption>' . esc_html( $text( 'breaks_caption', __( 'Buy more, pay less', 'performant-wholesale-prices-for-woocommerce' ) ) ) . '</caption>';
		$html  .= '<thead><tr><th scope="col">' . esc_html( $text( 'breaks_quantity', __( 'Quantity', 'performant-wholesale-prices-for-woocommerce' ) ) ) . '</th>';
		$html  .= '<th scope="col">' . esc_html( $text( 'breaks_price', __( 'Price per unit', 'performant-wholesale-prices-for-woocommerce' ) ) ) . '</th>';
		$html  .= '<th scope="col">' . esc_html( $text( 'breaks_margin', __( 'Your margin', 'performant-wholesale-prices-for-woocommerce' ) ) ) . '</th></tr></thead><tbody>';
		$retail = self::list_amount( $product );
		foreach ( $rows as $row ) {
			/* translators: %d: the quantity the price starts at */
			$from  = sprintf( $text( 'breaks_from', __( 'From %d', 'performant-wholesale-prices-for-woocommerce' ) ), $row['from'] );
			$cost  = wc_price( (float) wc_get_price_to_display( $product, array( 'price' => $row['price'] ) ) );
			$html .= '<tr><td>' . esc_html( $from ) . '</td><td>' . wp_kses_post( $cost ) . '</td><td>' . wp_kses_post( self::margin_text( $retail, self::display( $product, $row['price'] ) ) ) . '</td></tr>';
		}
		return $html . '</tbody></table>';
	}

	/**
	 * "Suggested retail price", "Your price" and "Your margin" at quantity 1; empty when there is no price.
	 * The margin line is left out when the list price is not above the dealer's price (SPEC F10).
	 *
	 * @param WC_Product $product A simple product or a variation.
	 * @param string[]   $roles   The viewer's dealer roles.
	 */
	public static function margin_lines( WC_Product $product, array $roles ): string {
		if ( Resolver::is_quote_only( $product ) ) {
			return '';
		}
		$result = Resolver::resolve( $product, $roles, 1 );
		$price  = $result->price;
		// A dealer with no price of their own here pays the store's price: there is no margin, and the list price stays private.
		if ( '' === $price || ! is_numeric( $price ) || 'store' === $result->source ) {
			return '';
		}
		$text   = static fn( string $key, string $text ): string => (string) apply_filters( 'perfwhole_message', $text, $key );
		$retail = self::list_amount( $product );
		$mine   = self::display( $product, (float) $price );
		$lines  = array(
			array( $text( 'list_price', __( 'Suggested retail price', 'performant-wholesale-prices-for-woocommerce' ) ), wc_price( $retail ) ),
			array( $text( 'your_price', __( 'Your price', 'performant-wholesale-prices-for-woocommerce' ) ), wc_price( $mine ) ),
		);
		$margin = self::margin_text( $retail, $mine );
		if ( '' !== $margin ) {
			$lines[] = array( $text( 'your_margin', __( 'Your margin', 'performant-wholesale-prices-for-woocommerce' ) ), $margin );
		}
		$html = '<div class="perfwhole-margin">';
		foreach ( $lines as $line ) {
			$html .= '<p>' . esc_html( $line[0] ) . ' ' . wp_kses_post( $line[1] ) . '</p>';
		}
		return $html . '</div>';
	}

	/**
	 * The list price as shown: the item's own, else its parent's, else its regular price.
	 *
	 * @param WC_Product $product A simple product or a variation.
	 */
	private static function list_amount( WC_Product $product ): float {
		$stored = Store::list_price( $product->get_id() );
		if ( null === $stored && $product->get_parent_id() > 0 ) {
			$stored = Store::list_price( $product->get_parent_id() );
		}
		$amount = null !== $stored ? $stored : (string) get_post_meta( $product->get_id(), '_regular_price', true );
		return self::display( $product, is_numeric( $amount ) ? (float) $amount : 0.0 );
	}

	/**
	 * An amount as the store shows it (tax display, F5).
	 *
	 * @param WC_Product $product Product.
	 * @param float      $amount  Stored amount.
	 */
	private static function display( WC_Product $product, float $amount ): float {
		return (float) wc_get_price_to_display( $product, array( 'price' => $amount ) );
	}

	/**
	 * "{margin} ({percent}%)" for display amounts; empty when the list price is not above the price.
	 *
	 * @param float $retail Display list price.
	 * @param float $price Display price.
	 */
	private static function margin_text( float $retail, float $price ): string {
		if ( $retail <= $price ) {
			return '';
		}
		return wc_price( $retail - $price ) . ' (' . (int) round( ( $retail - $price ) / $retail * 100 ) . '%)';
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
