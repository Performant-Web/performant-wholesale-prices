<?php
/**
 * Admin\Warnings (SPEC §8 F12, F4, F10).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Admin\Warnings;
use Performant\WholesalePrices\Prices\Display;
use Performant\WholesalePrices\Prices\Rules;
use Performant\WholesalePrices\Prices\Store;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Covers each warning, that values stay as typed, and the Quantity Rules step.
 */
class WarningsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( 'perfwhole_roles', array( 'wholesale' ) );
	}

	public function tear_down() {
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	private function simple( string $regular = '100' ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Widget' );
		$product->set_regular_price( $regular );
		$product->save();
		return $product;
	}

	private function text( array $warnings ): string {
		return implode( "\n", $warnings );
	}

	/**
	 * One break row.
	 *
	 * @param int    $qty   Quantity.
	 * @param string $price Price.
	 * @return array<string, mixed>
	 */
	private static function row( int $qty, string $price ): array {
		return array(
			'qty'   => $qty,
			'price' => $price,
		);
	}

	/**
	 * Runs first on purpose: the stub function below cannot be removed once defined.
	 */
	public function test_without_quantity_rules_there_is_no_step_warning(): void {
		$product = $this->simple();
		Store::save_breaks( $product->get_id(), array( 'wholesale' => array( self::row( 12, '50' ) ) ) );
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		$this->assertFalse( function_exists( 'perfqr_get_rules' ) );
		$this->assertSame( array(), Warnings::for_product( $product ) );
	}

	public function test_role_price_above_regular_warns_and_keeps_the_value(): void {
		$product = $this->simple();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '120' ) );
		$text = $this->text( Warnings::for_product( $product ) );
		$this->assertStringContainsString( 'Wholesale price on Widget is above the regular price', $text );
		$this->assertSame( '120', Store::prices( $product->get_id() )['wholesale'] );
	}

	public function test_owner_with_a_dealer_role_still_gets_the_above_regular_warning(): void {
		$product = $this->simple();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '120' ) );
		Display::register();
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		get_userdata( $user )->add_role( 'wholesale' );
		wp_set_current_user( $user );
		$view = wc_get_product( $product->get_id() );
		$this->assertStringContainsString( 'is above the regular price', $this->text( Warnings::for_item( $view ) ) );
		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->assertStringContainsString( 'is above the regular price', $this->text( Warnings::for_item( wc_get_product( $product->get_id() ) ) ) );
		remove_filter( 'wp_doing_ajax', '__return_true' );
		wp_set_current_user( 0 );
	}

	public function test_variation_warning_names_its_attributes(): void {
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Shirt' );
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'large', 'small' ) );
		$attribute->set_variation( true );
		$attribute->set_visible( true );
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_attributes( array( 'size' => 'large' ) );
		$variation->set_regular_price( '100' );
		$variation->save();
		Store::save_prices( $variation->get_id(), array( 'wholesale' => '120' ) );
		$text = $this->text( Warnings::for_product( wc_get_product( $parent->get_id() ) ) );
		$this->assertStringContainsString( 'Shirt (', $text );
		$this->assertStringContainsString( 'large', $text );
		$this->assertStringContainsString( 'Wholesale price on', $text );
	}

	public function test_break_equal_to_role_price_warns(): void {
		$product = $this->simple();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		Store::save_breaks( $product->get_id(), array( 'wholesale' => array( self::row( 12, '80' ) ) ) );
		$this->assertStringContainsString( 'quantity break from 12 on Widget is not below', $this->text( Warnings::for_product( $product ) ) );
	}

	public function test_repeated_break_price_warns_on_the_second_row(): void {
		$product = $this->simple();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		Store::save_breaks(
			$product->get_id(),
			array( 'wholesale' => array( self::row( 6, '72' ), self::row( 12, '72' ) ) )
		);
		$warnings = Warnings::for_product( $product );
		$this->assertCount( 1, $warnings );
		$this->assertStringContainsString( 'from 12', $warnings[0] );
	}

	public function test_list_price_not_above_role_price_warns(): void {
		$product = $this->simple();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		Store::save_list_price( $product->get_id(), '75' );
		$this->assertStringContainsString( 'List price on Widget is not above the Wholesale price', $this->text( Warnings::for_product( $product ) ) );
	}

	public function test_clean_product_has_no_warnings(): void {
		$product = $this->simple();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		Store::save_breaks( $product->get_id(), array( 'wholesale' => array( self::row( 12, '70' ) ) ) );
		Store::save_list_price( $product->get_id(), '100' );
		$this->assertSame( array(), Warnings::for_product( $product ) );
	}

	public function test_quantity_rules_step_blocks_a_break(): void {
		if ( ! function_exists( 'perfqr_get_rules' ) ) {
			// phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed
			eval( 'function perfqr_get_rules( $product ) { return array( "min" => 0, "max" => 0, "step" => 10 ); }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
		}
		$product = $this->simple();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		Store::save_breaks(
			$product->get_id(),
			array( 'wholesale' => array( self::row( 12, '70' ), self::row( 20, '60' ) ) )
		);
		$warnings = Warnings::for_product( $product );
		$this->assertCount( 1, $warnings );
		$this->assertStringContainsString( 'from 12', $warnings[0] );
		$this->assertStringContainsString( 'cannot be bought', $warnings[0] );
	}

	/**
	 * A product whose Wholesale price is above its regular price.
	 *
	 * @param string $name Product name.
	 */
	private function warned( string $name = 'Widget' ): WC_Product_Simple {
		$product = $this->simple( '100' );
		$product->set_name( $name );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '150' ) );
		return $product;
	}

	public function test_site_health_lists_20_lowest_ids_of_25(): void {
		$ids = array();
		for ( $i = 0; $i < 25; $i++ ) {
			$ids[] = $this->warned( 'Warned ' . $i )->get_id();
		}
		$result = Warnings::test_price_warnings();
		$this->assertSame( 'recommended', $result['status'] );
		$this->assertSame( 'Some products have wholesale prices that do not apply as entered', $result['label'] );
		$this->assertSame( 20, substr_count( $result['description'], '<a href=' ) );
		$this->assertStringContainsString( 'post=' . $ids[19] . '&', $result['description'] );
		$this->assertStringNotContainsString( 'post=' . $ids[20] . '&', $result['description'] );
		$this->assertStringContainsString( 'performantweb.com/guides/wholesale-prices/price-warnings/', $result['actions'] );
	}

	public function test_site_health_good_with_no_warnings(): void {
		$product = $this->simple( '100' );
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		$this->assertSame( 'good', Warnings::test_price_warnings()['status'] );
	}

	public function test_site_health_lists_the_parent_of_a_warned_variation(): void {
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Parent shirt' );
		$parent->save();
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '100' );
		$variation->save();
		Store::save_prices( $variation->get_id(), array( 'wholesale' => '150' ) );
		$description = Warnings::test_price_warnings()['description'];
		$this->assertSame( 1, substr_count( $description, '<a href=' ) );
		$this->assertStringContainsString( 'post=' . $parent->get_id() . '&', $description );
		$this->assertStringContainsString( 'Parent shirt', $description );
	}

	public function test_currency_test_registered_only_with_a_currency_filter(): void {
		$this->assertArrayNotHasKey( 'perfwhole_currency', Warnings::site_health_tests( array() )['direct'] );
		$callback = static fn() => 'EUR';
		add_filter( 'woocommerce_currency', $callback );
		$tests    = Warnings::site_health_tests( array() );
		remove_filter( 'woocommerce_currency', $callback );
		$this->assertArrayHasKey( 'perfwhole_currency', $tests['direct'] );
		$result = Warnings::test_currency();
		$this->assertSame( 'recommended', $result['status'] );
		$this->assertSame( "Role prices are in the store's base currency", $result['label'] );
		$this->assertStringContainsString( get_option( 'woocommerce_currency' ), $result['description'] );
	}

	public function test_break_not_below_the_category_percent_price_warns(): void {
		$tools = (int) wp_insert_term( 'Tools', 'product_cat' )['term_id'];
		Rules::save_category( $tools, array( 'wholesale' => '10' ) );
		$product = new WC_Product_Simple();
		$product->set_name( 'Widget' );
		$product->set_regular_price( '100' );
		$product->set_sale_price( '85' );
		$product->set_category_ids( array( $tools ) );
		$product->save();
		$id = $product->get_id();

		Store::save_breaks( $id, array( 'wholesale' => array( self::row( 12, '78' ) ) ) );
		$text = $this->text( Warnings::for_product( $product ) );
		$this->assertStringContainsString( 'Break from 12 is not below the category price for Wholesale', $text );
		$this->assertSame( '78', Store::breaks( $id )['wholesale'][0]['price'], 'the value stays as typed' );

		Store::save_breaks( $id, array( 'wholesale' => array( self::row( 12, '72' ) ) ) );
		$this->assertStringNotContainsString( 'not below the category price', $this->text( Warnings::for_product( $product ) ) );
		delete_option( Rules::OPTION_CATEGORIES );
	}

	public function test_break_not_below_the_global_percent_price_warns(): void {
		Rules::save_global( array( 'wholesale' => '5' ) );
		$product = $this->simple();
		Store::save_breaks( $product->get_id(), array( 'wholesale' => array( self::row( 6, '95' ) ) ) );
		$this->assertStringContainsString( 'not below the every product price for Wholesale', $this->text( Warnings::for_product( $product ) ) );
		delete_option( Rules::OPTION_GLOBAL );
	}
}
