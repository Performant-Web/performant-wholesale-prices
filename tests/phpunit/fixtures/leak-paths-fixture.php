<?php
/**
 * The fixture for LeakPathsTest: the products, the roles, the users and the price-hiding switch. Loaded by LeakPathsTest only.
 *
 * @package Performant\WholesalePrices
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own rest_api_init.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride -- WordPress's own REST server global.

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Prices\Cache;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Visibility\Api;
use Performant\WholesalePrices\Visibility\Gate;
use Performant\WholesalePrices\Visibility\Schema;
use Performant\WholesalePrices\Visibility\Storefront;
use WC_Product_Attribute;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;

/**
 * Simple product: regular 100, Wholesale 81.37, from 12: 73.19, list price 129.41. Variation: Wholesale 82.53.
 * Wholesale and Contractor are both listed; Contractor has no price here.
 */
trait LeakPathsFixture {

	/**
	 * Simple product.
	 *
	 * @var WC_Product_Simple
	 */
	private $simple;

	/**
	 * Variable product.
	 *
	 * @var WC_Product_Variable
	 */
	private $variable;

	private function build_fixture(): void {
		add_role( 'wholesale', 'Wholesale' );
		add_role( 'contractor', 'Contractor' );
		update_option( RoleList::OPTION, array( 'wholesale', 'contractor' ) );
		Cache::register();
		remove_filter( 'wp_headers', array( Cache::class, 'private_headers' ) );

		$this->simple = new WC_Product_Simple();
		$this->simple->set_name( 'Leakwidget' );
		$this->simple->set_status( 'publish' );
		$this->simple->set_regular_price( '100' );
		$this->simple->save();
		$id = $this->simple->get_id();
		Store::save_prices( $id, array( 'wholesale' => '81.37' ) );
		Store::save_breaks( $id, array( 'wholesale' => array( array( 'qty' => 12, 'price' => '73.19' ) ) ) ); // phpcs:ignore Universal.Arrays.MixedArrayKeyTypes, WordPress.Arrays.ArrayDeclarationSpacing
		Store::save_list_price( $id, '129.41' );

		$this->build_variable();

		WC()->initialize_session();
		WC()->initialize_cart();
		WC()->cart->empty_cart();
		$GLOBALS['wp_rest_server'] = new \WP_REST_Server();
		do_action( 'rest_api_init', $GLOBALS['wp_rest_server'] );
	}

	private function build_variable(): void {
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'a' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$this->variable = new WC_Product_Variable();
		$this->variable->set_name( 'Leakshirt' );
		$this->variable->set_status( 'publish' );
		$this->variable->set_attributes( array( $attribute ) );
		$this->variable->save();
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $this->variable->get_id() );
		$variation->set_attributes( array( 'size' => 'a' ) );
		$variation->set_regular_price( '100' );
		$variation->set_status( 'publish' );
		$variation->save();
		Store::save_prices( $variation->get_id(), array( 'wholesale' => '82.53' ) );
		WC_Product_Variable::sync( $this->variable->get_id() );
	}

	private function remove_fixture(): void {
		wp_set_current_user( 0 );
		WC()->cart->empty_cart();
		delete_option( Gate::MODE_OPTION );
		delete_option( Gate::ROLES_OPTION );
		remove_role( 'wholesale' );
		remove_role( 'contractor' );
	}

	/**
	 * Users who are not entitled: a visitor, a contractor (listed, no price here) and a plain customer.
	 *
	 * @return array<string, int>
	 */
	private function others(): array {
		return array(
			'visitor'    => 0,
			'contractor' => self::factory()->user->create( array( 'role' => 'contractor' ) ),
			'customer'   => self::factory()->user->create( array( 'role' => 'customer' ) ),
		);
	}

	private function dealer(): int {
		$id = self::factory()->user->create( array( 'role' => 'wholesale' ) );
		wp_set_current_user( $id );
		return $id;
	}

	/**
	 * Hide prices from everyone but Wholesale, with the hiding hooks on.
	 */
	private function hide(): void {
		update_option( Gate::MODE_OPTION, 'roles' );
		update_option( Gate::ROLES_OPTION, array( 'wholesale' ) );
		Storefront::register();
		Api::register();
		Schema::register();
	}
}
