<?php
/**
 * Writes the role prices and quantity breaks of the catalogue as CSV rows (SPEC §7, §9).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Transfer;

use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WP_Query;

/**
 * One row per item and listed dealer role, items by ID ascending. Simple products, variable products
 * (their own amount) and variations only. It reads 200 IDs at a time and writes as it goes.
 */
final class Exporter {

	private const PAGE = 200;

	/**
	 * Write the header and every row.
	 *
	 * @param resource $handle Open stream.
	 * @return int Rows written, not counting the header.
	 */
	public static function write( $handle ): int {
		$roles = RoleList::listed();
		Csv::write_header( $handle );
		$count = 0;
		$page  = 1;
		do {
			$ids  = self::page_of_ids( $page++ );
			$full = count( $ids ) === self::PAGE;
			foreach ( $ids as $id ) {
				$count += self::write_item( $handle, $id, $roles );
			}
		} while ( $full );
		return $count;
	}

	/**
	 * One page of product and variation IDs.
	 *
	 * @param int $page Page number, from 1.
	 * @return int[]
	 */
	private static function page_of_ids( int $page ): array {
		$query = new WP_Query(
			array(
				'post_type'              => array( 'product', 'product_variation' ),
				'post_status'            => array_values( array_diff( get_post_stati(), array( 'trash', 'auto-draft' ) ) ),
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'posts_per_page'         => self::PAGE,
				'paged'                  => $page,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);
		return array_map( 'intval', (array) $query->posts ); // @phpstan-ignore argument.type
	}

	/**
	 * Write the rows of one item.
	 *
	 * @param resource $handle Open stream.
	 * @param int      $id     Product or variation ID.
	 * @param string[] $roles  Listed roles.
	 * @return int Rows written.
	 */
	private static function write_item( $handle, int $id, array $roles ): int {
		$product = wc_get_product( $id );
		if ( ! $product || ! in_array( $product->get_type(), array( 'simple', 'variable', 'variation' ), true ) ) {
			return 0;
		}
		$prices = Store::prices( $id );
		$breaks = Store::breaks( $id );
		foreach ( $roles as $role ) {
			Csv::write_row(
				$handle,
				array(
					$id,
					$product->get_parent_id(),
					Csv::escape_text( (string) $product->get_sku() ),
					Csv::escape_text( (string) $product->get_name() ),
					$role,
					isset( $prices[ $role ] ) ? (string) $prices[ $role ] : '',
					isset( $breaks[ $role ] ) ? Csv::format_breaks( $breaks[ $role ] ) : '',
				)
			);
		}
		return count( $roles );
	}
}
