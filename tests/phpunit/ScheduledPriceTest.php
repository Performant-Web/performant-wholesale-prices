<?php
/**
 * A dealer's price follows a store sale that starts or ends on a date (SPEC §8 F5 criterion 2, §11, §12).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Product_Attribute;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Regular 100, store sale 70 on a date, Wholesale 80. Each day-of step writes the sale dates the way a
 * merchant's save would, leaves the stale _price in place, and then runs only wc_scheduled_sales(),
 * which is the callback WooCommerce runs on the day. No $product->save() and no manual sync() sit
 * between the dates and the run, so a missing cache clear or price update shows up as a failed assertion.
 */
class ScheduledPriceTest extends WP_UnitTestCase {

	/**
	 * Plugin meta and options as they were before the first step; every step must leave them unchanged.
	 *
	 * @var array{meta: mixed, options: array<string, mixed>}
	 */
	private array $baseline = array();

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		delete_option( RoleList::OPTION );
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	/**
	 * Log in as a Wholesale customer.
	 */
	private function login_dealer(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'wholesale' ) ) );
	}

	/**
	 * Every option this plugin owns, as name => value, to prove no price is copied into one.
	 *
	 * @return array<string, mixed>
	 */
	private function plugin_options(): array {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'perfwhole\\_%'", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row['option_name'] ] = $row['option_value'];
		}
		return $out;
	}

	/**
	 * Capture the plugin's stored state for a product, to compare after each step.
	 *
	 * @param int $id Product or variation id.
	 */
	private function capture_baseline( int $id ): void {
		$this->baseline = array(
			'meta'    => get_post_meta( $id, '_perfwhole_prices', true ),
			'options' => $this->plugin_options(),
		);
	}

	/**
	 * Assert the plugin's stored state still matches the baseline.
	 *
	 * @param int    $id    Product or variation id.
	 * @param string $label Which step.
	 */
	private function assert_no_stored_prices_changed( int $id, string $label ): void {
		$this->assertSame( $this->baseline['meta'], get_post_meta( $id, '_perfwhole_prices', true ), "Stored prices changed $label." );
		$this->assertSame( $this->baseline['options'], $this->plugin_options(), "Plugin options changed $label." );
	}

	/**
	 * The dealer's price, as the plugin resolves it, for the current user.
	 *
	 * @param int $id Product id.
	 */
	private function dealer_price( int $id ): float {
		wp_cache_flush();
		return (float) perfwhole_get_price( wc_get_product( $id ) )['price'];
	}

	/**
	 * A visitor's price, as WooCommerce reports it.
	 *
	 * @param int $id Product id.
	 */
	private function visitor_price( int $id ): float {
		wp_cache_flush();
		return (float) wc_get_product( $id )->get_price();
	}

	/**
	 * The displayed range of a variable product's variations, as array( min, max ), for the current user.
	 *
	 * @param int $id Parent id.
	 */
	private function range( int $id ): array {
		wp_cache_flush();
		$prices = wc_get_product( $id )->get_variation_prices( true )['price'];
		return array( (float) min( $prices ), (float) max( $prices ) );
	}

	/**
	 * The text of the price HTML the dealer sees for a variable product, tags removed.
	 *
	 * @param int $id Parent id.
	 */
	private function dealer_text( int $id ): string {
		wp_cache_flush();
		return wp_strip_all_tags( (string) wc_get_product( $id )->get_price_html() );
	}

	/**
	 * Write the sale window directly, leaving _price as it was, then run WooCommerce's day-of callback.
	 *
	 * @param int         $id   Product or variation id.
	 * @param string      $from Sale start, a strtotime() expression.
	 * @param string|null $to   Sale end, a strtotime() expression, or null for none.
	 */
	private function run_sale_day( int $id, string $from, ?string $to ): void {
		update_post_meta( $id, '_sale_price_dates_from', strtotime( $from ) );
		if ( null === $to ) {
			delete_post_meta( $id, '_sale_price_dates_to' );
		} else {
			update_post_meta( $id, '_sale_price_dates_to', strtotime( $to ) );
		}
		wc_scheduled_sales();
	}

	public function test_simple_product_sale_follows_its_dates() {
		$product = new WC_Product_Simple();
		$product->set_regular_price( '100' );
		$product->set_sale_price( '70' );
		$product->set_date_on_sale_from( strtotime( '+1 day' ) );
		$product->save();
		$id = $product->get_id();
		Store::save_prices( $id, array( 'wholesale' => '80' ) );
		$this->capture_baseline( $id );

		// Step 1: the sale starts tomorrow; nothing has changed yet.
		$this->login_dealer();
		$this->assertSame( 80.0, $this->dealer_price( $id ), 'Step 1 dealer price.' );
		$this->assert_no_stored_prices_changed( $id, 'in step 1' );
		wp_set_current_user( 0 );
		$this->assertSame( 100.0, $this->visitor_price( $id ), 'Step 1 visitor price.' );

		// Step 2: the start date has passed. _price is still the stale 100 until the day-of run.
		$this->assertSame( '100', get_post_meta( $id, '_price', true ), 'Precondition: _price is stale before step 2.' );
		$this->run_sale_day( $id, '-1 day', null );
		$this->login_dealer();
		$this->assertSame( 70.0, $this->dealer_price( $id ), 'Step 2 dealer price.' );
		$this->assert_no_stored_prices_changed( $id, 'on the day the sale starts' );
		wp_set_current_user( 0 );
		$this->assertSame( 70.0, $this->visitor_price( $id ), 'Step 2 visitor price.' );

		// Step 3: the end date has passed. _price is still the stale 70 until the day-of run.
		$this->assertSame( '70', get_post_meta( $id, '_price', true ), 'Precondition: _price is stale before step 3.' );
		$this->run_sale_day( $id, '-2 days', '-1 day' );
		$this->login_dealer();
		$this->assertSame( 80.0, $this->dealer_price( $id ), 'Step 3 dealer price.' );
		$this->assert_no_stored_prices_changed( $id, 'after the sale ends' );
		wp_set_current_user( 0 );
		$this->assertSame( 100.0, $this->visitor_price( $id ), 'Step 3 visitor price.' );
	}

	public function test_variable_product_range_follows_a_variation_sale() {
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'a', 'b' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Shirt' );
		$parent->set_status( 'publish' );
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		$parent_id = $parent->get_id();

		$sizes         = array(
			'a' => '100',
			'b' => '90',
		);
		$variation_ids = array();
		foreach ( $sizes as $size => $regular ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $parent_id );
			$variation->set_attributes( array( 'size' => $size ) );
			$variation->set_regular_price( $regular );
			$variation->set_status( 'publish' );
			$variation->save();
			$variation_ids[ $size ] = $variation->get_id();
		}
		$a = $variation_ids['a'];

		// The variation's sale is scheduled for tomorrow.
		$variation = wc_get_product( $a );
		$variation->set_sale_price( '70' );
		$variation->set_date_on_sale_from( strtotime( '+1 day' ) );
		$variation->save();
		Store::save_prices( $a, array( 'wholesale' => '80' ) );
		$this->capture_baseline( $a );

		// Step 1: the sale has not started. Dealer 80 to 90, visitor 90 to 100, and the dealer's HTML shows the same range.
		$this->login_dealer();
		$this->assertSame( array( 80.0, 90.0 ), $this->range( $parent_id ), 'Step 1 dealer range.' );
		$this->assertSame( 80.0, $this->dealer_price( $a ), 'Step 1 dealer variation price.' );
		$dealer_text_before = $this->dealer_text( $parent_id );
		$this->assertStringContainsString( wp_strip_all_tags( wc_price( 80 ) ), $dealer_text_before, 'Step 1 dealer HTML shows 80.' );
		$this->assertStringContainsString( wp_strip_all_tags( wc_price( 90 ) ), $dealer_text_before, 'Step 1 dealer HTML shows 90.' );
		$this->assert_no_stored_prices_changed( $a, 'in step 1' );
		wp_set_current_user( 0 );
		$this->assertSame( array( 90.0, 100.0 ), $this->range( $parent_id ), 'Step 1 visitor range.' );

		// Step 2: the sale starts today. The stale _price on the variation is still 100 until the day-of run.
		$this->assertSame( '100', get_post_meta( $a, '_price', true ), 'Precondition: variation _price is stale before step 2.' );
		$this->run_sale_day( $a, '-1 day', null );
		$this->login_dealer();
		$this->assertSame( array( 70.0, 90.0 ), $this->range( $parent_id ), 'Step 2 dealer range.' );
		$this->assertSame( 70.0, $this->dealer_price( $a ), 'Step 2 dealer variation price.' );
		$dealer_text_on_day = $this->dealer_text( $parent_id );
		$this->assertStringContainsString( wp_strip_all_tags( wc_price( 70 ) ), $dealer_text_on_day, 'Step 2 dealer HTML shows 70.' );
		$this->assertStringNotContainsString( wp_strip_all_tags( wc_price( 80 ) ), $dealer_text_on_day, 'Step 2 dealer HTML no longer shows 80.' );
		$this->assert_no_stored_prices_changed( $a, 'on the day the sale starts' );
		wp_set_current_user( 0 );
		$this->assertSame( array( 70.0, 90.0 ), $this->range( $parent_id ), 'Step 2 visitor range.' );

		// Step 3: the sale has ended. The stale _price on the variation is still 70 until the day-of run.
		$this->assertSame( '70', get_post_meta( $a, '_price', true ), 'Precondition: variation _price is stale before step 3.' );
		$this->run_sale_day( $a, '-2 days', '-1 day' );
		$this->login_dealer();
		$this->assertSame( array( 80.0, 90.0 ), $this->range( $parent_id ), 'Step 3 dealer range.' );
		$this->assertSame( 80.0, $this->dealer_price( $a ), 'Step 3 dealer variation price.' );
		$this->assertStringContainsString( wp_strip_all_tags( wc_price( 80 ) ), $this->dealer_text( $parent_id ), 'Step 3 dealer HTML shows 80 again.' );
		$this->assert_no_stored_prices_changed( $a, 'after the sale ends' );
		wp_set_current_user( 0 );
		$this->assertSame( array( 90.0, 100.0 ), $this->range( $parent_id ), 'Step 3 visitor range.' );
	}
}
