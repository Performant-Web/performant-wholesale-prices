<?php
/**
 * CSV export of role prices and breaks (SPEC §7).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Transfer\Exporter;
use Performant\WholesalePrices\Tests\Fixtures\Bundle_Product_Stub;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * The exporter's output, rows in product_id then role order.
 */
class ExportTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		add_role( 'vip', 'VIP' );
		update_option( RoleList::OPTION, array( 'wholesale', 'vip' ) );
	}

	public function tear_down() {
		delete_option( RoleList::OPTION );
		delete_option( 'woocommerce_price_decimal_sep' );
		delete_option( 'woocommerce_price_thousand_sep' );
		remove_role( 'wholesale' );
		remove_role( 'vip' );
		parent::tear_down();
	}

	/**
	 * Run the exporter and return the raw text.
	 */
	private function export(): string {
		$handle = fopen( 'php://memory', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		Exporter::write( $handle );
		rewind( $handle );
		$out = (string) stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $out;
	}

	/**
	 * Save a simple product.
	 *
	 * @param string $sku SKU.
	 */
	private function simple( string $sku ): int {
		$product = new WC_Product_Simple();
		$product->set_name( 'Widget' );
		$product->set_sku( $sku );
		$product->set_regular_price( '100' );
		return $product->save();
	}

	/**
	 * A product that reads as type 'bundle' (see ProductTypesTest::bundle()).
	 */
	private function bundle(): int {
		require_once __DIR__ . '/fixtures/bundle-product-stub.php';
		$id = $this->simple( 'B-1' );
		wp_set_object_terms( $id, 'bundle', 'product_type' );
		add_filter(
			'woocommerce_product_type_query',
			static function ( $type, $product_id ) use ( $id ) {
				return $id === (int) $product_id ? 'bundle' : $type;
			},
			10,
			2
		);
		add_filter(
			'woocommerce_product_class',
			static function ( $classname, $product_type ) {
				return 'bundle' === $product_type ? Bundle_Product_Stub::class : $classname;
			},
			10,
			2
		);
		return $id;
	}

	public function test_rows_are_exact_and_ordered(): void {
		$simple = $this->simple( 'W-1' );
		Store::save_prices( $simple, array( 'wholesale' => '80' ) );
		Store::save_breaks(
			$simple,
			array(
				'wholesale' => array(
					array(
						'qty'   => 12,
						'price' => '72',
					),
					array(
						'qty'   => 48,
						'price' => '65',
					),
				),
			)
		);

		$variable = new WC_Product_Variable();
		$variable->set_name( 'Shirt' );
		$parent = $variable->save();
		Store::save_prices( $parent, array( 'vip' => '9.5' ) );
		$ids = array();
		foreach ( array( 'S', 'M' ) as $size ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $parent );
			$variation->set_sku( 'SH-' . $size );
			$variation->set_regular_price( '10' );
			$ids[] = $variation->save();
		}

		// A bundle-type product is not exported.
		$bundle = $this->bundle();

		$lines = explode( "\n", rtrim( $this->export(), "\n" ) );
		$this->assertSame( "\xEF\xBB\xBFproduct_id,parent_id,sku,name,role,price,breaks", $lines[0] );
		$this->assertContains( "{$simple},0,W-1,Widget,wholesale,80,12:72;48:65", $lines );
		$this->assertContains( "{$simple},0,W-1,Widget,vip,,", $lines );
		$this->assertContains( "{$parent},0,,Shirt,vip,9.5,", $lines );
		$this->assertContains( "{$ids[0]},{$parent},SH-S," . wc_get_product( $ids[0] )->get_name() . ',wholesale,,', $lines );
		$this->assertStringNotContainsString( "{$bundle},", implode( "\n", $lines ) );

		$order = array();
		foreach ( array_slice( $lines, 1 ) as $line ) {
			$cells   = explode( ',', $line );
			$order[] = (int) $cells[0];
		}
		$sorted = $order;
		sort( $sorted );
		$this->assertSame( $sorted, $order );
		$this->assertSame( 'wholesale', explode( ',', $lines[1] )[4] );
	}

	public function test_formula_sku_is_escaped(): void {
		$this->simple( '=SUM(A1)' );
		$this->assertStringContainsString( ",'=SUM(A1),Widget,", $this->export() );
	}

	public function test_comma_decimal_store_writes_a_dot(): void {
		update_option( 'woocommerce_price_decimal_sep', ',' );
		update_option( 'woocommerce_price_thousand_sep', '.' );
		$id = $this->simple( 'D-1' );
		Store::save_prices( $id, array( 'wholesale' => '80.5' ) );
		$this->assertStringContainsString( ',wholesale,80.5,', $this->export() );
	}

	public function test_no_listed_role_means_no_rows(): void {
		update_option( RoleList::OPTION, array() );
		$this->simple( 'N-1' );
		$this->assertSame( array(), RoleList::listed() );
		$lines = explode( "\n", rtrim( $this->export(), "\n" ) );
		$this->assertCount( 1, $lines );
	}
}
