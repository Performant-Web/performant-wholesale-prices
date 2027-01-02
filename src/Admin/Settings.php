<?php
/**
 * The settings screen under WooCommerce.
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Admin;

use Performant\WholesalePrices\Coupons\DealerSwitch;
use Performant\WholesalePrices\Lifecycle;
use Performant\WholesalePrices\Prices\Rules;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Visibility\Gate;

/**
 * WooCommerce → Wholesale Prices: the role checklist and the Add a Dealer role button (SPEC §8 F1).
 */
final class Settings {

	public const PAGE   = 'perfwhole-settings';
	public const ACTION = 'perfwhole_add_dealer_role';
	public const KEEP   = 'perfwhole_keep_data';
	private const CAP   = 'manage_woocommerce';

	/**
	 * Selects the diagnostics text and copies it; with no JavaScript the text is still selectable by hand.
	 */
	private const COPY_JS = "document.addEventListener('click', function (event) {\n"
		. "\tvar button = event.target.closest('[data-perfwhole-copy]');\n"
		. "\tif (!button) { return; }\n"
		. "\tvar field = document.getElementById(button.getAttribute('data-perfwhole-copy'));\n"
		. "\tfield.select();\n"
		. "\tif (navigator.clipboard) { navigator.clipboard.writeText(field.value); } else { document.execCommand('copy'); }\n"
		. '});';

