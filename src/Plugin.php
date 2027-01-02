<?php
/**
 * Plugin entry point.
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		self::boot_for( Requirements::wc_version() );
	}

	/**
	 * Boot for a given WooCommerce version (null when it is not loaded). Without WooCommerce at the minimum,
	 * it shows the notice and hooks nothing, so no component runs and prices stay the store's.
	 *
	 * @param string|null $wc_version Running WooCommerce version, or null.
	 */
	public static function boot_for( $wc_version ): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		if ( ! Requirements::wc_met( $wc_version ) ) {
			add_action( 'admin_notices', array( Requirements::class, 'render_wc_notice' ) );
			return;
		}

		// The action fires only when WooCommerce is active, at its init, which comes after plugins_loaded.
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );

		// The callbacks do nothing for a visitor and for a viewer without a dealer role, so this costs no query.
		Prices\Display::register();

		Prices\Cache::register();

		Prices\CartPricing::register();

		// Registered whatever the role list: the callbacks return at once for a visitor, so the list is not read here.
		Storefront\BreakTable::register();

		Storefront\BreakTableBlock::register();

		Visibility\Gate::register();

		// Hooks nothing when prices are shown to everyone (SPEC §10).
		Visibility\Storefront::register();

		Visibility\Api::register();

		// Registers nothing for a visitor when prices are shown to everyone (SPEC §10).
		Visibility\Schema::register();

		// Hooks nothing unless the owner turned coupons off for dealers (SPEC §10).
		Coupons\DealerSwitch::register();

		// Registers the command only inside WP-CLI.
		Transfer\Command::register();

		if ( is_admin() ) {
			Admin\Settings::register();
			Admin\ProductFields::register();
			Admin\VariationFields::register();
			Admin\CategoryFields::register();
			Admin\PriceCheck::register();
			Admin\Transfer::register();
			Admin\Warnings::register();

			// Adds the section to Site Health → Info; built only when that screen renders (SPEC §8 F12).
			Lifecycle::register();
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfwhole_loaded' );
	}

	/**
	 * Tell WooCommerce the plugin works with its order tables (HPOS) and the cart and checkout blocks
	 * (STANDARDS §7.3).
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERFWHOLE_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERFWHOLE_FILE, true );
		}
	}
}
