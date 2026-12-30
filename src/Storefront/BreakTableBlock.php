<?php
/**
 * The "Wholesale break table" block: the same table and margin lines as the product page, for the entitled viewer only (SPEC §11).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Storefront;

use Performant\WholesalePrices\Visibility\Gate;
use WC_Product;

/**
 * A dynamic block. The editor shows a static placeholder; no price is fetched there.
 */
final class BreakTableBlock {

	public const NAME = 'performant-wholesale/break-table';

	private const EDITOR_HANDLE = 'perfwhole-break-table-block-editor';

	/**
	 * Register the block on init.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_block' ) );
	}

	/**
	 * Register the editor script and the block type.
	 */
	public static function register_block(): void {
		$src = plugins_url( 'assets/break-table-block.js', PERFWHOLE_FILE );
		wp_register_script(
			self::EDITOR_HANDLE,
			'' === $src ? false : $src,
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-i18n' ),
			PERFWHOLE_VERSION,
			true
		);
		register_block_type(
			dirname( PERFWHOLE_FILE ) . '/blocks/break-table',
			array( 'render_callback' => array( self::class, 'render_block' ) )
		);
	}

	/**
	 * The block's markup; an empty string for anyone not entitled and outside a product.
	 *
	 * @param mixed $attributes Block attributes (none).
	 * @param mixed $content    Inner content (none).
	 * @param mixed $block      The block instance, for the postId context.
	 */
	public static function render_block( $attributes = array(), $content = '', $block = null ): string {
		unset( $attributes, $content );
		$product = self::product( $block );
		if ( ! $product instanceof WC_Product || ! Gate::can_see_prices() ) {
			return '';
		}
		return BreakTable::markup( $product );
	}

	/**
	 * The product of the postId context, else the global one.
	 *
	 * @param mixed $block The block instance.
	 */
	private static function product( $block ): ?WC_Product {
		$id = ( is_object( $block ) && isset( $block->context['postId'] ) ) ? (int) $block->context['postId'] : 0;
		if ( $id > 0 && 'product' === get_post_type( $id ) ) {
			$found = wc_get_product( $id );
			return $found instanceof WC_Product ? $found : null;
		}
		$global = $GLOBALS['product'] ?? null;
		return $global instanceof WC_Product ? $global : null;
	}
}
