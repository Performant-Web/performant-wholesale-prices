<?php
/**
 * Copy diagnostics: versions, settings and counts for a support request, never a product, customer or price
 * (SPEC §8 F12, CORE C8).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices;

use Performant\WholesalePrices\Coupons\DealerSwitch;
use Performant\WholesalePrices\Prices\Rules;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Visibility\Gate;

/**
 * Builds the diagnostics text for Site Health → Info and the settings screen. Built only when one of those renders;
 * the counts cost three queries.
 */
final class Lifecycle {

	public const SECTION = 'perfwhole_diagnostics';

	/**
	 * Add the section to Site Health → Info. Call only in the admin.
	 */
	public static function register(): void {
		add_filter( 'debug_information', array( self::class, 'site_health' ) );
	}

	/**
	 * Add the diagnostics to WordPress's own "Copy site info" block.
	 *
	 * @param array<string, mixed> $info Site Health sections.
	 * @return array<string, mixed>
	 */
	public static function site_health( array $info ): array {
		$info[ self::SECTION ] = array(
			'label'  => __( 'Performant Wholesale Prices', 'performant-wholesale-prices-for-woocommerce' ),
			'fields' => array(
				self::SECTION => array(
					'label' => __( 'Diagnostics', 'performant-wholesale-prices-for-woocommerce' ),
					'value' => self::text(),
					'debug' => self::text(),
				),
			),
		);
		return $info;
	}

	/**
	 * The plain text a support request needs: one "Label: value" line per setting.
	 *
	 * @return string
	 */
	public static function text(): string {
		$lines = array( __( 'Performant Wholesale Prices diagnostics', 'performant-wholesale-prices-for-woocommerce' ) );
		foreach ( self::pairs() as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Every line of the diagnostics, label => value.
	 *
	 * @return array<string, string>
	 */
	private static function pairs(): array {
		return array_merge( self::versions(), self::settings(), self::counts(), self::environment() );
	}

	/**
	 * Versions of the plugin, the platform and the active theme and plugins.
	 *
	 * @return array<string, string>
	 */
	private static function versions(): array {
		global $wpdb;
		$theme = wp_get_theme();
		return array(
			__( 'Plugin version', 'performant-wholesale-prices-for-woocommerce' )  => PERFWHOLE_VERSION,
			__( 'WordPress', 'performant-wholesale-prices-for-woocommerce' )       => get_bloginfo( 'version' ),
			__( 'PHP', 'performant-wholesale-prices-for-woocommerce' )             => PHP_VERSION,
			__( 'Database', 'performant-wholesale-prices-for-woocommerce' )        => (string) $wpdb->db_server_info(),
			__( 'Web server', 'performant-wholesale-prices-for-woocommerce' )      => self::server_software(),
			__( 'WooCommerce', 'performant-wholesale-prices-for-woocommerce' )     => (string) ( Requirements::wc_version() ?? __( 'not active', 'performant-wholesale-prices-for-woocommerce' ) ),
			__( 'Theme', 'performant-wholesale-prices-for-woocommerce' )           => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			__( 'Active plugins', 'performant-wholesale-prices-for-woocommerce' )  => implode( '; ', self::plugin_list() ),
		);
	}

	/**
	 * The settings a support request needs: slugs, modes and yes or no, never the text the owner wrote.
	 *
	 * @return array<string, string>
	 */
	private static function settings(): array {
		return array(
			__( 'Dealer roles', 'performant-wholesale-prices-for-woocommerce' )                  => self::list_or_none( RoleList::listed() ),
			__( 'Dealer role exists', 'performant-wholesale-prices-for-woocommerce' )            => self::yes_no( wp_roles()->is_role( RoleList::DEALER_ROLE ) ),
			__( 'Show prices to', 'performant-wholesale-prices-for-woocommerce' )                => Gate::mode(),
			__( 'Roles that see prices', 'performant-wholesale-prices-for-woocommerce' )         => self::list_or_none( Gate::roles() ),
			__( 'Login text set', 'performant-wholesale-prices-for-woocommerce' )                => self::yes_no( '' !== (string) get_option( Gate::LOGIN_OPTION, '' ) ),
			__( 'Denied text set', 'performant-wholesale-prices-for-woocommerce' )               => self::yes_no( '' !== (string) get_option( Gate::DENIED_OPTION, '' ) ),
			__( 'Allow coupons for dealer roles', 'performant-wholesale-prices-for-woocommerce' ) => self::yes_no( DealerSwitch::allowed() ),
			__( 'Visibility setting autoloaded', 'performant-wholesale-prices-for-woocommerce' )  => self::autoload_state( Gate::MODE_OPTION ),
		);
	}

	/**
	 * How many products and variations hold a role price, a quantity break or a list price, and how many roles and
	 * categories hold a percent. Numbers only.
	 *
	 * @return array<string, string>
	 */
	private static function counts(): array {
		$prices = self::count_by_type( Store::META_PRICES );
		$breaks = self::count_by_type( Store::META_BREAKS );
		$list   = self::count_by_type( Store::META_LIST_PRICE );
		return array(
			__( 'Products with role prices', 'performant-wholesale-prices-for-woocommerce' )       => (string) $prices['product'],
			__( 'Variations with role prices', 'performant-wholesale-prices-for-woocommerce' )     => (string) $prices['product_variation'],
			__( 'Products with quantity breaks', 'performant-wholesale-prices-for-woocommerce' )   => (string) $breaks['product'],
			__( 'Variations with quantity breaks', 'performant-wholesale-prices-for-woocommerce' ) => (string) $breaks['product_variation'],
			__( 'Products with a list price', 'performant-wholesale-prices-for-woocommerce' )      => (string) $list['product'],
			__( 'Variations with a list price', 'performant-wholesale-prices-for-woocommerce' )    => (string) $list['product_variation'],
			__( 'Percent for every product', 'performant-wholesale-prices-for-woocommerce' )       => self::roles_set( count( Rules::global_percents() ) ),
			// Counted from the autoloaded list of categories with a percent: no query, and no name or percent (F12).
			__( 'Categories with a percent', 'performant-wholesale-prices-for-woocommerce' )       => (string) count( Rules::category_ids() ),
		);
	}

	/**
	 * Whether a page cache, a currency switcher and Quantity Rules are present, and the home address (scheme and host).
	 *
	 * @return array<string, string>
	 */
	private static function environment(): array {
		return array(
			__( 'Page cache detected', 'performant-wholesale-prices-for-woocommerce' )   => self::yes_no( ( defined( 'WP_CACHE' ) && WP_CACHE ) || file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ) ),
			__( 'Currency switcher detected', 'performant-wholesale-prices-for-woocommerce' ) => self::yes_no( false !== has_filter( 'woocommerce_currency' ) ),
			__( 'Quantity Rules active', 'performant-wholesale-prices-for-woocommerce' ) => self::yes_no( function_exists( 'perfqr_get_rules' ) ),
			__( 'Home address', 'performant-wholesale-prices-for-woocommerce' )           => self::home_origin(),
		);
	}

	/**
	 * Count the products and variations that have a value for a meta key, in one grouped query.
	 *
	 * @param string $meta_key Meta key.
	 * @return array<string, int>
	 */
	private static function count_by_type( string $meta_key ): array {
		global $wpdb;
		$counts = array(
			'product'           => 0,
			'product_variation' => 0,
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One grouped COUNT per setting; no cached copy would be fresher.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.post_type AS post_type, COUNT(*) AS total FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value NOT IN ('', 'a:0:{}') AND p.post_type IN ('product', 'product_variation') GROUP BY p.post_type",
				$meta_key
			)
		);
		foreach ( (array) $rows as $row ) {
			$counts[ $row->post_type ] = (int) $row->total;
		}
		return $counts;
	}

