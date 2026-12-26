<?php
/**
 * Structured data, Open Graph tags, the price filter and price sorting (SPEC §8 F13; §9 row 10; L7, L8).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Visibility;

use Performant\WholesalePrices\Prices\Display;
use Performant\WholesalePrices\Roles\RoleList;
use WC_Product;

/**
 * For a viewer the Gate refuses: no offer in the JSON-LD, no price in the Open Graph tags, no price filter,
 * no price sorting. For a dealer: the visitor's price in both, so a dealer's page carries what a visitor's does.
 * Checked against WooCommerce 11.4.1.
 */
final class Schema {

	private const PRICE_BLOCKS = array( 'woocommerce/price-filter', 'woocommerce/product-filter-price' );

	/**
	 * Set while the visitor's offer is being built, so the offer filter does not run inside itself.
	 *
	 * @var bool
	 */
	private static bool $rebuilding = false;

	/**
	 * Hook the dealer callbacks, and the hiding callbacks when the setting hides prices from anyone.
	 */
	public static function register(): void {
		$all    = wp_load_alloptions();
		$hiding = isset( $all[ Gate::MODE_OPTION ] ) && 'everyone' !== Gate::mode();
		if ( $hiding ) {
			add_filter( 'woocommerce_structured_data_product', array( self::class, 'strip_offers' ), 9999 );
			add_filter( 'woocommerce_open_graph_tags', array( self::class, 'open_graph_tags' ), 9999, 2 );
			add_filter( 'widget_display_callback', array( self::class, 'widget' ), 9999, 2 );
			foreach ( self::PRICE_BLOCKS as $block ) {
				add_filter( 'render_block_' . $block, array( self::class, 'block' ), 9999 );
			}
			add_filter( 'woocommerce_catalog_orderby', array( self::class, 'orderby_options' ), 9999 );
			add_filter( 'woocommerce_get_catalog_ordering_args', array( self::class, 'ordering_args' ), 9999, 3 );
			add_filter( 'woocommerce_enable_post_clause_filtering', array( self::class, 'price_clauses' ), 9999 );
		}
		// Registered whatever the role list, so boot reads no option: both return at once for a visitor.
		add_filter( 'woocommerce_structured_data_product_offer', array( self::class, 'visitor_offer' ), 9999, 2 );
		add_filter( 'woocommerce_open_graph_tags', array( self::class, 'visitor_open_graph_tags' ), 9998, 2 );
	}

	/**
	 * No offer, so no price, in the product's JSON-LD for a viewer who may not see prices.
	 *
	 * @param mixed $markup Product markup.
	 * @return mixed
	 */
	public static function strip_offers( $markup ) {
		if ( is_array( $markup ) && ! Gate::can_see_prices() ) {
			unset( $markup['offers'], $markup['potentialAction'] );
		}
		return $markup;
	}

	/**
	 * A dealer's offer is the one a visitor gets: WooCommerce builds it again with the dealer prices off.
	 *
	 * @param mixed $offer   Offer markup.
	 * @param mixed $product Product.
	 * @return mixed
	 */
	public static function visitor_offer( $offer, $product ) {
		if ( self::$rebuilding || ! $product instanceof WC_Product || array() === RoleList::user_roles() || ! function_exists( 'WC' ) || ! WC()->structured_data ) {
			return $offer;
		}
		// Take the finished markup and hand WooCommerce an empty one, which it does not store.
		$visitor = null;
		$capture = static function ( $markup ) use ( &$visitor ) {
			if ( is_array( $markup ) && isset( $markup['offers'][0] ) ) {
				$visitor = $markup['offers'][0];
			}
			return array();
		};

		self::$rebuilding = true;
		add_filter( 'woocommerce_structured_data_product', $capture, 10000 );
		try {
			Display::without_dealer_prices(
				static function () use ( $product ) {
					WC()->structured_data->generate_product_data( $product );
				}
			);
		} finally {
			remove_filter( 'woocommerce_structured_data_product', $capture, 10000 );
			self::$rebuilding = false;
		}
		return is_array( $visitor ) ? $visitor : $offer;
	}

