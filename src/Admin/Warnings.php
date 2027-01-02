<?php
/**
 * Editor warnings for prices that will not do what they look like (SPEC §8 F12, F4, F10; §9 row 16).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Admin;

use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Admin_Meta_Boxes;
use WC_Product;
use WC_Product_Variation;

/**
 * Checks a saved product and its variations and queues a message for each problem. It stores nothing and
 * changes no value: every price stays as typed.
 */
final class Warnings {

	/**
	 * Hook the checks after our fields are saved.
	 */
	public static function register(): void {
		add_action( 'woocommerce_process_product_meta', array( self::class, 'after_product_save' ), 99 );
		add_action( 'woocommerce_save_product_variation', array( self::class, 'after_variation_save' ), 99 );
		add_filter( 'site_status_tests', array( self::class, 'site_health_tests' ) );
	}

	/**
	 * Add the two Site Health tests (direct tests).
	 *
	 * @param array $tests Registered tests.
	 * @phpstan-param array<string, mixed> $tests
	 * @return array
	 * @phpstan-return array<string, mixed>
	 */
	public static function site_health_tests( $tests ): array {
		$tests                                       = (array) $tests;
		$tests['direct']['perfwhole_price_warnings'] = array(
			'label' => __( 'Wholesale prices', 'performant-wholesale-prices-for-woocommerce' ),
			'test'  => array( self::class, 'test_price_warnings' ),
		);
		// Currency switchers change the currency through this filter; WooCommerce core attaches nothing.
		if ( has_filter( 'woocommerce_currency' ) ) {
			$tests['direct']['perfwhole_currency'] = array(
				'label' => __( 'Wholesale price currency', 'performant-wholesale-prices-for-woocommerce' ),
				'test'  => array( self::class, 'test_currency' ),
			);
		}
		return $tests;
	}

	/**
	 * Site Health result: products whose prices carry a warning.
	 *
	 * @return array
	 * @phpstan-return array<string, mixed>
	 */
	public static function test_price_warnings(): array {
		$found   = self::products_with_warnings( 20, 500 );
		$result  = self::result( 'perfwhole_price_warnings', 'https://performantweb.com/guides/wholesale-prices/price-warnings/' );
		$result += array( 'description' => '' );
		if ( array() === $found['items'] ) {
			$result['status']      = 'good';
			$result['label']       = __( 'Wholesale prices: no product has a price warning', 'performant-wholesale-prices-for-woocommerce' );
			$result['description'] = '<p>' . esc_html__( 'No product has a wholesale price that does not apply as entered.', 'performant-wholesale-prices-for-woocommerce' ) . '</p>';
			return $result;
		}
		$list = '';
		foreach ( $found['items'] as $item ) {
			$list .= '<li><a href="' . esc_url( admin_url( 'post.php?post=' . $item['id'] . '&action=edit' ) ) . '">' . esc_html( $item['name'] ) . '</a>: ' . esc_html( $item['warning'] ) . '</li>';
		}
		$result['status']       = 'recommended';
		$result['label']        = __( 'Some products have wholesale prices that do not apply as entered', 'performant-wholesale-prices-for-woocommerce' );
		$result['description']  = '<ul>' . $list . '</ul>';
		$result['description'] .= $found['truncated'] ? '<p>' . esc_html__( 'Checked the first 500 products with wholesale prices, by ID.', 'performant-wholesale-prices-for-woocommerce' ) . '</p>' : '';
		return $result;
	}

	/**
	 * Site Health result: a currency switcher is active.
	 *
	 * @return array
	 * @phpstan-return array<string, mixed>
	 */
	public static function test_currency(): array {
		$result = self::result( 'perfwhole_currency', 'https://performantweb.com/guides/wholesale-prices/multi-currency/' );
		/* translators: %s: currency code such as USD */
		$text                  = sprintf( __( 'Role prices, quantity breaks and list prices are amounts in the base currency (%s) and are not converted.', 'performant-wholesale-prices-for-woocommerce' ), self::base_currency() );
		$result['status']      = 'recommended';
		$result['label']       = __( "Role prices are in the store's base currency", 'performant-wholesale-prices-for-woocommerce' );
		$result['description'] = '<p>' . esc_html( $text ) . '</p>';
		return $result;
	}

