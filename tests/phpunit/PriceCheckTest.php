<?php
/**
 * Admin\PriceCheck (SPEC §8 F11).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Admin\PriceCheck;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Visibility\Gate;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * The rendered screen holds the figures and the steps, and touches no user, cart or session.
 */
class PriceCheckTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		get_role( 'administrator' )->add_cap( 'manage_woocommerce' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		$_GET = array();
		delete_option( RoleList::OPTION );
		delete_option( Gate::MODE_OPTION );
		get_role( 'administrator' )->remove_cap( 'manage_woocommerce' );
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	private function product( string $role_price ): int {
		$product = new WC_Product_Simple();
		$product->set_status( 'publish' );
		$product->set_regular_price( '100' );
		$product->set_sale_price( '85' );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => $role_price ) );
		$row = array(
			'qty'   => 12,
			'price' => '72',
		);
		Store::save_breaks( $product->get_id(), array( 'wholesale' => array( $row ) ) );
		return $product->get_id();
	}

	private function render( int $id, string $role, int $qty ): string {
		$_GET = array(
			'product'  => (string) $id,
			'role'     => $role,
			'quantity' => (string) $qty,
		);
		ob_start();
		PriceCheck::render_body();
		return (string) ob_get_clean();
	}

	public function test_example_shows_every_figure_and_matches_the_function() {
		$id   = $this->product( '80' );
		$html = $this->render( $id, 'wholesale', 12 );
		$text = html_entity_decode( wp_strip_all_tags( $html ) );
		$this->assertMatchesRegularExpression( '/Store price\s*\S*85\.00.*regular \S*100\.00, sale \S*85\.00/', $text );
		$this->assertMatchesRegularExpression( '/Role price\s*\S*80\.00/', $text );
		$this->assertMatchesRegularExpression( '/Break\s*\S*72\.00 \(from 12\)/', $text );
		$this->assertMatchesRegularExpression( '/Result\s*\S*72\.00/', $text );
		$this->assertStringContainsString( 'Displayed price', $text );
		$user = self::factory()->user->create( array( 'role' => 'wholesale' ) );
		$this->assertSame( '72', perfwhole_get_price( $id, $user, 12 )['price'] );
	}

	public function test_role_price_above_store_price_is_ignored_with_reason() {
		$id = $this->product( '120' );
		Store::save_breaks( $id, array( 'wholesale' => array() ) );
		$text = wp_strip_all_tags( $this->render( $id, 'wholesale', 1 ) );
		$this->assertStringContainsString( 'Ignored', $text );
		$this->assertStringContainsString( "above the store's current price", html_entity_decode( $text, ENT_QUOTES ) );
	}

	public function test_visitor_with_hidden_prices() {
		update_option( Gate::MODE_OPTION, 'logged_in' );
		$text = wp_strip_all_tags( $this->render( $this->product( '80' ), '', 1 ) );
		$this->assertStringContainsString( 'No price shown: Log in to see prices', $text );
	}

	public function test_a_customer_cannot_reach_the_page() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertFalse( user_can( get_current_user_id(), 'edit_users' ) );
		PriceCheck::add_menu();
		$this->expectException( \WPDieException::class );
		$thrower = static function () {
			throw new \WPDieException( 'die' );
		};
		add_filter(
			'wp_die_handler',
			static function () use ( $thrower ) {
				return $thrower;
			}
		);
		PriceCheck::render();
	}

	public function test_no_user_switch_no_session_and_few_queries() {
		global $wpdb;
		$id     = $this->product( '80' );
		$before = get_current_user_id();
		$loads  = did_action( 'woocommerce_load_cart_from_session' );
		$this->render( $id, 'wholesale', 12 ); // Warm caches the way a second view would.
		$queries = $wpdb->num_queries;
		$this->render( $id, 'wholesale', 12 );
		$this->assertSame( $before, get_current_user_id() );
		$this->assertSame( $loads, did_action( 'woocommerce_load_cart_from_session' ) ); // Counted as a change: WooCommerce's own test bootstrap may have loaded a cart already.
		$this->assertLessThanOrEqual( 15, $wpdb->num_queries - $queries );
	}

	public function test_states_without_a_price() {
		$this->assertStringContainsString( 'Product not found.', $this->render( 999999, '', 1 ) );
		$_GET = array();
		ob_start();
		PriceCheck::render_body();
		$this->assertStringNotContainsString( 'Result', (string) ob_get_clean() );
	}
}
