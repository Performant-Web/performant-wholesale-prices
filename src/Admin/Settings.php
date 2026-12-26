<?php
/**
 * The settings screen under WooCommerce.
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Admin;

use Performant\WholesalePrices\Roles\RoleList;

/**
 * WooCommerce → Wholesale Prices: the role checklist and the Add a Dealer role button (SPEC §8 F1).
 */
final class Settings {

	public const PAGE   = 'perfwhole-settings';
	public const ACTION = 'perfwhole_add_dealer_role';
	private const CAP   = 'manage_woocommerce';

	/**
	 * Hook the screen. Call only in the admin.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_init', array( self::class, 'register_setting' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle_add_dealer_role' ) );
		add_filter( 'option_page_capability_perfwhole', array( self::class, 'capability' ) );
	}

	/**
	 * Capability the Settings API requires for our option page.
	 */
	public static function capability(): string {
		return self::CAP;
	}

	/**
	 * Add the submenu page.
	 */
	public static function add_menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Wholesale Prices', 'performant-wholesale-prices-for-woocommerce' ),
			__( 'Wholesale Prices', 'performant-wholesale-prices-for-woocommerce' ),
			self::CAP,
			self::PAGE,
			array( self::class, 'render' )
		);
	}

	/**
	 * Register the option with its sanitize callback.
	 */
	public static function register_setting(): void {
		register_setting(
			'perfwhole',
			RoleList::OPTION,
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( RoleList::class, 'sanitize' ),
			)
		);
	}

	/**
	 * The Add a Dealer role button. Nothing changes without the capability and the nonce.
	 */
	public static function handle_add_dealer_role(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'performant-wholesale-prices-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		RoleList::add_dealer_role();
		wp_safe_redirect( add_query_arg( array( 'dealer-added' => '1' ), admin_url( 'admin.php?page=' . self::PAGE ) ) );
		exit;
	}

	/**
	 * Print the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$listed = RoleList::listed();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Wholesale Prices', 'performant-wholesale-prices-for-woocommerce' ); ?></h1>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a notice to show. ?>
			<?php if ( isset( $_GET['dealer-added'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'The Dealer role was added and ticked.', 'performant-wholesale-prices-for-woocommerce' ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! $listed ) : ?>
				<p><?php esc_html_e( "No roles chosen. Prices are the store's own for everyone.", 'performant-wholesale-prices-for-woocommerce' ); ?></p>
			<?php endif; ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'perfwhole' ); ?>
				<table class="form-table" role="presentation"><tr>
					<th scope="row"><?php esc_html_e( 'Dealer roles', 'performant-wholesale-prices-for-woocommerce' ); ?></th>
					<td><fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Dealer roles', 'performant-wholesale-prices-for-woocommerce' ); ?></legend>
						<?php foreach ( wp_roles()->get_names() as $slug => $name ) : ?>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( RoleList::OPTION ); ?>[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $listed, true ) ); ?>>
								<?php echo esc_html( translate_user_role( $name ) ); ?>
							</label><br>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Customers with a ticked role get that role\'s prices.', 'performant-wholesale-prices-for-woocommerce' ); ?></p>
					</fieldset></td>
				</tr></table>
				<?php submit_button( __( 'Save Changes', 'performant-wholesale-prices-for-woocommerce' ) ); ?>
			</form>
			<?php if ( ! wp_roles()->is_role( RoleList::DEALER_ROLE ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
					<?php wp_nonce_field( self::ACTION ); ?>
					<?php submit_button( __( 'Add a Dealer role', 'performant-wholesale-prices-for-woocommerce' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