	/**
	 * Whether an option is autoloaded. The options API does not expose the autoload column, so one lookup reads it.
	 *
	 * @param string $option Option name.
	 */
	private static function autoload_state( string $option ): string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The autoload column is not in the options API.
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option ) );
		if ( null === $value ) {
			return __( 'not stored', 'performant-wholesale-prices-for-woocommerce' );
		}
		return self::yes_no( in_array( $value, array( 'yes', 'on', 'auto', 'auto-on' ), true ) );
	}

	/**
	 * The plugin list as "Name version", active plugins only, network-active ones included.
	 *
	 * @return string[]
	 */
	private static function plugin_list(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all    = get_plugins();
		$active = array_merge(
			(array) get_option( 'active_plugins', array() ),
			array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) )
		);
		$lines  = array();
		foreach ( array_unique( $active ) as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$lines[] = $all[ $file ]['Name'] . ' ' . $all[ $file ]['Version'];
			}
		}
		return $lines;
	}

	/**
	 * The web server's name and version, from the request header the server sent.
	 */
	private static function server_software(): string {
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		return '' !== $software ? $software : __( 'unknown', 'performant-wholesale-prices-for-woocommerce' );
	}

	/**
	 * The home address without its path, query or port.
	 */
	private static function home_origin(): string {
		$parts = wp_parse_url( home_url() );
		$host  = is_array( $parts ) && isset( $parts['host'] ) ? $parts['host'] : '';
		$proto = is_array( $parts ) && isset( $parts['scheme'] ) ? $parts['scheme'] : 'http';
		return $proto . '://' . $host;
	}

	/**
	 * The slugs joined with commas, or "none".
	 *
	 * @param string[] $slugs Role slugs.
	 */
	private static function list_or_none( array $slugs ): string {
		return empty( $slugs ) ? __( 'none', 'performant-wholesale-prices-for-woocommerce' ) : implode( ', ', $slugs );
	}

	/**
	 * "set for N roles".
	 *
	 * @param int $count How many roles have a value.
	 */
	private static function roles_set( int $count ): string {
		/* translators: %d: number of roles. */
		return sprintf( _n( 'set for %d role', 'set for %d roles', $count, 'performant-wholesale-prices-for-woocommerce' ), $count );
	}

	/**
	 * Translated yes or no.
	 *
	 * @param bool $value Value.
	 */
	private static function yes_no( bool $value ): string {
		return $value ? __( 'yes', 'performant-wholesale-prices-for-woocommerce' ) : __( 'no', 'performant-wholesale-prices-for-woocommerce' );
	}
}
