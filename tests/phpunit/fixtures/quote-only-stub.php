<?php
/**
 * Test stub for Request a Quote's quote-only check; flags products by an ID list. Loaded by QuoteOnlyTest only.
 *
 * @package Performant\WholesalePrices
 */

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound -- A stand-in for the sibling plugin's own namespace.
namespace Performant\RequestAQuote\Catalog;

/**
 * Stand-in for the sibling plugin's class.
 */
final class QuoteOnly {

	/**
	 * Flagged product ids; a variation counts when its parent is flagged.
	 *
	 * @var int[]
	 */
	public static $ids = array();

	/**
	 * Whether the product is flagged.
	 *
	 * @param \WC_Product $product Product or variation.
	 */
	public static function is_quote_only( $product ): bool {
		$id = $product->get_parent_id() > 0 ? $product->get_parent_id() : $product->get_id();
		return in_array( $id, self::$ids, true );
	}
}
