<?php
/**
 * The outcome of working out one unit price.
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Prices;

/**
 * A small value object: the price, which role and rule produced it, and the steps that explain it (SPEC F5, F11).
 */
final class Result {

	/**
	 * The unit price in WooCommerce's decimal format; '' when the product has none.
	 *
	 * @var string
	 */
	public $price;

	/**
	 * The role whose price won, or null.
	 *
	 * @var string|null
	 */
	public $role;

	/**
	 * Where the price came from: store, role, break, category or global.
	 *
	 * @var string
	 */
	public $source;

	/**
	 * The rules in the order they ran.
	 *
	 * @var array
	 * @phpstan-var list<array{rule: string, role: string|null, amount: string, applied: bool, term_id?: int}>
	 */
	public $steps;

	/**
	 * Build a result.
	 *
	 * @param string      $price  Unit price.
	 * @param string|null $role   Winning role.
	 * @param string      $source store, role, break, category or global.
	 * @param array       $steps  Steps, see the class property.
	 * @phpstan-param list<array{rule: string, role: string|null, amount: string, applied: bool, term_id?: int}> $steps
	 */
	public function __construct( string $price, ?string $role, string $source, array $steps ) {
		$this->price  = $price;
		$this->role   = $role;
		$this->source = $source;
		$this->steps  = $steps;
	}
}
