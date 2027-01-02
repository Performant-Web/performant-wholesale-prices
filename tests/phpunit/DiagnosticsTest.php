<?php
/**
 * Copy diagnostics in Site Health → Info and on the settings screen (SPEC §8 F12, criterion 6).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Admin\Settings;
use Performant\WholesalePrices\Lifecycle;
use Performant\WholesalePrices\Prices\Rules;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Visibility\Gate;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Covers that the diagnostics hold versions, settings and counts, and never a product, customer or price.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		update_option( Gate::MODE_OPTION, 'logged_in' );
		update_option( Gate::LOGIN_OPTION, 'Members only' );
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		remove_role( 'wholesale' );
		delete_option( RoleList::OPTION );
		delete_option( Gate::MODE_OPTION );
		delete_option( Gate::LOGIN_OPTION );
		delete_option( Rules::OPTION_GLOBAL );
		delete_option( Rules::OPTION_CATEGORIES );
		$_POST = array();
		parent::tear_down();
	}

	/**
	 * A product named "Secret Widget" with a role price of 77.31 and a regular price of 193.57.
	 *
	 * These prices cannot appear in a version string, so finding one in the text is a real leak.
	 *
	 * @return int Product id.
	 */
	private function priced_product(): int {
		$product = new WC_Product_Simple();
		$product->set_name( 'Secret Widget' );
		$product->set_status( 'publish' );
		$product->set_regular_price( '193.57' );
		$product->save();
		Store::save_prices( $product->get_id(), array( 'wholesale' => '77.31' ) );
		return $product->get_id();
	}

	/**
	 * The text the Site Health section gives for the diagnostics.
	 *
	 * @return string
	 */
	private function site_health_text(): string {
		$info = Lifecycle::site_health( array() );
		return $info[ Lifecycle::SECTION ]['fields'][ Lifecycle::SECTION ]['value'];
	}

	/**
	 * Whether a line of the text names the product: as a value ("Label: 12"), a reference ("#12") or a link ("post=12").
	 *
	 * Checked line by line, because version strings can contain the ID's digits.
	 *
	 * @param string $text       The diagnostics text.
	 * @param int    $product_id Product id.
	 * @return bool
	 */
	private function names_product( string $text, int $product_id ): bool {
		foreach ( explode( "\n", $text ) as $line ) {
			if ( str_ends_with( $line, ': ' . $product_id ) || str_contains( $line, '#' . $product_id ) || str_contains( $line, 'post=' . $product_id ) ) {
				return true;
			}
		}
		return false;
	}

	public function test_site_health_section_holds_versions_settings_and_counts_but_no_product_or_price() {
		$product_id = $this->priced_product();
		$text       = $this->site_health_text();

		foreach ( array( 'WordPress', 'PHP', 'Plugin version', 'Show prices to: logged_in', 'Dealer roles: wholesale', 'Products with role prices: 1', 'Allow coupons for dealer roles: yes', 'Login text set: yes' ) as $needle ) {
			$this->assertStringContainsString( $needle, $text );
		}
		foreach ( array( 'Secret Widget', '77.31', '193.57', 'Members only', get_option( 'admin_email' ) ) as $secret ) {
			$this->assertStringNotContainsString( (string) $secret, $text );
		}
		$this->assertFalse( $this->names_product( $text, $product_id ), 'A line of the diagnostics names the product by its ID.' );
	}

	public function test_settings_textarea_holds_the_same_text_as_site_health() {
		get_role( 'administrator' )->add_cap( 'manage_woocommerce' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		ob_start();
		Settings::render();
		$html = ob_get_clean();

		get_role( 'administrator' )->remove_cap( 'manage_woocommerce' );
		$this->assertStringContainsString( 'Copy diagnostics', $html );
		$this->assertStringContainsString( esc_textarea( $this->site_health_text() ), $html );
	}

	public function test_a_user_without_manage_woocommerce_cannot_reach_the_diagnostics() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		ob_start();
		Settings::render();
		$html = ob_get_clean();

		$this->assertSame( '', $html );
	}

	public function test_percent_rules_are_counted_without_a_percent_or_a_category_name() {
		add_role( 'retailer', 'Retailer' );
		update_option( RoleList::OPTION, array( 'wholesale', 'retailer' ) );
		Rules::save_global(
			array(
				'wholesale' => '12.34',
				'retailer'  => '5.67',
			)
		);
		foreach ( array( 'Secret Fasteners', 'Secret Hinges', 'Secret Bolts' ) as $name ) {
			$term = self::factory()->term->create(
				array(
					'taxonomy' => 'product_cat',
					'name'     => $name,
				)
			);
			Rules::save_category( $term, array( 'wholesale' => '43.21' ) );
		}

		$text = $this->site_health_text();
		remove_role( 'retailer' );

		$this->assertStringContainsString( 'Percent for every product: set for 2 roles', $text );
		$this->assertStringContainsString( 'Categories with a percent: 3', $text );
		foreach ( array( '12.34', '5.67', '43.21', 'Secret' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $text );
		}
	}

	public function test_no_percent_rules_count_as_zero() {
		$text = $this->site_health_text();

		$this->assertStringContainsString( 'Percent for every product: set for 0 roles', $text );
		$this->assertStringContainsString( 'Categories with a percent: 0', $text );
	}
}