	/**
	 * The store's own currency code, before any switcher changes it.
	 */
	private static function base_currency(): string {
		$code = (string) get_option( 'woocommerce_currency', 'USD' );
		return '' === $code ? 'USD' : $code;
	}

	/**
	 * The parts of a Site Health result every one of ours shares.
	 *
	 * @param string $test  Test slug.
	 * @param string $learn Learn more URL.
	 * @return array
	 * @phpstan-return array<string, mixed>
	 */
	private static function result( string $test, string $learn ): array {
		return array(
			'badge'   => array(
				'label' => __( 'Wholesale Prices', 'performant-wholesale-prices-for-woocommerce' ),
				'color' => 'blue',
			),
			'actions' => '<p><a href="' . esc_url( $learn ) . '" target="_blank" rel="noopener">' . esc_html__( 'Learn more', 'performant-wholesale-prices-for-woocommerce' ) . '</a></p>',
			'test'    => $test,
		);
	}

	/**
	 * Products with a warning, by ascending ID, in batches of 100.
	 *
	 * @param int $max_found   Stop at this many products with a warning.
	 * @param int $max_checked Stop after this many products checked.
	 * @return array
	 * @phpstan-return array{items: list<array{id: int, name: string, warning: string}>, truncated: bool}
	 */
	private static function products_with_warnings( int $max_found, int $max_checked ): array {
		$items   = array();
		$checked = 0;
		$last    = 0;
		$count   = 0;
		while ( $count < $max_found && $checked < $max_checked ) {
			$ids = self::product_ids_after( $last, min( 100, $max_checked - $checked ) );
			if ( array() === $ids ) {
				return array(
					'items'     => $items,
					'truncated' => false,
				);
			}
			foreach ( $ids as $id ) {
				$last = $id;
				++$checked;
				$product = wc_get_product( $id );
				$list    = $product instanceof WC_Product ? self::for_product( $product ) : array();
				if ( array() !== $list ) {
					$items[] = array(
						'id'      => $id,
						'name'    => $product->get_name(),
						'warning' => $list[0],
					);
					++$count;
					if ( $count >= $max_found ) {
						break;
					}
				}
			}
		}
		return array(
			'items'     => $items,
			'truncated' => $count < $max_found && array() !== self::product_ids_after( $last, 1 ),
		);
	}

	/**
	 * IDs of products that have our price meta (a variation counts as its parent), above an ID.
	 *
	 * @param int $after Last ID seen.
	 * @param int $limit How many.
	 * @return array
	 * @phpstan-return list<int>
	 */
	private static function product_ids_after( int $after, int $limit ): array {
		global $wpdb;
		$keys = array( Store::META_PRICES, Store::META_BREAKS, Store::META_LIST_PRICE );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$sql = $wpdb->prepare(
			"SELECT DISTINCT IF( p.post_parent > 0, p.post_parent, p.ID ) AS pid FROM {$wpdb->postmeta} m
			JOIN {$wpdb->posts} p ON p.ID = m.post_id
			WHERE m.meta_key IN ( %s, %s, %s ) AND p.post_type IN ( 'product', 'product_variation' ) AND p.post_status <> 'trash'
			AND IF( p.post_parent > 0, p.post_parent, p.ID ) > %d ORDER BY pid ASC LIMIT %d",
			$keys[0],
			$keys[1],
			$keys[2],
			$after,
			$limit
		);
		$ids = $wpdb->get_col( $sql );
		// phpcs:enable
		return array_values( array_map( 'intval', $ids ) );
	}

	/**
	 * Queue the warnings for a product that was just saved.
	 *
	 * @param int $post_id Product ID.
	 */
	public static function after_product_save( $post_id ): void {
		$product = wc_get_product( (int) $post_id );
		if ( $product instanceof WC_Product ) {
			self::queue( self::for_product( $product ) );
		}
	}

