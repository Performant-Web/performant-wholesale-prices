<?php
/**
 * The owner switch that refuses coupons for dealer roles.
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Coupons;

use Performant\WholesalePrices\Roles\RoleList;

/**
 * SPEC §8 F7. When the switch is off, a dealer's coupons are refused on every cart path, and WooCommerce's own
 * cart check removes one the dealer brought with them.
 */
final class DealerSwitch {

	public const OPTION = 'perfwhole_dealer_coupons';

	/**
	 * Hook the refusal only when the switch is off, so it costs nothing for everyone else (SPEC §10).
	 */
	public static function register(): void {
		// Keep the option autoloaded, so reading it costs no query; a "no" stored without autoload would read as on.
		add_action( 'add_option_' . self::OPTION, array( self::class, 'autoload' ) );
		add_action( 'update_option_' . self::OPTION, array( self::class, 'autoload' ) );
		if ( self::allowed() ) {
			return;
		}
		add_filter( 'woocommerce_coupon_is_valid', array( self::class, 'refuse' ), 10, 1 );
	}

	/**
	 * Whether dealers may use coupons. A missing option reads as on. Reads the autoloaded options only: no query.
	 */
	public static function allowed(): bool {
		return 'no' !== ( wp_load_alloptions()[ self::OPTION ] ?? 'yes' );
	}

	/**
	 * Make sure the option is autoloaded.
	 */
	public static function autoload(): void {
		wp_set_option_autoload( self::OPTION, true );
	}

	/**
	 * Keep yes or no.
	 *
	 * @param mixed $value Posted value.
	 */
	public static function sanitize( $value ): string {
		return 'yes' === $value ? 'yes' : 'no';
	}

	/**
	 * Register the option in the settings group.
	 */
	public static function register_setting(): void {
		register_setting(
			'perfwhole',
			self::OPTION,
			array(
				'type'              => 'string',
				'default'           => 'yes',
				'sanitize_callback' => array( self::class, 'sanitize' ),
			)
		);
	}

	/**
	 * Refuse the coupon for a dealer. WooCommerce shows the exception message as the coupon error.
	 *
	 * @param bool $valid Whether the coupon is valid so far.
	 * @return bool
	 * @throws \Exception For a dealer.
	 */
	public static function refuse( $valid ) {
		if ( $valid && RoleList::user_roles() ) {
			$text = __( 'Coupons are not available for your account', 'performant-wholesale-prices-for-woocommerce' );
			/**
			 * The text shown when a dealer's coupon is refused.
			 *
			 * @param string $text Plain text.
			 * @param string $key  coupons_refused.
			 */
			throw new \Exception( esc_html( (string) apply_filters( 'perfwhole_message', $text, 'coupons_refused' ) ) );
		}
		return $valid;
	}
}