	/**
	 * No price tags in the Open Graph group list for a viewer who may not see prices.
	 *
	 * @param mixed $tags    Ordered tag groups.
	 * @param mixed $context Product or queried object.
	 * @return mixed
	 */
	public static function open_graph_tags( $tags, $context = null ) {
		if ( ! is_array( $tags ) || Gate::can_see_prices() ) {
			return $tags;
		}
		unset( $context );
		$clean = array();
		foreach ( $tags as $group ) {
			if ( is_array( $group ) ) {
				foreach ( array_keys( $group ) as $property ) {
					if ( is_string( $property ) && preg_match( '/^(product|og):(price|sale_price)(:|$)/', $property ) ) {
						unset( $group[ $property ] );
					}
				}
			}
			if ( ! is_array( $group ) || array() !== $group ) {
				$clean[] = $group;
			}
		}
		return $clean;
	}

	/**
	 * A dealer's product tags are the visitor's: the price groups come from a build with the dealer prices off.
	 *
	 * @param mixed $tags    Ordered tag groups.
	 * @param mixed $context Product or queried object.
	 * @return mixed
	 */
	public static function visitor_open_graph_tags( $tags, $context = null ) {
		$class = '\\Automattic\\WooCommerce\\Internal\\StructuredData\\ProductOpenGraphTags';
		if ( ! is_array( $tags ) || ! $context instanceof WC_Product || array() === RoleList::user_roles() || ! class_exists( $class ) ) {
			return $tags;
		}
		$visitor = Display::without_dealer_prices(
			static function () use ( $class, $context ) {
				// @phpstan-ignore-next-line -- WooCommerce's container, loaded when this runs.
				return wc_get_container()->get( $class )->get_tags( $context );
			}
		);
		return is_array( $visitor ) ? $visitor : $tags;
	}

	/**
	 * The classic price filter widget is not shown to a viewer who may not see prices.
	 *
	 * @param mixed $instance Widget instance settings.
	 * @param mixed $widget   Widget.
	 * @return mixed
	 */
	public static function widget( $instance, $widget = null ) {
		if ( is_a( $widget, 'WC_Widget_Price_Filter' ) && ! Gate::can_see_prices() ) {
			return false;
		}
		return $instance;
	}

	/**
	 * The price filter blocks render nothing for a viewer who may not see prices.
	 *
	 * @param mixed $html Block HTML.
	 * @return mixed
	 */
	public static function block( $html ) {
		return Gate::can_see_prices() ? $html : '';
	}

	/**
	 * No price sorting choices for a viewer who may not see prices.
	 *
	 * @param mixed $options Sorting options.
	 * @return mixed
	 */
	public static function orderby_options( $options ) {
		if ( is_array( $options ) && ! Gate::can_see_prices() ) {
			unset( $options['price'], $options['price-desc'] );
		}
		return $options;
	}

	/**
	 * A price sort in the URL falls back to the default order for a viewer who may not see prices.
	 *
	 * @param mixed $args    Ordering args.
	 * @param mixed $orderby Requested orderby.
	 * @param mixed $order   Requested order.
	 * @return mixed
	 */
	public static function ordering_args( $args, $orderby = '', $order = '' ) {
		unset( $order );
		if ( ! is_array( $args ) || 'price' !== $orderby || Gate::can_see_prices() || ! function_exists( 'WC' ) ) {
			return $args;
		}
		// WooCommerce has added the price sort clauses by now; take them off.
		remove_filter( 'posts_clauses', array( WC()->query, 'order_by_price_asc_post_clauses' ) );
		remove_filter( 'posts_clauses', array( WC()->query, 'order_by_price_desc_post_clauses' ) );
		$args['orderby'] = 'menu_order title';
		$args['order']   = 'ASC';
		return $args;
	}

	/**
	 * The min_price and max_price in the URL are ignored for a viewer who may not see prices.
	 *
	 * @param mixed $enabled Whether WooCommerce filters the query by price.
	 * @return mixed
	 */
	public static function price_clauses( $enabled ) {
		return Gate::can_see_prices() ? $enabled : false;
	}
}
