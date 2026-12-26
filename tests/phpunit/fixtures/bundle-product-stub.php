<?php
/**
 * A product of a type the plugin does not price (SPEC §7, "Not doing"): a stand-in for a bundle, as no bundle plugin is in the dev stack.
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests\Fixtures;

use WC_Product_Simple;

/**
 * Behaves like a simple product in every way except its type, which is 'bundle'.
 */
class Bundle_Product_Stub extends WC_Product_Simple {

	/**
	 * The product type.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'bundle';
	}
}
