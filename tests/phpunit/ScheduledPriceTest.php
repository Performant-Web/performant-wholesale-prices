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
 * Regular 100, store sale 70 on a date, Wholesale 80. The sale changes the way WooCommerce does on the day:
 * the dates are set, then wc_scheduled_sales() runs. No real clock is involved.
 */
class ScheduledPriceTest extends WP_UnitTestCase {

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
	 * The dealer's displayed range of a variable product, as array( min, max ).
	 *
	 * @param int $id Parent id.
	 */
	private function dealer_range( int $id ): array {
		wp_cache_flush();
		$prices = wc_get_product( $id )->get_variation_prices( true )['price'];
		return array( (float) min( $prices ), (float) max( $prices ) );
	}

	/**
	 * Set the sale window relative to now and run WooCommerce's day-of callback.
	 *
	 * @param int         $id   Product or variation id.
	 * @param string      $from Sale start, a strtotime() expression.
	 * @param string|null $to   Sale end, a strtotime() expression, or null for none.
	 */
	private function schedule_sale( int $id, string $from, ?string $to ): void {
		$product = wc_get_product( $id );
		$product->set_date_on_sale_from( strtotime( $from ) );
		$product->set_date_on_sale_to( null === $to ? null : strtotime( $to ) );
		$product->save();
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
		$options_before = $this->plugin_options();
		$meta_before    = get_post_meta( $id, '_perfwhole_prices', true );

		// Step 1: the sale starts tomorrow; nothing has changed yet.
		$this->login_dealer();
		$this->assertSame( 80.0, $this->dealer_price( $id ) );
		wp_set_current_user( 0 );
		$this->assertSame( 100.0, $this->visitor_price( $id ) );

		// Step 2: the start date has passed and the sale has been applied.
		$this->schedule_sale( $id, '-1 day', null );
		$this->login_dealer();
		$this->assertSame( 70.0, $this->dealer_price( $id ) );
		wp_set_current_user( 0 );
		$this->assertSame( 70.0, $this->visitor_price( $id ) );

		// Step 3: the end date has passed and the sale has been removed.
		$this->schedule_sale( $id, '-2 days', '-1 day' );
		$this->login_dealer();
		$this->assertSame( 80.0, $this->dealer_price( $id ) );
		wp_set_current_user( 0 );
		$this->assertSame( 100.0, $this->visitor_price( $id ) );

		// No copy of a store price is kept by this plugin.
		$this->assertSame( $meta_before, get_post_meta( $id, '_perfwhole_prices', true ) );
		$this->assertSame( $options_before, $this->plugin_options() );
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

		$sizes = array(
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
		Store::save_prices( $a, array( 'wholesale' => '80' ) );
		WC_Product_Variable::sync( $parent_id );

		// Make the variation's sale scheduled for tomorrow.
		$variation = wc_get_product( $a );
		$variation->set_sale_price( '70' );
		$variation->set_date_on_sale_from( strtotime( '+1 day' ) );
		$variation->save();
		WC_Product_Variable::sync( $parent_id );
		$options_before = $this->plugin_options();
		$meta_before    = get_post_meta( $a, '_perfwhole_prices', true );

		// Step 1: the sale has not started; the dealer's range is 80 to 90.
		$this->login_dealer();
		$this->assertSame( array( 80.0, 90.0 ), $this->dealer_range( $parent_id ) );
		$this->assertSame( 80.0, $this->dealer_price( $a ) );
		wp_set_current_user( 0 );

		// Step 2: the sale has started; the dealer's range follows to 70 to 90.
		$this->schedule_sale( $a, '-1 day', null );
		WC_Product_Variable::sync( $parent_id );
		$this->login_dealer();
		$this->assertSame( array( 70.0, 90.0 ), $this->dealer_range( $parent_id ) );
		$this->assertSame( 70.0, $this->dealer_price( $a ) );
		wp_set_current_user( 0 );

		// Step 3: the sale has ended; the dealer's range returns to 80 to 90.
		$this->schedule_sale( $a, '-2 days', '-1 day' );
		WC_Product_Variable::sync( $parent_id );
		$this->login_dealer();
		$this->assertSame( array( 80.0, 90.0 ), $this->dealer_range( $parent_id ) );
		$this->assertSame( 80.0, $this->dealer_price( $a ) );
		wp_set_current_user( 0 );

		// No copy of a store price is kept by this plugin.
		$this->assertSame( $meta_before, get_post_meta( $a, '_perfwhole_prices', true ) );
		$this->assertSame( $options_before, $this->plugin_options() );
	}
}
