<?php
/**
 * Storefront\BreakTableBlock: same markup as the automatic table, for the entitled viewer only (SPEC §11).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Storefront\BreakTable;
use Performant\WholesalePrices\Storefront\BreakTableBlock;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Regular 100, Wholesale 80, breaks 12 → 72 and 48 → 65.
 */
class BreakTableBlockTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		add_role( 'contractor', 'Contractor' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		unset( $GLOBALS['product'], $GLOBALS['_wp_current_template_content'] );
		delete_option( RoleList::OPTION );
		delete_option( 'perfwhole_who_sees_prices' );
		remove_role( 'wholesale' );
		remove_role( 'contractor' );
		parent::tear_down();
	}

	private function simple( string $content = '' ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_status( 'publish' );
		$product->set_regular_price( '100' );
		$product->set_description( $content );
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
					array(
						'qty'   => 48,
						'price' => '65',
					),
				),
			)
		);
		return $product;
	}

	private function login( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	private function automatic(): string {
		ob_start();
		BreakTable::print_table();
		return (string) ob_get_clean();
	}

	public function test_block_equals_the_automatic_table_for_wholesale() {
		$product            = $this->simple();
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		$this->login( 'wholesale' );
		$html = BreakTableBlock::render_block();
		$this->assertStringContainsString( 'perfwhole-breaks', $html );
		$this->assertSame( $this->automatic(), $html );
	}

	public function test_block_uses_the_post_id_context() {
		$product = $this->simple();
		$this->login( 'wholesale' );
		$block = (object) array( 'context' => array( 'postId' => $product->get_id() ) );
		$this->assertStringContainsString( 'perfwhole-breaks', BreakTableBlock::render_block( array(), '', $block ) );
	}

	public function test_nothing_for_visitor_other_role_hidden_prices_and_no_product() {
		$product            = $this->simple();
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		$this->assertSame( '', BreakTableBlock::render_block() );
		$this->login( 'contractor' );
		$this->assertSame( '', BreakTableBlock::render_block() );
		$this->login( 'wholesale' );
		add_filter( 'perfwhole_can_see_prices', '__return_false' );
		$this->assertSame( '', BreakTableBlock::render_block() );
		remove_filter( 'perfwhole_can_see_prices', '__return_false' );
		unset( $GLOBALS['product'] );
		$this->assertSame( '', BreakTableBlock::render_block() );
	}

	public function test_automatic_table_skipped_when_the_block_is_in_the_content() {
		$product            = $this->simple( '<!-- wp:performant-wholesale/break-table /-->' );
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		$this->login( 'wholesale' );
		$this->assertSame( '', $this->automatic() );
	}

	public function test_automatic_table_skipped_when_the_template_holds_the_block() {
		$product                                 = $this->simple();
		$GLOBALS['product']                      = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		$GLOBALS['_wp_current_template_content'] = '<!-- wp:performant-wholesale/break-table /-->'; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		$this->login( 'wholesale' );
		$this->assertSame( '', $this->automatic() );
	}

	public function test_automatic_table_prints_without_the_block() {
		$product            = $this->simple();
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		$this->login( 'wholesale' );
		$this->assertStringContainsString( 'perfwhole-breaks', $this->automatic() );
	}

	/**
	 * The quote-only stub defines a class that other tests must not see, so this case runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_block_prints_nothing_for_a_quote_only_product() {
		require_once __DIR__ . '/fixtures/quote-only-stub.php';
		$product = $this->simple();
		\Performant\RequestAQuote\Catalog\QuoteOnly::$ids[] = $product->get_id();
		$this->login( 'wholesale' );
		// Without the quote-only check this product would have a two-row table, so the empty result is the check at work.
		$this->assertSame( '', BreakTable::markup( $product ) );
		$this->assertSame( '', BreakTableBlock::render_block( array(), '', (object) array( 'context' => array( 'postId' => $product->get_id() ) ) ) );
	}
}