	/**
	 * Queue the warnings for a variation that was just saved.
	 *
	 * @param int $variation_id Variation ID.
	 */
	public static function after_variation_save( $variation_id ): void {
		$variation = wc_get_product( (int) $variation_id );
		if ( $variation instanceof WC_Product_Variation ) {
			self::queue( self::for_item( $variation ) );
		}
	}

	/**
	 * The warnings for a simple or variable product and each of its variations.
	 *
	 * @param WC_Product $product Product.
	 * @return array
	 * @phpstan-return list<string>
	 */
	public static function for_product( WC_Product $product ): array {
		if ( ! in_array( $product->get_type(), array( 'simple', 'variable' ), true ) ) {
			return array();
		}
		$warnings = self::for_item( $product );
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child instanceof WC_Product_Variation ) {
					$warnings = array_merge( $warnings, self::for_item( $child ) );
				}
			}
		}
		return $warnings;
	}

	/**
	 * The warnings for one product or variation, for every listed role.
	 *
	 * @param WC_Product $item Product or variation.
	 * @return array
	 * @phpstan-return list<string>
	 */
	public static function for_item( WC_Product $item ): array {
		$roles = RoleList::listed();
		if ( array() === $roles ) {
			return array();
		}
		$ids = array( $item->get_id() );
		if ( $item->get_parent_id() > 0 ) {
			$ids[] = $item->get_parent_id();
		}
		$label = self::label( $item );
		// @phpstan-ignore-next-line -- The stub lacks WooCommerce's context argument.
		$regular  = (string) $item->get_regular_price( 'edit' );
		$list     = self::first_list_price( $ids );
		$rules    = function_exists( 'perfqr_get_rules' ) ? perfqr_get_rules( $item ) : null;
		$names    = wp_roles()->get_names();
		$warnings = array();
		foreach ( $roles as $role ) {
			$name  = translate_user_role( $names[ $role ] ?? $role );
			$price = self::first_price( $ids, $role );
			$rows  = self::first_breaks( $ids, $role );
			if ( '' !== $price && '' !== $regular && (float) $price > (float) $regular ) {
				/* translators: 1: role name, 2: product name */
				$warnings[] = sprintf( __( "%1\$s price on %2\$s is above the regular price, so %1\$s customers pay the store's price.", 'performant-wholesale-prices-for-woocommerce' ), $name, $label );
			}
			array_push( $warnings, ...self::break_warnings( $rows, $price, $name, $label, $rules ) );
			if ( '' === $price ) {
				array_push( $warnings, ...BreakWarnings::for_role( $item, $role, $name, $rows ) );
			}
			if ( '' !== $price && null !== $list && (float) $list <= (float) $price ) {
				/* translators: 1: product name, 2: role name */
				$warnings[] = sprintf( __( 'List price on %1$s is not above the %2$s price, so dealers see no margin.', 'performant-wholesale-prices-for-woocommerce' ), $label, $name );
			}
		}
		return $warnings;
	}

	/**
	 * Warnings for one role's break rows.
	 *
	 * @param array  $rows  Rows, sorted by quantity.
	 * @phpstan-param list<array{qty: int, price: string}> $rows
	 * @param string $price Role price, or ''.
	 * @param string $name  Role display name.
	 * @param string $label Item name.
	 * @param mixed  $rules Quantity Rules result, or null.
	 * @return array
	 * @phpstan-return list<string>
	 */
	private static function break_warnings( array $rows, string $price, string $name, string $label, $rules ): array {
		$warnings = array();
		$before   = '' === $price ? null : (float) $price;
		foreach ( $rows as $row ) {
			$qty = (int) $row['qty'];
			if ( null !== $before && (float) $row['price'] >= $before ) {
				/* translators: 1: role name, 2: quantity, 3: product name */
				$warnings[] = sprintf( __( '%1$s quantity break from %2$d on %3$s is not below the price before it, so it changes nothing.', 'performant-wholesale-prices-for-woocommerce' ), $name, $qty, $label );
			}
			$before = null === $before ? (float) $row['price'] : min( $before, (float) $row['price'] );
			$rule   = self::disallowed_by( $qty, $rules );
			if ( '' !== $rule ) {
				/* translators: 1: role name, 2: quantity, 3: product name, 4: the rule, such as "step 10" */
				$warnings[] = sprintf( __( '%1$s quantity break from %2$d on %3$s cannot be bought: Quantity Rules allows %4$s.', 'performant-wholesale-prices-for-woocommerce' ), $name, $qty, $label, $rule );
			}
		}
		return $warnings;
	}

	/**
	 * The Quantity Rules rule that stops a quantity being bought, or '' when none does.
	 *
	 * @param int   $qty   Break quantity.
	 * @param mixed $rules Result of perfqr_get_rules(), or null.
	 */
	private static function disallowed_by( int $qty, $rules ): string {
		if ( ! is_array( $rules ) ) {
			return '';
		}
		$min  = (int) ( $rules['min'] ?? 0 );
		$max  = (int) ( $rules['max'] ?? 0 );
		$step = (int) ( $rules['step'] ?? 0 );
		if ( $min > 0 && $qty < $min ) {
			/* translators: %d: minimum quantity */
			return sprintf( __( 'a minimum of %d', 'performant-wholesale-prices-for-woocommerce' ), $min );
		}
		if ( $max > 0 && $qty > $max ) {
			/* translators: %d: maximum quantity */
			return sprintf( __( 'a maximum of %d', 'performant-wholesale-prices-for-woocommerce' ), $max );
		}
		if ( $step > 1 && 0 !== $qty % $step ) {
			/* translators: %d: step */
			return sprintf( __( 'multiples of %d', 'performant-wholesale-prices-for-woocommerce' ), $step );
		}
		return '';
	}

	/**
	 * The item's name; a variation adds its attributes.
	 *
	 * @param WC_Product $item Product or variation.
	 */
	private static function label( WC_Product $item ): string {
		if ( $item instanceof WC_Product_Variation ) {
			$parent = wc_get_product( $item->get_parent_id() );
			$name   = $parent instanceof WC_Product ? $parent->get_name() : $item->get_name();
			$attrs  = wc_get_formatted_variation( $item, true );
			return '' === $attrs ? $name : $name . ' (' . $attrs . ')';
		}
		return $item->get_name();
	}

	/**
	 * The role price from the item, else its parent.
	 *
	 * @param array  $ids  Item ID, then parent ID.
	 * @phpstan-param list<int> $ids
	 * @param string $role Role slug.
	 */
	private static function first_price( array $ids, string $role ): string {
		foreach ( $ids as $id ) {
			$price = Store::prices( $id )[ $role ] ?? '';
			if ( '' !== $price ) {
				return (string) $price;
			}
		}
		return '';
	}

	/**
	 * The break rows from the item, else its parent.
	 *
	 * @param array  $ids  Item ID, then parent ID.
	 * @phpstan-param list<int> $ids
	 * @param string $role Role slug.
	 * @return array
	 * @phpstan-return list<array{qty: int, price: string}>
	 */
	private static function first_breaks( array $ids, string $role ): array {
		foreach ( $ids as $id ) {
			$rows = Store::breaks( $id )[ $role ] ?? array();
			if ( array() !== $rows ) {
				return $rows;
			}
		}
		return array();
	}

	/**
	 * The list price from the item, else its parent.
	 *
	 * @param array $ids Item ID, then parent ID.
	 * @phpstan-param list<int> $ids
	 */
	private static function first_list_price( array $ids ): ?string {
		foreach ( $ids as $id ) {
			$list = Store::list_price( $id );
			if ( null !== $list ) {
				return $list;
			}
		}
		return null;
	}

	/**
	 * Show each warning the way the rejection messages are shown.
	 *
	 * @param array $warnings Messages.
	 * @phpstan-param list<string> $warnings
	 */
	private static function queue( array $warnings ): void {
		foreach ( $warnings as $warning ) {
			WC_Admin_Meta_Boxes::add_error( $warning );
		}
	}
}
