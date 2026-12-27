<?php
/**
 * The free plugin works with no key, no licence and no account (SPEC §12 P6, F4): on a site where only the dealer roles are set.
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Admin\PriceCheck;
use Performant\WholesalePrices\Prices\CartPricing;
use Performant\WholesalePrices\Prices\Display;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Storefront\BreakTable;
use Performant\WholesalePrices\Visibility\Gate;
use Performant\WholesalePrices\Visibility\Storefront;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Every feature runs on a bare install: the only option set is the list of dealer roles.
 */
class NoPaidGateTest extends WP_UnitTestCase {

	/**
	 * Dealer id.
	 *
	 * @var int
	 */
	private $dealer;

	public function set_up() {
		parent::set_up();
		global $wpdb;
		add_role( 'wholesale', 'Wholesale' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Lists every option this plugin could have stored, to clear them.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'perfwhole_' ) . '%' ) );
		foreach ( $names as $name ) {
			delete_option( $name );
		}
		update_option( RoleList::OPTION, array( 'wholesale' ) );

		Display::register();
		CartPricing::register();
		BreakTable::register();
		WC()->initialize_session();
		WC()->initialize_cart();
		WC()->cart->empty_cart();
		$this->dealer = self::factory()->user->create( array( 'role' => 'wholesale' ) );
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		WC()->cart->empty_cart();
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	/**
	 * Regular 100, Wholesale 80, a break at 12 for 72, list price 120.
	 */
	private function product(): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Widget' );
		$product->set_status( 'publish' );
		$product->set_regular_price( '100' );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '80' ) );
		Store::save_breaks(
			$product->get_id(),
			array(
				'wholesale' => array(
					array(
						'qty'   => 12,
						'price' => '72',
					),
				),
			)
		);
		Store::save_list_price( $product->get_id(), '120' );
		return $product;
	}

	public function test_only_the_role_list_is_stored() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads the option names this plugin has stored.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'perfwhole_' ) . '%' ) );
		$this->assertSame( array( RoleList::OPTION ), $names );
	}

	public function test_role_price_is_shown_to_the_dealer() {
		$product = $this->product();
		wp_set_current_user( $this->dealer );
		$this->assertSame( 80.0, (float) wc_get_product( $product->get_id() )->get_price() );
	}

	public function test_break_is_charged_in_the_cart() {
		$product = $this->product();
		wp_set_current_user( $this->dealer );
		WC()->cart->add_to_cart( $product->get_id(), 12 );
		WC()->cart->calculate_totals();
		$lines = array_values( WC()->cart->get_cart() );
		$this->assertSame( 72.0, (float) $lines[0]['data']->get_price() );
	}

	public function test_break_table_and_margin_lines_render() {
		$product = $this->product();
		$roles   = array( 'wholesale' );
		$this->assertStringContainsString( '72.00', BreakTable::render( $product, BreakTable::rows( $product, $roles ) ) );
		$this->assertStringContainsString( 'Suggested retail price', wp_strip_all_tags( BreakTable::margin_lines( $product, $roles ) ) );
	}

	public function test_hidden_prices_show_the_login_line() {
		$product = $this->product();
		Gate::register();
		update_option( Gate::MODE_OPTION, 'logged_in' );
		Storefront::register();
		wp_set_current_user( 0 );
		$this->assertStringContainsString( Gate::default_text( 'login' ), wp_strip_all_tags( wc_get_product( $product->get_id() )->get_price_html() ) );
	}

	public function test_price_check_screen_shows_the_figures() {
		$product = $this->product();
		get_role( 'administrator' )->add_cap( 'manage_woocommerce' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET = array(
			'product'  => (string) $product->get_id(),
			'role'     => 'wholesale',
			'quantity' => '12',
		);
		ob_start();
		PriceCheck::render_body();
		$text = html_entity_decode( wp_strip_all_tags( (string) ob_get_clean() ) );
		$_GET = array();
		get_role( 'administrator' )->remove_cap( 'manage_woocommerce' );

		$this->assertMatchesRegularExpression( '/Result\s*\S*72\.00/', $text );
	}

	public function test_no_licence_or_api_key_code_in_src() {
		$root     = dirname( __DIR__, 2 ) . '/src';
		$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root ) );
		$checked  = 0;
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
				continue;
			}
			++$checked;
			$code = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads our own source.
			$this->assertDoesNotMatchRegularExpression( '/licen|api_key/i', $code, $file->getFilename() );
		}
		$this->assertGreaterThan( 0, $checked );
	}
}
