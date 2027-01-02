<?php
/**
 * Admin\CategoryFields: the percent per role on a product category (SPEC §7, F5).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Tests;

use Performant\WholesalePrices\Admin\CategoryFields;
use Performant\WholesalePrices\Prices\Rules;
use Performant\WholesalePrices\Roles\RoleList;
use WP_UnitTestCase;

/**
 * Saves through the same method the created and edited hooks call.
 */
class CategoryFieldsTest extends WP_UnitTestCase {

	/**
	 * The category id.
	 *
	 * @var int
	 */
	private $term;

	public function set_up() {
		parent::set_up();
		add_role( 'wholesale', 'Wholesale' );
		update_option( RoleList::OPTION, array( 'wholesale' ) );
		$this->term = (int) wp_insert_term( 'Tools', 'product_cat' )['term_id'];
		$admin      = self::factory()->user->create( array( 'role' => 'administrator' ) );
		get_user_by( 'id', $admin )->add_cap( 'manage_product_terms' );
		wp_set_current_user( $admin );
	}

	public function tear_down() {
		$_POST = array();
		delete_option( RoleList::OPTION );
		delete_option( Rules::OPTION_CATEGORIES );
		delete_transient( 'perfwhole_cat_msgs_' . get_current_user_id() );
		remove_role( 'wholesale' );
		parent::tear_down();
	}

	/**
	 * Post values with a valid nonce and save.
	 *
	 * @param array<string, string> $values Role slug => text.
	 * @param bool                  $nonce  Whether to send a valid nonce.
	 */
	private function post( array $values, bool $nonce = true ): void {
		$_POST = array( 'perfwhole_cat_percent' => $values );
		if ( $nonce ) {
			$_POST['perfwhole_cat_percent_nonce'] = wp_create_nonce( 'perfwhole_cat_percent' );
		}
		CategoryFields::save( $this->term );
	}

	public function test_saves_a_percent(): void {
		$this->post( array( 'wholesale' => '10' ) );
		$this->assertSame( array( 'wholesale' => '10' ), get_term_meta( $this->term, Rules::META_CATEGORY, true ) );
	}

	public function test_blank_removes_it(): void {
		Rules::save_category( $this->term, array( 'wholesale' => '10' ) );
		$this->post( array( 'wholesale' => '' ) );
		$this->assertSame( '', get_term_meta( $this->term, Rules::META_CATEGORY, true ) );
	}

	public function test_bad_values_keep_the_stored_one_and_queue_the_message(): void {
		foreach ( array( '100', 'abc' ) as $bad ) {
			Rules::save_category( $this->term, array( 'wholesale' => '10' ) );
			$this->post( array( 'wholesale' => $bad ) );
			$this->assertSame( array( 'wholesale' => '10' ), Rules::category_percents( $this->term ), $bad );
			set_current_screen( 'edit-product_cat' );
			ob_start();
			CategoryFields::show_messages();
			$html = ob_get_clean();
			$this->assertStringContainsString( 'Wholesale: enter a percent above 0 and below 100, with up to 2 decimals.', $html, $bad );
		}
	}

	public function test_no_nonce_changes_nothing(): void {
		$this->post( array( 'wholesale' => '10' ), false );
		$this->assertSame( array(), Rules::category_percents( $this->term ) );
	}

	public function test_without_the_capability_changes_nothing(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->post( array( 'wholesale' => '10' ) );
		$this->assertSame( array(), Rules::category_percents( $this->term ) );
	}

	public function test_unlisted_role_stays_stored(): void {
		Rules::save_category( $this->term, array( 'retailer' => '7' ) );
		$this->post(
			array(
				'wholesale' => '10',
				'retailer'  => '',
			)
		);
		$this->assertSame(
			array(
				'retailer'  => '7',
				'wholesale' => '10',
			),
			Rules::category_percents( $this->term )
		);
	}

	public function test_no_listed_role_prints_no_field(): void {
		update_option( RoleList::OPTION, array() );
		ob_start();
		CategoryFields::render_add();
		CategoryFields::render_edit( get_term( $this->term, 'product_cat' ) );
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_a_listed_role_prints_a_field(): void {
		ob_start();
		CategoryFields::render_edit( get_term( $this->term, 'product_cat' ) );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Wholesale percent off', $html );
		$this->assertStringContainsString( 'perfwhole_cat_percent[wholesale]', $html );
	}
}
