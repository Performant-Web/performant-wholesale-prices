<?php
/**
 * The dealer roles: which roles the owner listed, and which of them a user holds.
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Roles;

/**
 * Reads and writes the option perfwhole_roles (SPEC §9 row 1, F1).
 */
final class RoleList {

	public const OPTION      = 'perfwhole_roles';
	public const DEALER_ROLE = 'perfwhole_dealer';

	/**
	 * The listed roles that still exist. An unknown slug is ignored, not deleted.
	 *
	 * @return string[]
	 */
	public static function listed(): array {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		$roles = wp_roles();
		$out   = array();
		foreach ( $stored as $slug ) {
			if ( is_string( $slug ) && $roles->is_role( $slug ) ) {
				$out[] = $slug;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * The listed roles a user holds.
	 *
	 * @param int|null $user_id User id; null for the current user. 0 is a logged-out viewer.
	 * @return string[]
	 */
	public static function user_roles( ?int $user_id = null ): array {
		$user_id = null === $user_id ? get_current_user_id() : $user_id;
		$roles   = array();
		if ( $user_id > 0 ) {
			$user = get_userdata( $user_id );
			if ( $user ) {
				$roles = array_values( array_intersect( self::listed(), (array) $user->roles ) );
			}
		}

		/**
		 * The dealer roles of a user. Another plugin may add its own.
		 *
		 * @param string[] $roles   The listed roles the user holds.
		 * @param int      $user_id The user id (0 when logged out).
		 */
		return (array) apply_filters( 'perfwhole_user_roles', $roles, $user_id );
	}

	/**
	 * Keep only existing role slugs, as unique strings. The Settings API sanitize callback.
	 *
	 * @param mixed $value Submitted value.
	 * @return string[]
	 */
	public static function sanitize( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$roles = wp_roles();
		$out   = array();
		foreach ( $value as $slug ) {
			if ( is_string( $slug ) && $roles->is_role( $slug ) ) {
				$out[] = $slug;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Create the Dealer role if it does not exist, and list it.
	 *
	 * @return bool Whether it created the role.
	 */
	public static function add_dealer_role(): bool {
		if ( wp_roles()->is_role( self::DEALER_ROLE ) ) {
			return false;
		}
		$role = add_role( self::DEALER_ROLE, __( 'Dealer', 'performant-wholesale-prices-for-woocommerce' ), array( 'read' => true ) );
		if ( ! $role ) {
			return false;
		}
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		update_option( self::OPTION, self::sanitize( array_merge( $stored, array( self::DEALER_ROLE ) ) ) );
		return true;
	}
}
