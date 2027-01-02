<?php
/**
 * Prices\Rules and the resolver's category and global percent steps: the second F5 table (SPEC §7, F5).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Admin\PriceCheckText;
use Performant\WholesalePrices\Prices\Resolver;
use Performant\WholesalePrices\Prices\Rules;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Tests\Fixtures\Bundle_Product_Stub;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Regular 100, sale 85, Wholesale global 5%, "Tools" Wholesale 10%, Wholesale break "from 12: 72".
 */
class PercentRulesTest extends WP_UnitTestCase {

	/**
	 * The "Tools" product_cat term id.
	 *
	 * @var int
	 */
	private $tools;

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		add_role( 'contractor', 'Contractor' );
		add_role( 'retailer', 'Retailer' );
		update_option( RoleList::OPTION, array( 'wholesale', 'contractor' ) );
		$this->tools = (int) wp_insert_term( 'Tools', 'product_cat' )['term_id'];
		Rules::save_global( array( 'wholesale' => '5' ) );
		Rules::save_category( $this->tools, array( 'wholesale' => '10' ) );
	}

	public function tear_down() {
		remove_all_filters( 'perfwhole_percent_price_rounded' );
		delete_option( Rules::OPTION_GLOBAL );
		delete_option( Rules::OPTION_CATEGORIES );
		delete_option( RoleList::OPTION );
		update_option( 'woocommerce_price_decimal_sep', '.' );
		remove_role( 'retailer' );
		remove_role( 'contractor' );
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	/**
	 * A simple product on sale, with the break and the given categories.
	 *
	 * @param int[]  $categories Category ids.
	 * @param string $sale       Sale price.
	 */
	private function product( array $categories, string $sale = '85' ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_regular_price( '100' );
		$product->set_sale_price( $sale );
		$product->set_category_ids( $categories );
		$product->save();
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
		return $product;
	}

	private function user( string ...$roles ): int {
		$user = self::factory()->user->create( array( 'role' => $roles[0] ) );
		foreach ( array_slice( $roles, 1 ) as $role ) {
			get_userdata( $user )->add_role( $role );
		}
		return $user;
	}

	private static function price( $product, int $user, int $quantity = 1 ): string {
		return (string) perfwhole_get_price( $product, $user, $quantity )['price'];
	}

	public function test_f5_second_table() {
		$wholesale = $this->user( 'wholesale' );
		$in_tools  = $this->product( array( $this->tools ) );
		$this->assertSame( '76.50', self::price( $in_tools, $wholesale ), '10% off 85, category beats global' );
		$this->assertSame( '72', self::price( $in_tools, $wholesale, 12 ), 'the break replaces the percent' );
		$this->assertSame( '80.75', self::price( $this->product( array() ), $wholesale ), '5% off 85, global' );

		$with_role = $this->product( array( $this->tools ) );
		Store::save_prices( $with_role->get_id(), array( 'wholesale' => '80' ) );
		$this->assertSame( '80', self::price( $with_role, $wholesale ), 'a role price beats a category percent' );

		$this->assertSame( '63.00', self::price( $this->product( array( $this->tools ), '70' ), $wholesale ), '10% off 70' );
		$this->assertSame( '85', self::price( $in_tools, 0 ), 'a visitor pays the store price' );
	}

	public function test_steps_name_the_category_and_skip_the_global() {
		$steps = perfwhole_get_price( $this->product( array( $this->tools ) ), $this->user( 'wholesale' ) )['steps'];
		$rules = array_column( $steps, 'applied', 'rule' );
		$this->assertTrue( $rules['category'] );
		$this->assertFalse( $rules['global'] );
		$category = current( wp_list_filter( $steps, array( 'rule' => 'category' ) ) );
		$this->assertSame( $this->tools, $category['term_id'] );
		$this->assertSame( 'category', Resolver::resolve( $this->product( array( $this->tools ) ), array( 'wholesale' ) )->source );
		$this->assertSame( 'global', Resolver::resolve( $this->product( array() ), array( 'wholesale' ) )->source );
	}

	public function test_price_check_texts() {
		$steps = perfwhole_get_price( $this->product( array( $this->tools ) ), $this->user( 'wholesale' ) )['steps'];
		$texts = array_map( array( PriceCheckText::class, 'step_text' ), $steps );
		$this->assertContains( esc_html( 'wholesale: Category "Tools": 10% off, ' . wp_strip_all_tags( wc_price( 76.5 ) ) ), $texts );
		$this->assertContains( esc_html( 'wholesale: Every product: 5% off, ' . wp_strip_all_tags( wc_price( 80.75 ) ) . ' (not applied: a role price or category percent comes first)' ), $texts );
	}

	public function test_parse_percent() {
		$this->assertSame( '5', Rules::parse_percent( '5' ) );
		$this->assertSame( '12.5', Rules::parse_percent( ' 12.5 ' ) );
		$this->assertSame( '', Rules::parse_percent( '' ) );
		foreach ( array( '0', '100', '-1', 'abc', '1.234', '12,5' ) as $bad ) {
			$error = Rules::parse_percent( $bad );
			$this->assertWPError( $error, $bad );
			$this->assertSame( 'perfwhole_percent_invalid', $error->get_error_code() );
		}
		update_option( 'woocommerce_price_decimal_sep', ',' );
		$this->assertSame( '12.5', Rules::parse_percent( '12,5' ) );
	}

	public function test_parent_category_applies_to_a_child_category_product() {
		delete_option( Rules::OPTION_GLOBAL );
		$drills = (int) wp_insert_term( 'Drills', 'product_cat', array( 'parent' => $this->tools ) )['term_id'];
		$this->assertSame( '76.50', self::price( $this->product( array( $drills ) ), $this->user( 'wholesale' ) ) );
	}

	public function test_of_two_categories_the_lower_price_wins() {
		$sale = (int) wp_insert_term( 'Sale', 'product_cat' )['term_id'];
		Rules::save_category( $sale, array( 'wholesale' => '20' ) );
		$this->assertSame( '68.00', self::price( $this->product( array( $this->tools, $sale ) ), $this->user( 'wholesale' ) ) );
	}

	public function test_of_two_dealer_roles_the_lower_result_wins() {
		Rules::save_global( array( 'contractor' => '20' ) );
		$this->assertSame( '68.00', self::price( $this->product( array( $this->tools ) ), $this->user( 'wholesale', 'contractor' ) ) );
	}

	public function test_an_unlisted_role_percent_is_kept_and_not_applied() {
		Rules::save_global( array( 'retailer' => '50' ) );
		$this->assertSame( '50', Rules::global_percents()['retailer'] );
		$this->assertSame( '85', self::price( $this->product( array( $this->tools ) ), $this->user( 'retailer' ) ) );
	}

	public function test_a_variation_uses_its_parent_categories() {
		delete_option( Rules::OPTION_GLOBAL );
		$parent = new WC_Product_Variable();
		$parent->set_category_ids( array( $this->tools ) );
		$parent->save();
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '50' );
		$variation->save();
		$this->assertSame( '45.00', self::price( $variation, $this->user( 'wholesale' ) ) );
	}

	public function test_a_role_price_above_the_store_price_falls_to_the_category() {
		$product = $this->product( array( $this->tools ) );
		Store::save_prices( $product->get_id(), array( 'wholesale' => '120' ) );
		$result = perfwhole_get_price( $product, $this->user( 'wholesale' ) );
		$this->assertSame( '76.50', $result['price'] );
		$this->assertContains( 'role-ignored', array_column( $result['steps'], 'rule' ) );
	}

	public function test_rounding_filter() {
		add_filter( 'perfwhole_percent_price_rounded', static fn() => '76' );
		$this->assertSame( '76', self::price( $this->product( array( $this->tools ) ), $this->user( 'wholesale' ) ) );
	}

	public function test_a_bundle_gets_the_store_price() {
		require_once __DIR__ . '/fixtures/bundle-product-stub.php';
		$bundle = new Bundle_Product_Stub();
		$bundle->set_regular_price( '85' );
		$bundle->set_price( '85' );
		$bundle->set_category_ids( array( $this->tools ) );
		$this->assertSame( '85', Resolver::resolve( $bundle, array( 'wholesale' ) )->price );
	}

	/**
	 * The quote-only stub defines a class that other tests must not see, so this case runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_quote_only_product_gets_the_store_price() {
		require_once __DIR__ . '/fixtures/quote-only-stub.php';
		$product = $this->product( array( $this->tools ) );
		\Performant\RequestAQuote\Catalog\QuoteOnly::$ids[] = $product->get_id();
		$this->assertSame( '85', Resolver::resolve( $product, array( 'wholesale' ) )->price );
	}

	public function test_store_prices_are_unchanged() {
		$product = $this->product( array( $this->tools ) );
		self::price( $product, $this->user( 'wholesale' ) );
		$this->assertSame( '85', get_post_meta( $product->get_id(), '_price', true ) );
		$this->assertSame( '100', get_post_meta( $product->get_id(), '_regular_price', true ) );
		$this->assertSame( '85', get_post_meta( $product->get_id(), '_sale_price', true ) );
	}
}
