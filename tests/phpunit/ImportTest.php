<?php
/**
 * CSV import of role prices and breaks (SPEC §7).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Cache;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Transfer\Exporter;
use Performant\WholesalePrices\Transfer\Importer;
use WC_Product_Grouped;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Validation, the report, all or nothing, and the dry run.
 */
class ImportTest extends WP_UnitTestCase {

	private const HEADER = "product_id,parent_id,sku,name,role,price,breaks\n";

	/**
	 * Files written by the test.
	 *
	 * @var string[]
	 */
	private array $files = array();

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		add_role( 'vip', 'VIP' );
		update_option( RoleList::OPTION, array( 'wholesale', 'vip' ) );
	}

	public function tear_down() {
		foreach ( $this->files as $file ) {
			wp_delete_file( $file );
		}
		delete_option( RoleList::OPTION );
		remove_role( 'wholesale' );
		remove_role( 'vip' );
		parent::tear_down();
	}

	/**
	 * Write a temporary CSV file.
	 *
	 * @param string $text File contents.
	 */
	private function file( string $text ): string {
		$path          = (string) wp_tempnam( 'perfwhole-import' );
		$this->files[] = $path;
		file_put_contents( $path, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		return $path;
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
	 * Our meta of the given items.
	 *
	 * @param int[] $ids Item IDs.
	 */
	private function stored( array $ids ): array {
		$out = array();
		foreach ( $ids as $id ) {
			$out[ $id ] = array( Store::prices( $id ), Store::breaks( $id ) );
		}
		return $out;
	}

	public function test_an_exported_file_imported_unchanged_changes_nothing(): void {
		$id = $this->simple( 'W-1' );
		Store::save_prices( $id, array( 'wholesale' => '80' ) );
		Store::save_breaks(
			$id,
			array(
				'wholesale' => array(
					array(
						'qty'   => 12,
						'price' => '72',
					),
				),
			)
		);
		$before = $this->stored( array( $id ) );
		$path   = $this->file( '' );
		$handle = fopen( $path, 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		Exporter::write( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$result = Importer::run( $path, false );
		$this->assertSame( '', $result['error'] );
		$this->assertCount( 2, $result['rows'] );
		$this->assertSame( array( 'unchanged', 'unchanged' ), array_column( $result['rows'], 'result' ) );
		$this->assertSame( 2, $result['rows'][0]['row'] );
		$this->assertSame( $before, $this->stored( array( $id ) ) );
		$this->assertSame( '2 rows: 0 changes, 2 unchanged, 0 errors.', Importer::totals( $result['rows'] ) );
	}

	public function test_sets_price_and_breaks_and_a_blank_price_clears(): void {
		$id    = $this->simple( 'W-1' );
		$other = $this->simple( 'W-2' );
		Store::save_prices( $id, array( 'wholesale' => '85' ) );
		Store::save_prices( $other, array( 'vip' => '90' ) );

		$result = Importer::run( $this->file( self::HEADER . "{$id},0,W-1,Widget,wholesale,80,12:72;48:65\n{$other},,,,vip,,\n" ), false );

		$this->assertTrue( $result['written'] );
		$this->assertSame( 'set price 80 (was 85); set 2 breaks', $result['rows'][0]['result'] );
		$this->assertSame( 'cleared price', $result['rows'][1]['result'] );
		$this->assertSame( array( 'wholesale' => '80' ), Store::prices( $id ) );
		$this->assertSame( array( 12, 48 ), array_column( Store::breaks( $id )['wholesale'], 'qty' ) );
		$this->assertSame( array(), Store::prices( $other ) );
	}

	/**
	 * Each bad row, and the message it gets.
	 */
	public function test_each_error_is_reported_on_its_row_and_nothing_is_written(): void {
		$id    = $this->simple( 'W-1' );
		$other = $this->simple( 'W-2' );
		$third = $this->simple( 'W-3' );
		$this->simple( 'W-4' );
		$grouped = new WC_Product_Grouped();
		$grouped->set_name( 'Set' );
		$group  = $grouped->save();
		$eleven = implode( ';', array_map( static fn( $q ) => "{$q}:" . ( 100 - $q ), range( 1, 11 ) ) );
		$rows   = array(
			array( "{$id},,,,dealer,80,", 'Not a dealer role: dealer' ),
			array( "{$other},,,,wholesale,-1,", 'Wholesale price was not saved' ),
			array( "{$other},,,,vip,80.123,", 'VIP price was not saved' ),
			array( "{$third},,,,wholesale,,12:72;12:70", 'quantity 12 is used twice' ),
			array( "{$third},,,,vip,,12:72;48:75", 'row 2: the price is above the row before it' ),
			array( ",,W-4,,wholesale,,{$eleven}", 'at most 10 rows' ),
			array( '999999,,,,wholesale,80,', 'Unknown product ID: 999999' ),
			array( "{$id},,W-2,,wholesale,80,", 'product_id and sku name different items' ),
			array( "{$group},,,,wholesale,80,", 'Not a simple product, variable product or variation' ),
			array( ',,W-1,,wholesale,80,', '' ),
			array( "{$id},,,,wholesale,81,", 'Duplicate of row 11' ),
		);
		$before = $this->stored( array( $id, $other, $third, $group ) );

		$result = Importer::run( $this->file( self::HEADER . implode( "\n", array_column( $rows, 0 ) ) . "\n" ), false );

		$this->assertFalse( $result['written'] );
		$line = 1;
		foreach ( array_column( $rows, 1 ) as $index => $message ) {
			++$line;
			$this->assertSame( $line, $result['rows'][ $index ]['row'] );
			if ( '' === $message ) {
				$this->assertSame( 'changed', $result['rows'][ $index ]['status'] );
				continue;
			}
			$this->assertSame( 'error', $result['rows'][ $index ]['status'], $message );
			$this->assertStringContainsString( $message, $result['rows'][ $index ]['result'] );
		}
		$this->assertSame( $before, $this->stored( array( $id, $other, $third, $group ) ) );
		$this->assertSame( '11 rows: 1 changes, 0 unchanged, 10 errors.', Importer::totals( $result['rows'] ) );
	}

	public function test_a_missing_column_fails_the_whole_file(): void {
		$id     = $this->simple( 'W-1' );
		$result = Importer::run( $this->file( "product_id,price,breaks\n{$id},80,\n" ), false );
		$this->assertSame( 'Missing column: role', $result['error'] );
		$this->assertSame( array(), Store::prices( $id ) );

		$result = Importer::run( $this->file( "name,role,price,breaks\nx,wholesale,80,\n" ), false );
		$this->assertStringStartsWith( 'Missing column:', $result['error'] );
	}

	public function test_the_dry_run_writes_nothing(): void {
		$id     = $this->simple( 'W-1' );
		$result = Importer::run( $this->file( self::HEADER . "{$id},,,,wholesale,80,12:72\n" ), true );
		$this->assertFalse( $result['written'] );
		$this->assertSame( 'set price 80; set 1 breaks', $result['rows'][0]['result'] );
		$this->assertSame( array(), Store::prices( $id ) );
		$this->assertSame( array(), Store::breaks( $id ) );
	}

	public function test_a_bom_and_an_escaped_sku_are_read(): void {
		$id     = $this->simple( '=SUM(A1)' );
		$result = Importer::run( $this->file( "\xEF\xBB\xBFsku,role,price,breaks,extra\n'=SUM(A1),wholesale,80,,x\n" ), false );
		$this->assertSame( '', $result['error'] );
		$this->assertTrue( $result['written'] );
		$this->assertSame( array( 'wholesale' => '80' ), Store::prices( $id ) );
	}

	public function test_a_changed_variation_drops_its_parents_cached_range(): void {
		Cache::register();
		$variable = new WC_Product_Variable();
		$variable->set_name( 'Shirt' );
		$parent    = $variable->save();
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent );
		$variation->set_regular_price( '10' );
		$child = $variation->save();

		$calls   = 0;
		$compute = static function () use ( &$calls ) {
			++$calls;
			return array( 'min' => $calls );
		};
		Cache::range( wc_get_product( $parent ), array( 'wholesale' ), $compute );
		Cache::range( wc_get_product( $parent ), array( 'wholesale' ), $compute );
		$this->assertSame( 1, $calls );

		Importer::run( $this->file( self::HEADER . "{$child},{$parent},,,wholesale,8,\n" ), false );

		Cache::range( wc_get_product( $parent ), array( 'wholesale' ), $compute );
		$this->assertSame( 2, $calls );
		$this->assertSame( array( 'wholesale' => '8' ), Store::prices( $child ) );
	}
}
