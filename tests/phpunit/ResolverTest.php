<?php
/**
 * Prices\Resolver and perfwhole_get_price(): the worked example of SPEC F5.
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Resolver;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Product_Grouped;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * One case per row of the F5 table, plus roles, variations, caps and the no-writes rule.
 */
class ResolverTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		add_role( 'contractor', 'Contractor' );
		update_option( RoleList::OPTION, array( 'wholesale', 'contractor' ) );
	}

	public function tear_down() {
		remove_all_filters( 'perfwhole_price' );
		delete_option( RoleList::OPTION );
		remove_role( 'contractor' );
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	/**
	 * One break row, as a list of rows.
	 *
	 * @param int    $qty   Quantity.
	 * @param string $price Price.
	 * @return array
	 */
	private static function rows( int $qty, string $price ): array {
		return array(
			array(
				'qty'   => $qty,
				'price' => $price,
			),
		);
	}

	private function simple( string $regular = '100', string $sale = '85' ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_regular_price( $regular );
		$product->set_sale_price( $sale );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		Store::save_breaks( $product->get_id(), array( 'wholesale' => self::rows( 12, '72' ) ) );
		return $product;
	}

	/**
	 * The store's own price meta, which the plugin must never change.
	 *
	 * @param int $id Product ID.
	 * @return array
	 */
	private static function stored( int $id ): array {
		return array( get_post_meta( $id, '_price', true ), get_post_meta( $id, '_regular_price', true ), get_post_meta( $id, '_sale_price', true ) );
	}

	/**
	 * Runs $fn and returns every SQL statement sent to the database while it ran.
	 *
	 * The 'query' filter fires on every query, unlike $wpdb->queries, which needs SAVEQUERIES.
	 *
	 * @param callable $callback Code to run.
	 * @return string[]
	 */
	private static function collect_queries( callable $callback ): array {
		$queries   = array();
		$collector = static function ( $sql ) use ( &$queries ) {
			$queries[] = $sql;
			return $sql;
		};
		add_filter( 'query', $collector );
		try {
			$callback();
		} finally {
			remove_filter( 'query', $collector );
		}
		return $queries;
	}

	public function example_rows(): array {
		return array(
			'visitor x1'    => array( array(), 1, '85', '85' ),
			'wholesale x1'  => array( array( 'wholesale' ), 1, '85', '80' ),
			'wholesale x12' => array( array( 'wholesale' ), 12, '85', '72' ),
			'sale 70 x1'    => array( array( 'wholesale' ), 1, '70', '70' ),
			'sale 70 x12'   => array( array( 'wholesale' ), 12, '70', '70' ),
		);
	}

	/**
	 * Each row of the F5 table.
	 *
	 * @dataProvider example_rows
	 * @param string[] $roles    Roles.
	 * @param int      $qty      Quantity.
	 * @param string   $sale     Sale price.
	 * @param string   $expected Expected price.
	 */
	public function test_worked_example( array $roles, int $qty, string $sale, string $expected ) {
		$product = $this->simple( '100', $sale );
		$before  = self::stored( $product->get_id() );
		$this->assertSame( $expected, Resolver::resolve( $product, $roles, $qty )->price );
		$this->assertSame( $before, self::stored( $product->get_id() ) );
	}

	public function test_role_price_above_store_is_ignored_with_a_step() {
		$product = $this->simple();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '120' ) );
		Store::save_breaks( $product->get_id(), array( 'wholesale' => array() ) );
		$before = self::stored( $product->get_id() );
		$result = Resolver::resolve( $product, array( 'wholesale' ), 1 );
		$this->assertSame( '85', $result->price );
		$this->assertSame( 'store', $result->source );
		$this->assertContains( 'role-ignored', array_column( $result->steps, 'rule' ) );
		$this->assertSame( $before, self::stored( $product->get_id() ) );
	}

	public function test_lowest_role_wins() {
		$product = $this->simple();
		Store::save_prices( $product->get_id(), array( 'contractor' => '75' ) );
		$before = self::stored( $product->get_id() );
		$result = Resolver::resolve( $product, array( 'wholesale', 'contractor' ), 1 );
		$this->assertSame( '75', $result->price );
		$this->assertSame( 'contractor', $result->role );

		Store::save_breaks( $product->get_id(), array( 'wholesale' => self::rows( 1, '78' ) ) );
		$this->assertSame( '78', Resolver::resolve( $product, array( 'wholesale' ), 1 )->price );
		$this->assertSame( '75', Resolver::resolve( $product, array( 'wholesale', 'contractor' ), 1 )->price );
		$this->assertSame( $before, self::stored( $product->get_id() ) );
	}

	public function test_variations_inherit_from_the_parent() {
		$parent = new WC_Product_Variable();
		$parent->save();
		Store::save_prices( $parent->get_id(), array( 'wholesale' => '82' ) );
		Store::save_breaks( $parent->get_id(), array( 'wholesale' => self::rows( 5, '70' ) ) );

		$own = $this->variation( $parent->get_id() );
		Store::save_prices( $own->get_id(), array( 'wholesale' => '80' ) );
		$sibling = $this->variation( $parent->get_id() );
		$before  = array( self::stored( $parent->get_id() ), self::stored( $own->get_id() ), self::stored( $sibling->get_id() ) );

		$this->assertSame( '80', Resolver::resolve( $own, array( 'wholesale' ), 1 )->price );
		$this->assertSame( '82', Resolver::resolve( $sibling, array( 'wholesale' ), 1 )->price );
		// No break rows of its own: the parent's apply.
		$this->assertSame( '70', Resolver::resolve( $sibling, array( 'wholesale' ), 5 )->price );

		// Own rows replace the parent's.
		Store::save_breaks( $own->get_id(), array( 'wholesale' => self::rows( 10, '60' ) ) );
		$this->assertSame( '80', Resolver::resolve( $own, array( 'wholesale' ), 5 )->price );
		$this->assertSame( '60', Resolver::resolve( $own, array( 'wholesale' ), 10 )->price );

		// No parent amount and no break: the store price.
		Store::save_prices( $parent->get_id(), array( 'wholesale' => '' ) );
		Store::save_breaks( $parent->get_id(), array( 'wholesale' => array() ) );
		$this->assertSame( '90', Resolver::resolve( $sibling, array( 'wholesale' ), 1 )->price );

		$this->assertSame( $before[1], self::stored( $own->get_id() ) );
		$this->assertSame( $before[2], self::stored( $sibling->get_id() ) );
		$this->assertSame( $before[0], self::stored( $parent->get_id() ) );
	}

	private function variation( int $parent_id ): WC_Product_Variation {
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent_id );
		$variation->set_regular_price( '90' );
		$variation->save();
		return $variation;
	}

	public function test_no_price_grouped_and_filter_cap() {
		$none = new WC_Product_Simple();
		$none->save();
		Store::save_prices( $none->get_id(), array( 'wholesale' => '80' ) );
		$this->assertSame( '', Resolver::resolve( $none, array( 'wholesale' ), 1 )->price );

		$grouped = new WC_Product_Grouped();
		$grouped->save();
		Store::save_prices( $grouped->get_id(), array( 'wholesale' => '80' ) );
		$result = Resolver::resolve( $grouped, array( 'wholesale' ), 1 );
		$this->assertSame( 'store', $result->source );

		$product = $this->simple();
		add_filter( 'perfwhole_price', static fn() => '200' );
		$this->assertSame( '85', Resolver::resolve( $product, array( 'wholesale' ), 1 )->price );
	}

	public function test_public_function_and_nothing_is_written() {
		$product = $this->simple();
		$id      = $product->get_id();
		$user    = self::factory()->user->create( array( 'role' => 'wholesale' ) );
		$before  = self::stored( $id );

		$price   = null;
		$missing = false;
		$queries = self::collect_queries(
			static function () use ( $id, $user, &$price, &$missing ) {
				$price   = perfwhole_get_price( $id, $user, 12 );
				$missing = perfwhole_get_price( 99999999 );
			}
		);

		$this->assertSame( '72', $price['price'] );
		$this->assertNull( $missing );
		$this->assertNotEmpty( $queries, 'The query filter saw no SQL, so the no-writes check would pass without checking anything.' );
		foreach ( $queries as $sql ) {
			$this->assertDoesNotMatchRegularExpression( '/^\s*(INSERT|UPDATE|DELETE|REPLACE)/i', $sql );
		}

		$this->assertSame( $before, self::stored( $id ) );
	}
}
