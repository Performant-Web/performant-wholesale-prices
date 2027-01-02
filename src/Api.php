<?php
/**
 * The public function for developers (SPEC §9 row 17).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices;

use Performant\WholesalePrices\Prices\Resolver;
use Performant\WholesalePrices\Roles\RoleList;

/**
 * Behind perfwhole_get_price().
 */
final class Api {

	/**
	 * The unit price and the steps behind it.
	 *
	 * @param \WC_Product|int $product  Product object or id.
	 * @param int|null        $user_id  User id; null for the current user.
	 * @param int             $quantity Quantity.
	 * @return array|null Null for an unknown product.
	 * @phpstan-return array{price: string, steps: list<array{rule: string, role: string|null, amount: string, applied: bool, term_id?: int}>}|null
	 */
	public static function get_price( $product, ?int $user_id = null, int $quantity = 1 ): ?array {
		$product = $product instanceof \WC_Product ? $product : wc_get_product( $product );
		if ( ! $product ) {
			return null;
		}
		$result = Resolver::resolve( $product, RoleList::user_roles( $user_id ), $quantity );
		return array(
			'price' => $result->price,
			'steps' => $result->steps,
		);
	}
}