	/**
	 * Hook the screen. Call only in the admin.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_init', array( self::class, 'register_setting' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle_add_dealer_role' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_copy_script' ) );
		add_filter( 'option_page_capability_perfwhole', array( self::class, 'capability' ) );
	}

	/**
	 * Add the copy script to this screen only.
	 *
	 * @param string $hook Admin page hook suffix.
	 */
	public static function enqueue_copy_script( string $hook ): void {
		if ( 'woocommerce_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_register_script( 'perfwhole-copy', false, array(), PERFWHOLE_VERSION, array( 'in_footer' => true ) );
		wp_enqueue_script( 'perfwhole-copy' );
		wp_add_inline_script( 'perfwhole-copy', self::COPY_JS );
	}

	/**
	 * The Copy diagnostics section: a read-only text box holding the same text as Site Health → Info.
	 */
	private static function render_diagnostics(): void {
		$id = 'perfwhole-diagnostics';
		?>
		<h2><?php esc_html_e( 'Copy diagnostics', 'performant-wholesale-prices-for-woocommerce' ); ?></h2>
		<p class="description"><?php esc_html_e( 'For a support request: versions, settings and counts. It holds no product names, customers, prices or texts you wrote.', 'performant-wholesale-prices-for-woocommerce' ); ?></p>
		<p><label for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Diagnostics', 'performant-wholesale-prices-for-woocommerce' ); ?></label></p>
		<p><textarea id="<?php echo esc_attr( $id ); ?>" class="large-text code" rows="16" readonly="readonly"><?php echo esc_textarea( Lifecycle::text() ); ?></textarea></p>
		<p><button type="button" class="button" data-perfwhole-copy="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Copy', 'performant-wholesale-prices-for-woocommerce' ); ?></button></p>
		<?php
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
		Gate::register_settings();
		DealerSwitch::register_setting();
		register_setting(
			'perfwhole',
			RoleList::OPTION,
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( RoleList::class, 'sanitize' ),
			)
		);
		register_setting(
			'perfwhole',
			Rules::OPTION_GLOBAL,
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( GlobalPercentFields::class, 'sanitize' ),
			)
		);
		// Read only by uninstall.php (SPEC §14).
		register_setting(
			'perfwhole',
			self::KEEP,
			array(
				'type'              => 'string',
				'default'           => 'no',
				'sanitize_callback' => array( DealerSwitch::class, 'sanitize' ),
			)
		);
	}

	/**
	 * Print the Keep data on uninstall box.
	 */
	private static function render_keep_data(): void {
		?>
		<table class="form-table" role="presentation"><tr>
			<th scope="row"><?php esc_html_e( 'Uninstall', 'performant-wholesale-prices-for-woocommerce' ); ?></th>
			<td><fieldset>
				<input type="hidden" name="<?php echo esc_attr( self::KEEP ); ?>" value="no">
				<label><input type="checkbox" name="<?php echo esc_attr( self::KEEP ); ?>" value="yes" <?php checked( 'yes', get_option( self::KEEP, 'no' ) ); ?>> <?php esc_html_e( 'Keep data on uninstall', 'performant-wholesale-prices-for-woocommerce' ); ?></label>
				<p class="description"><?php esc_html_e( 'Keep roles, prices, breaks and settings when the plugin is deleted.', 'performant-wholesale-prices-for-woocommerce' ); ?></p>
			</fieldset></td>
		</tr></table>
		<?php
	}

	/**
	 * Print the Who sees prices section.
	 */
	private static function render_visibility(): void {
		$modes  = array(
			'everyone'  => __( 'Everyone', 'performant-wholesale-prices-for-woocommerce' ),
			'logged_in' => __( 'Logged-in customers', 'performant-wholesale-prices-for-woocommerce' ),
			'roles'     => __( 'Chosen roles', 'performant-wholesale-prices-for-woocommerce' ),
		);
		$mode   = Gate::mode();
		$chosen = Gate::roles();
		?>
		<h2><?php esc_html_e( 'Who sees prices', 'performant-wholesale-prices-for-woocommerce' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Show prices to', 'performant-wholesale-prices-for-woocommerce' ); ?></th>
				<td><fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Show prices to', 'performant-wholesale-prices-for-woocommerce' ); ?></legend>
					<?php foreach ( $modes as $value => $label ) : ?>
						<label><input type="radio" name="<?php echo esc_attr( Gate::MODE_OPTION ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $mode, $value ); ?>> <?php echo esc_html( $label ); ?></label><br>
					<?php endforeach; ?>
					<p class="description"><?php esc_html_e( 'Chosen roles: tick the roles below. Shop managers always see prices.', 'performant-wholesale-prices-for-woocommerce' ); ?></p>
					<?php foreach ( wp_roles()->get_names() as $slug => $name ) : ?>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( Gate::ROLES_OPTION ); ?>[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $chosen, true ) ); ?>>
							<?php echo esc_html( translate_user_role( $name ) ); ?>
						</label><br>
					<?php endforeach; ?>
				</fieldset></td>
			</tr>
			<?php
			$texts = array(
				Gate::LOGIN_OPTION  => array( __( 'Text shown to visitors', 'performant-wholesale-prices-for-woocommerce' ), 'login' ),
				Gate::DENIED_OPTION => array( __( 'Text shown to logged-in users without access', 'performant-wholesale-prices-for-woocommerce' ), 'denied' ),
			);
			foreach ( $texts as $option => $field ) :
				?>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $option ); ?>"><?php echo esc_html( $field[0] ); ?></label></th>
					<td><input type="text" class="regular-text" id="<?php echo esc_attr( $option ); ?>" name="<?php echo esc_attr( $option ); ?>" value="<?php echo esc_attr( (string) get_option( $option, '' ) ); ?>" placeholder="<?php echo esc_attr( Gate::default_text( $field[1] ) ); ?>"></td>
				</tr>
			<?php endforeach; ?>
		</table>
		<?php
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
			<?php settings_errors(); ?>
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
				<?php GlobalPercentFields::render(); ?>
				<?php SettingsHelp::render(); ?>
				<table class="form-table" role="presentation"><tr>
					<th scope="row"><?php esc_html_e( 'Coupons', 'performant-wholesale-prices-for-woocommerce' ); ?></th>
					<td><fieldset>
						<input type="hidden" name="<?php echo esc_attr( DealerSwitch::OPTION ); ?>" value="no">
						<label><input type="checkbox" name="<?php echo esc_attr( DealerSwitch::OPTION ); ?>" value="yes" <?php checked( DealerSwitch::allowed() ); ?>> <?php esc_html_e( 'Allow coupons for dealer roles', 'performant-wholesale-prices-for-woocommerce' ); ?></label>
						<p class="description"><?php esc_html_e( 'When off, customers with a dealer role cannot use coupons.', 'performant-wholesale-prices-for-woocommerce' ); ?></p>
					</fieldset></td>
				</tr></table>
				<?php self::render_visibility(); ?>
				<?php self::render_keep_data(); ?>
				<?php submit_button( __( 'Save Changes', 'performant-wholesale-prices-for-woocommerce' ) ); ?>
			</form>
			<?php if ( ! wp_roles()->is_role( RoleList::DEALER_ROLE ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
					<?php wp_nonce_field( self::ACTION ); ?>
					<?php submit_button( __( 'Add a Dealer role', 'performant-wholesale-prices-for-woocommerce' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
			<?php self::render_diagnostics(); ?>
		</div>
		<?php
	}
}
