<?php
/**
 * The Percent off for every product section of the settings screen (SPEC §7, F5, v0.3).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Admin;

use Performant\WholesalePrices\Prices\Rules;
use Performant\WholesalePrices\Roles\RoleList;

/**
 * One percent field per listed dealer role; the sanitize callback validates what is saved (SPEC §7).
 */
final class GlobalPercentFields {

	/**
	 * The settings error group; the screen prints it with settings_errors().
	 */
	private const ERROR_GROUP = 'perfwhole_global_percent';

	/**
	 * Print the section: a field per listed role, or a prompt to choose one first.
	 */
	public static function render(): void {
		$listed = RoleList::listed();
		?>
		<h2><?php esc_html_e( 'Percent off for every product', 'performant-wholesale-prices-for-woocommerce' ); ?></h2>
		<?php if ( array() === $listed ) : ?>
			<p><?php esc_html_e( 'Choose a dealer role first.', 'performant-wholesale-prices-for-woocommerce' ); ?></p>
		<?php else : ?>
			<table class="form-table" role="presentation">
				<?php foreach ( $listed as $slug ) : ?>
					<tr>
						<th scope="row"><label for="<?php echo esc_attr( self::field_id( $slug ) ); ?>"><?php echo esc_html( self::role_name( $slug ) ); ?></label></th>
						<td><input type="text" class="small-text" id="<?php echo esc_attr( self::field_id( $slug ) ); ?>" name="<?php echo esc_attr( Rules::OPTION_GLOBAL . '[' . $slug . ']' ); ?>" value="<?php echo esc_attr( self::display( $slug ) ); ?>"> %</td>
					</tr>
				<?php endforeach; ?>
			</table>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'A percent off the store\'s current price for every simple product and variation. A role price on the product, a category percent or a quantity break comes first.', 'performant-wholesale-prices-for-woocommerce' ); ?></p>
		<?php
	}

	/**
	 * The Settings API sanitize callback. A listed role gets its validated percent; a blank one is removed;
	 * an invalid one keeps the saved value and names the role in a settings error. Unlisted roles are dropped.
	 *
	 * @param mixed $value Submitted value: role slug => percent text.
	 * @return array<string, string>
	 */
	public static function sanitize( $value ): array {
		$posted = is_array( $value ) ? $value : array();
		$stored = Rules::global_percents();
		$out    = array();
		foreach ( RoleList::listed() as $slug ) {
			$raw     = isset( $posted[ $slug ] ) && is_string( $posted[ $slug ] ) ? $posted[ $slug ] : '';
			$percent = Rules::parse_percent( $raw );
			if ( is_wp_error( $percent ) ) {
				self::refuse( $slug );
				if ( isset( $stored[ $slug ] ) ) {
					$out[ $slug ] = $stored[ $slug ];
				}
				continue;
			}
			if ( '' !== $percent ) {
				$out[ $slug ] = $percent;
			}
		}
		return $out;
	}

	/**
	 * Tell the merchant which role's percent was refused, and why.
	 *
	 * @param string $slug Role slug.
	 */
	private static function refuse( string $slug ): void {
		add_settings_error(
			self::ERROR_GROUP,
			'perfwhole_percent_' . $slug,
			sprintf(
				/* translators: %s: the dealer role's name. */
				__( '%s: enter a percent above 0 and below 100, with up to 2 decimals.', 'performant-wholesale-prices-for-woocommerce' ),
				self::role_name( $slug )
			),
			'error'
		);
	}

	/**
	 * The saved percent, shown with the store's decimal separator.
	 *
	 * @param string $slug Role slug.
	 */
	private static function display( string $slug ): string {
		$percent = Rules::global_percents()[ $slug ] ?? '';
		return str_replace( '.', wc_get_price_decimal_separator(), $percent );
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
		return 'perfwhole-percent-' . $slug;
	}
}
