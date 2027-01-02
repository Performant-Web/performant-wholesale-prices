<?php
/**
 * The Wholesale percent off fields on the product category screens (SPEC §7, F5, v0.3).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Admin;

use Performant\WholesalePrices\Prices\Rules;
use Performant\WholesalePrices\Roles\RoleList;
use WP_Term;

/**
 * One percent field per listed dealer role on Products → Categories, saved with a nonce and capability.
 */
final class CategoryFields {

	private const NONCE_ACTION = 'perfwhole_cat_percent';
	private const NONCE_FIELD  = 'perfwhole_cat_percent_nonce';
	private const FIELD        = 'perfwhole_cat_percent';

	/**
	 * Hook the category screens. Called on the admin side only.
	 */
	public static function register(): void {
		add_action( 'product_cat_add_form_fields', array( self::class, 'render_add' ) );
		add_action( 'product_cat_edit_form_fields', array( self::class, 'render_edit' ) );
		add_action( 'created_product_cat', array( self::class, 'save' ) );
		add_action( 'edited_product_cat', array( self::class, 'save' ) );
		add_action( 'admin_notices', array( self::class, 'show_messages' ) );
	}

	/**
	 * The fields on the add form.
	 */
	public static function render_add(): void {
		$listed = RoleList::listed();
		if ( array() === $listed ) {
			return;
		}
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		?>
		<h2><?php esc_html_e( 'Wholesale percent off', 'performant-wholesale-prices-for-woocommerce' ); ?></h2>
		<?php foreach ( $listed as $slug ) : ?>
			<div class="form-field">
				<label for="<?php echo esc_attr( self::field_id( $slug ) ); ?>"><?php echo esc_html( self::role_name( $slug ) ); ?></label>
				<input type="text" class="small-text" id="<?php echo esc_attr( self::field_id( $slug ) ); ?>" name="<?php echo esc_attr( self::FIELD . '[' . $slug . ']' ); ?>" value=""> %
			</div>
		<?php endforeach; ?>
		<p class="description"><?php echo esc_html( self::help() ); ?></p>
		<?php
	}

	/**
	 * The fields on the edit form.
	 *
	 * @param WP_Term $term The category being edited.
	 */
	public static function render_edit( WP_Term $term ): void {
		$listed = RoleList::listed();
		if ( array() === $listed ) {
			return;
		}
		$stored = Rules::category_percents( $term->term_id );
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		?>
		<tr class="form-field"><th scope="row" colspan="2"><h2><?php esc_html_e( 'Wholesale percent off', 'performant-wholesale-prices-for-woocommerce' ); ?></h2></th></tr>
		<?php foreach ( $listed as $slug ) : ?>
			<tr class="form-field">
				<th scope="row"><label for="<?php echo esc_attr( self::field_id( $slug ) ); ?>"><?php echo esc_html( self::role_name( $slug ) ); ?></label></th>
				<td>
					<input type="text" class="small-text" id="<?php echo esc_attr( self::field_id( $slug ) ); ?>" name="<?php echo esc_attr( self::FIELD . '[' . $slug . ']' ); ?>" value="<?php echo esc_attr( str_replace( '.', wc_get_price_decimal_separator(), $stored[ $slug ] ?? '' ) ); ?>"> %
				</td>
			</tr>
		<?php endforeach; ?>
		<tr class="form-field"><td colspan="2"><p class="description"><?php echo esc_html( self::help() ); ?></p></td></tr>
		<?php
	}

	/**
	 * Save the posted percents. Without the nonce or the capability nothing changes.
	 *
	 * @param int $term_id The category id.
	 * @phpstan-param positive-int $term_id
	 */
	public static function save( int $term_id ): void {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only read to verify the nonce.
		$nonce = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) || ! current_user_can( 'manage_product_terms' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's category capability.
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is validated by Rules::parse_percent().
		$posted  = isset( $_POST[ self::FIELD ] ) && is_array( $_POST[ self::FIELD ] ) ? wp_unslash( $_POST[ self::FIELD ] ) : array();
		$by_role = array();
		$bad     = array();
		foreach ( RoleList::listed() as $slug ) {
			$raw     = isset( $posted[ $slug ] ) && is_string( $posted[ $slug ] ) ? $posted[ $slug ] : '';
			$percent = Rules::parse_percent( $raw );
			if ( is_wp_error( $percent ) ) {
				$bad[] = $slug;
				continue;
			}
			$by_role[ $slug ] = $percent;
		}
		Rules::save_category( $term_id, $by_role );
		if ( array() !== $bad ) {
			set_transient( self::messages_key(), $bad, HOUR_IN_SECONDS );
		}
	}

	/**
	 * Show the rejections queued by the last save, once, on the category screen.
	 */
	public static function show_messages(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'product_cat' !== $screen->taxonomy || ! in_array( $screen->base, array( 'edit-tags', 'term' ), true ) ) {
			return;
		}
		$bad = get_transient( self::messages_key() );
		if ( ! is_array( $bad ) ) {
			return;
		}
		delete_transient( self::messages_key() );
		foreach ( $bad as $slug ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: the dealer role's name. */
						__( '%s: enter a percent above 0 and below 100, with up to 2 decimals.', 'performant-wholesale-prices-for-woocommerce' ),
						self::role_name( (string) $slug )
					)
				)
			);
		}
	}

	/**
	 * The help text under the fields.
	 */
	private static function help(): string {
		return __( 'A percent off the store\'s current price for products in this category and its subcategories. A role price on the product or a quantity break comes first.', 'performant-wholesale-prices-for-woocommerce' );
	}

	/**
	 * The transient that holds this user's queued messages.
	 */
	private static function messages_key(): string {
		return 'perfwhole_cat_msgs_' . get_current_user_id();
	}

	/**
	 * The role's name as WordPress shows it.
	 *
	 * @param string $slug Role slug.
	 */
	private static function role_name( string $slug ): string {
		$name = wp_roles()->get_names()[ $slug ] ?? $slug;
		return translate_user_role( $name );
	}

	/**
	 * The input id for a role.
	 *
	 * @param string $slug Role slug.
	 */
	private static function field_id( string $slug ): string {
		return 'perfwhole-cat-percent-' . $slug;
	}
}
