<?php
/**
 * Who may see prices and buy.
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Visibility;

use Performant\WholesalePrices\Roles\RoleList;

/**
 * The one decision "may this viewer see prices and buy?" and its settings (SPEC §8 F8, §9 row 7).
 * Plain text only; the storefront decides how to show it. Reads autoloaded options, no query.
 */
final class Gate {

	public const MODE_OPTION   = 'perfwhole_visibility';
	public const ROLES_OPTION  = 'perfwhole_visibility_roles';
	public const LOGIN_OPTION  = 'perfwhole_login_text';
	public const DENIED_OPTION = 'perfwhole_denied_text';
	public const MODES         = array( 'everyone', 'logged_in', 'roles' );

	/**
	 * Register the options with their sanitize callbacks and the capability check.
	 */
	public static function register_settings(): void {
		$text = array(
			'type'              => 'string',
			'default'           => '',
			'sanitize_callback' => array( self::class, 'sanitize_text' ),
		);
		register_setting(
			'perfwhole',
			self::MODE_OPTION,
			array(
				'type'              => 'string',
				'default'           => 'everyone',
				'sanitize_callback' => array( self::class, 'sanitize_mode' ),
			)
		);
		register_setting(
			'perfwhole',
			self::ROLES_OPTION,
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitize_roles' ),
			)
		);
		foreach ( array( self::LOGIN_OPTION, self::DENIED_OPTION ) as $option ) {
			register_setting( 'perfwhole', $option, $text );
			add_action( 'add_option_' . $option, array( self::class, 'drop_blank' ), 10, 2 );
			add_action( 'update_option_' . $option, array( self::class, 'drop_blank' ), 10, 3 );
		}
	}

	/**
	 * Keep the mode autoloaded: the storefront reads only autoloaded options, so a mode stored with autoload
	 * off would read as "everyone". Hooked on every request, so WP-CLI and REST writes are covered too.
	 */
	public static function register(): void {
		add_action( 'add_option_' . self::MODE_OPTION, array( self::class, 'autoload_mode' ) );
		add_action( 'update_option_' . self::MODE_OPTION, array( self::class, 'autoload_mode' ) );
		add_action( 'admin_init', array( self::class, 'restore_autoload' ) );
	}

	/**
	 * Make sure the mode option is autoloaded.
	 */
	public static function autoload_mode(): void {
		wp_set_option_autoload( self::MODE_OPTION, true );
	}

	/**
	 * On an admin load, put the mode back in the autoloaded options if the row exists but was switched off.
	 * One get_option here; the front end never pays it (SPEC §10).
	 */
	public static function restore_autoload(): void {
		if ( ! isset( wp_load_alloptions()[ self::MODE_OPTION ] ) && false !== get_option( self::MODE_OPTION, false ) ) {
			self::autoload_mode();
		}
	}

	/**
	 * A blank text is deleted, so the SPEC default applies.
	 *
	 * @param mixed $first  Option name (add) or old value (update).
	 * @param mixed $second Value (add) or new value (update).
	 * @param mixed $third  Option name (update only).
	 */
	public static function drop_blank( $first, $second, $third = null ): void {
		$option = null === $third ? $first : $third;
		if ( is_string( $option ) && '' === $second ) {
			delete_option( $option );
		}
	}

	/**
	 * The stored mode; a missing or unknown value reads as everyone.
	 */
	public static function mode(): string {
		$mode = get_option( self::MODE_OPTION, 'everyone' );
		return is_string( $mode ) && in_array( $mode, self::MODES, true ) ? $mode : 'everyone';
	}

	/**
	 * The chosen roles that still exist.
	 *
	 * @return string[]
	 */
	public static function roles(): array {
		return RoleList::sanitize( get_option( self::ROLES_OPTION, array() ) );
	}

	/**
	 * Whether a viewer may see prices and buy.
	 *
	 * @param int|null $user_id User id; null for the current user; 0 for a visitor.
	 */
	public static function can_see_prices( ?int $user_id = null ): bool {
		$user_id = null === $user_id ? get_current_user_id() : $user_id;
		$can     = self::decide( $user_id );

		/**
		 * Whether a viewer may see prices and buy.
		 *
		 * @param bool $can     The decision.
		 * @param int  $user_id The user id (0 for a visitor).
		 */
		return (bool) apply_filters( 'perfwhole_can_see_prices', $can, $user_id );
	}

	/**
	 * The plain text for a viewer who may not: the login text for a visitor, the denied text otherwise.
	 *
	 * @param int|null $user_id User id; null for the current user.
	 */
	public static function message( ?int $user_id = null ): string {
		$user_id = null === $user_id ? get_current_user_id() : $user_id;
		if ( $user_id > 0 ) {
			$context = 'denied';
			$text    = self::text( self::DENIED_OPTION, self::default_text( 'denied' ) );
		} else {
			$context = 'login';
			$text    = self::text( self::LOGIN_OPTION, self::default_text( 'login' ) );
		}

		/**
		 * The text shown to a viewer who may not see prices.
		 *
		 * @param string $text    Plain text.
		 * @param string $context login or denied.
		 */
		return (string) apply_filters( 'perfwhole_message', $text, $context );
	}

	/**
	 * The SPEC default for a text.
	 *
	 * @param string $context login or denied.
	 */
	public static function default_text( string $context ): string {
		return 'login' === $context
			? __( 'Log in to see prices', 'performant-wholesale-prices-for-woocommerce' )
			: __( 'Prices are not available for your account', 'performant-wholesale-prices-for-woocommerce' );
	}

	/**
	 * Sanitize callback for the mode: an unknown value is refused and the stored value kept. A choice of
	 * roles with none ticked is refused too.
	 *
	 * @param mixed $value Submitted value.
	 */
	public static function sanitize_mode( $value ): string {
		$value = is_string( $value ) ? $value : '';
		if ( ! in_array( $value, self::MODES, true ) ) {
			return self::mode();
		}
		if ( 'roles' === $value && ! self::submitted_roles() ) {
			add_settings_error(
				self::MODE_OPTION,
				'perfwhole_no_roles',
				__( 'Choose at least one role, or pick another option.', 'performant-wholesale-prices-for-woocommerce' )
			);
			return self::mode();
		}
		return $value;
	}

	/**
	 * Sanitize callback for the roles: unknown slugs go. When the form asks for roles with none ticked,
	 * the stored roles stay.
	 *
	 * @param mixed $value Submitted value.
	 * @return string[]
	 */
	public static function sanitize_roles( $value ): array {
		$clean = RoleList::sanitize( $value );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php has checked the nonce.
		if ( ! $clean && isset( $_POST[ self::MODE_OPTION ] ) && 'roles' === $_POST[ self::MODE_OPTION ] ) {
			return self::roles();
		}
		return $clean;
	}

	/**
	 * Sanitize callback for the texts. Blank deletes nothing here; text() falls back to the default.
	 *
	 * @param mixed $value Submitted value.
	 */
	public static function sanitize_text( $value ): string {
		return is_string( $value ) ? sanitize_text_field( $value ) : '';
	}

	/**
	 * Roles ticked in the form being saved; the stored ones when the form does not carry them.
	 *
	 * @return string[]
	 */
	private static function submitted_roles(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php has checked the nonce.
		if ( isset( $_POST[ self::MODE_OPTION ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Passed through RoleList::sanitize.
			return RoleList::sanitize( wp_unslash( $_POST[ self::ROLES_OPTION ] ?? array() ) );
		}
		return self::roles();
	}

	/**
	 * A saved text, or the default when blank.
	 *
	 * @param string $option  Option name.
	 * @param string $fallback Default text.
	 */
	private static function text( string $option, string $fallback ): string {
		$text = get_option( $option, '' );
		return is_string( $text ) && '' !== trim( $text ) ? $text : $fallback;
	}

	/**
	 * The rules, before the filter.
	 *
	 * @param int $user_id User id; 0 for a visitor.
	 */
	private static function decide( int $user_id ): bool {
		$mode = self::mode();
		if ( 'everyone' === $mode ) {
			return true;
		}
		if ( $user_id <= 0 ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
		$manager = user_can( $user_id, 'manage_woocommerce' );
		if ( $manager || 'logged_in' === $mode ) {
			return true;
		}
		$user = get_userdata( $user_id );
		return $user && array() !== array_intersect( self::roles(), (array) $user->roles );
	}
}
