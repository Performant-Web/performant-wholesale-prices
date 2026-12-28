<?php
/**
 * The Price check screen's figures against WooCommerce's own price API (issue #145, QUALITY §9.2).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Admin\PriceCheck;
use Performant\WholesalePrices\Prices\CartPricing;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Product;
use WC_Product_Simple;
use WC_Tax;
use WP_UnitTestCase;

/**
 * Each figure the screen prints is compared with WooCommerce: the store and sale prices with the product's own
 * getters, and the dealer's result and displayed price with the cart, which is the price the storefront charges.
 */
class PriceCheckAccuracyTest extends WP_UnitTestCase {

	/**
	 * The administrator who reads the screen.
	 *
	 * @var int
	 */
	private int $admin = 0;

	/**
	 * The dealer whose cart price is the reference.
	 *
	 * @var int
	 */
	private int $dealer = 0;

	/**
	 * Tax rate ids to remove after each test.
	 *
	 * @var int[]
	 */
	private array $rate_ids = array();

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		get_role( 'administrator' )->add_cap( 'manage_woocommerce' );
		$this->admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->dealer = self::factory()->user->create( array( 'role' => 'wholesale' ) );
		wp_set_current_user( $this->admin );
		CartPricing::register();
		WC()->initialize_session();
		WC()->initialize_cart();
		WC()->cart->empty_cart();
	}

	public function tear_down() {
		$_GET = array();
		wp_set_current_user( 0 );
		WC()->cart->empty_cart();
		foreach ( $this->rate_ids as $id ) {
			WC_Tax::_delete_tax_rate( $id );
		}
		delete_option( 'woocommerce_calc_taxes' );
		delete_option( 'woocommerce_default_country' );
		delete_option( 'woocommerce_tax_based_on' );
		delete_option( 'woocommerce_prices_include_tax' );
		delete_option( 'woocommerce_tax_display_shop' );
		delete_option( RoleList::OPTION );
		get_role( 'administrator' )->remove_cap( 'manage_woocommerce' );
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	/**
	 * A published simple product with a dealer price of 80 and a break of 72 from 12. An empty sale is no sale.
	 *
	 * @param string $regular Regular price.
	 * @param string $sale    Sale price, or '' for none.
	 */
	private function product( string $regular, string $sale ): int {
		$product = new WC_Product_Simple();
		$product->set_name( 'Widget' );
		$product->set_status( 'publish' );
		$product->set_regular_price( $regular );
		$product->set_sale_price( $sale );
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
		return $product->get_id();
	}

	/**
	 * Prices entered without tax and shown with a 10 % rate (GB), as a store that charges VAT on top.
	 */
	private function show_tax_inclusive(): void {
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_default_country', 'GB' );
		update_option( 'woocommerce_tax_based_on', 'base' );
		update_option( 'woocommerce_prices_include_tax', 'no' );
		update_option( 'woocommerce_tax_display_shop', 'incl' );
		$this->rate_ids[] = WC_Tax::_insert_tax_rate(
			array(
				'tax_rate_country'  => 'GB',
				'tax_rate_state'    => '',
				'tax_rate'          => '10.0000',
				'tax_rate_name'     => 'VAT',
				'tax_rate_priority' => 1,
				'tax_rate_compound' => 0,
				'tax_rate_shipping' => 1,
				'tax_rate_order'    => 1,
				'tax_rate_class'    => '',
			)
		);
	}

	/**
	 * The screen's rows as label => text, read from the rendered table.
	 *
	 * @param int $product_id Product.
	 * @param int $qty        Quantity.
	 * @return array<string, string>
	 */
	private function figures( int $product_id, int $qty ): array {
		$_GET = array(
			'product'  => (string) $product_id,
			'role'     => 'wholesale',
			'quantity' => (string) $qty,
		);
		ob_start();
		PriceCheck::render_body();
		$html = (string) ob_get_clean();
		preg_match_all( '#<tr><th scope="row">(.*?)</th><td>(.*?)</td></tr>#s', $html, $rows, PREG_SET_ORDER );
		$out = array();
		foreach ( $rows as $row ) {
			$out[ self::plain( $row[1] ) ] = self::plain( $row[2] );
		}
		return $out;
	}

	/**
	 * The unit price the cart charges this dealer at the quantity, and the price WooCommerce displays for it.
	 *
	 * @param int $product_id Product.
	 * @param int $qty        Quantity.
	 * @return array{unit: float, shown: float}
	 */
	private function cart_price( int $product_id, int $qty ): array {
		wp_set_current_user( $this->dealer );
		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $product_id, $qty );
		WC()->cart->calculate_totals();
		$items = array_values( WC()->cart->get_cart() );
		$item  = $items[0];
		$unit  = (float) $item['data']->get_price();
		$shown = (float) wc_get_price_to_display( $item['data'], array( 'price' => $unit ) );
		wp_set_current_user( $this->admin );
		return array(
			'unit'  => $unit,
			'shown' => $shown,
		);
	}

	/**
	 * Compare every figure the screen prints with WooCommerce's getters and the cart at the quantity.
	 *
	 * @param int $product_id Product.
	 * @param int $qty        Quantity.
	 */
	private function assert_screen_matches_woocommerce( int $product_id, int $qty ): void {
		$product = wc_get_product( $product_id );
		$this->assertInstanceOf( WC_Product::class, $product );
		$figures = $this->figures( $product_id, $qty );
		$cart    = $this->cart_price( $product_id, $qty );

		$store = self::money( (float) $product->get_price( 'edit' ) );
		if ( $product->is_on_sale( 'edit' ) ) {
			$store .= ' (regular ' . self::money( (float) $product->get_regular_price( 'edit' ) )
				. ', sale ' . self::money( (float) $product->get_sale_price( 'edit' ) ) . ')';
		}
		$this->assertSame( $store, $figures['Store price'], "Store price at quantity {$qty}" );
		$this->assertSame( self::money( 80.0 ), $figures['Role price'], "Role price at quantity {$qty}" );
		$break = $qty >= 12 ? self::money( 72.0 ) . ' (from 12)' : '—';
		$this->assertSame( $break, $figures['Break'], "Break at quantity {$qty}" );
		$this->assertSame( self::money( $cart['unit'] ), $figures['Result'], "Result against the cart at quantity {$qty}" );

		$label = 'incl' === get_option( 'woocommerce_tax_display_shop', 'excl' )
			? 'Displayed price (including tax)'
			: 'Displayed price (excluding tax)';
		$this->assertSame( self::money( $cart['shown'] ), $figures[ $label ], "{$label} at quantity {$qty}" );
	}

	/**
	 * Plain text of a fragment of HTML, with entities decoded.
	 *
	 * @param string $html HTML.
	 */
	private static function plain( string $html ): string {
		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES ) );
	}

	/**
	 * A price as the screen prints it: WooCommerce's own formatting, as plain text.
	 *
	 * @param float $amount Amount.
	 */
	private static function money( float $amount ): string {
		return self::plain( wc_price( $amount ) );
	}

	public function test_product_with_a_sale_matches_woocommerce_at_one_and_at_the_break() {
		$id = $this->product( '100', '85' );
		$this->assert_screen_matches_woocommerce( $id, 1 );
		$this->assert_screen_matches_woocommerce( $id, 12 );
	}

	public function test_product_without_a_sale_matches_woocommerce() {
		$id = $this->product( '100', '' );
		$this->assert_screen_matches_woocommerce( $id, 1 );
		$this->assert_screen_matches_woocommerce( $id, 12 );
	}

	public function test_tax_inclusive_store_matches_woocommerce_and_shows_the_taxed_price() {
		$this->show_tax_inclusive();
		WC()->customer->set_billing_country( 'GB' );
		WC()->customer->set_shipping_country( 'GB' );
		$id = $this->product( '100', '85' );
		$this->assert_screen_matches_woocommerce( $id, 12 );
		$this->assertSame( self::money( 79.2 ), $this->figures( $id, 12 )['Displayed price (including tax)'] );
	}
}
