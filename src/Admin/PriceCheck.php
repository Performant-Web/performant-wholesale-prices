<?php
/**
 * The Wholesale price check screen (SPEC §8 F11).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Admin;

use Performant\WholesalePrices\Prices\Resolver;
use Performant\WholesalePrices\Prices\Store;
use Performant\WholesalePrices\Roles\RoleList;
use Performant\WholesalePrices\Visibility\Gate;
use WC_Product;

/**
 * WooCommerce → Wholesale price check: a product, a role and a quantity, then the result and every step.
 * Read-only: it calls the resolver the storefront uses and switches no user, builds no cart or session.
 */
final class PriceCheck {

	public const PAGE = 'perfwhole-price-check';
	private const CAP = 'manage_woocommerce';

	/**
	 * Hook the screen. Call only in the admin.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Add the submenu page.
	 */
	public static function add_menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Wholesale price check', 'performant-wholesale-prices-for-woocommerce' ),
			__( 'Wholesale price check', 'performant-wholesale-prices-for-woocommerce' ),
			self::CAP,
			self::PAGE,
			array( self::class, 'render' )
		);
	}

	/**
	 * Load WooCommerce's product search select on this screen only.
	 *
	 * @param string $hook Admin page hook suffix.
	 */
	public static function enqueue( $hook ): void {
		if ( 'woocommerce_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'woocommerce_admin_styles' );
	}

	/**
	 * Print the page.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-wholesale-prices-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Wholesale price check', 'performant-wholesale-prices-for-woocommerce' ) . '</h1>';
		self::render_body();
		echo '</div>';
	}

	/**
	 * Print the form and, when a product was picked, the result.
	 */
	public static function render_body(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- A read-only GET form.
		$product_id = isset( $_GET['product'] ) ? absint( wp_unslash( $_GET['product'] ) ) : 0;
		$role       = isset( $_GET['role'] ) ? sanitize_key( wp_unslash( $_GET['role'] ) ) : '';
		$quantity   = isset( $_GET['quantity'] ) ? max( 1, absint( wp_unslash( $_GET['quantity'] ) ) ) : 1;
		// phpcs:enable
		$listed = RoleList::listed();
		if ( ! in_array( $role, $listed, true ) ) {
			$role = '';
		}
		$product = $product_id > 0 ? wc_get_product( $product_id ) : null;
		$product = $product instanceof WC_Product ? $product : null;

		self::render_form( $product_id, $product, $role, $quantity, $listed );
		if ( $product_id > 0 ) {
			self::render_result( $product, $role, $quantity );
		}
	}

	/**
	 * Print the GET form.
	 *
	 * @param int             $product_id Picked id.
	 * @param WC_Product|null $product    Picked product.
	 * @param string          $role       Picked role or ''.
	 * @param int             $quantity   Quantity.
	 * @param string[]        $listed     Dealer roles.
	 */
	private static function render_form( int $product_id, $product, string $role, int $quantity, array $listed ): void {
		$names = wp_roles()->get_names();
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="perfwhole-pc-product"><?php esc_html_e( 'Product', 'performant-wholesale-prices-for-woocommerce' ); ?></label></th>
					<td>
						<select id="perfwhole-pc-product" class="wc-product-search" name="product" style="width: 400px;" data-action="woocommerce_json_search_products_and_variations" data-placeholder="<?php esc_attr_e( 'Search for a product or variation', 'performant-wholesale-prices-for-woocommerce' ); ?>" data-allow_clear="true">
							<?php if ( $product ) : ?>
								<option value="<?php echo esc_attr( (string) $product_id ); ?>" selected="selected"><?php echo esc_html( wp_strip_all_tags( get_the_title( $product->get_id() ) ) ); ?></option>
							<?php endif; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="perfwhole-pc-role"><?php esc_html_e( 'Role', 'performant-wholesale-prices-for-woocommerce' ); ?></label></th>
					<td>
						<select id="perfwhole-pc-role" name="role">
							<option value=""><?php esc_html_e( 'Visitor', 'performant-wholesale-prices-for-woocommerce' ); ?></option>
							<?php foreach ( $listed as $slug ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $role, $slug ); ?>><?php echo esc_html( translate_user_role( $names[ $slug ] ?? $slug ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php if ( array() === $listed ) : ?>
							<p class="description">
								<?php esc_html_e( 'No roles chosen.', 'performant-wholesale-prices-for-woocommerce' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Settings::PAGE ) ); ?>"><?php esc_html_e( 'Choose dealer roles', 'performant-wholesale-prices-for-woocommerce' ); ?></a>
							</p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="perfwhole-pc-qty"><?php esc_html_e( 'Quantity', 'performant-wholesale-prices-for-woocommerce' ); ?></label></th>
					<td><input type="number" id="perfwhole-pc-qty" name="quantity" min="1" step="1" value="<?php echo esc_attr( (string) $quantity ); ?>"></td>
				</tr>
			</table>
			<?php submit_button( __( 'Check price', 'performant-wholesale-prices-for-woocommerce' ), 'primary', '', false ); ?>
		</form>
		<?php
	}

	/**
	 * Print the result for the picked product, or the reason there is none.
	 *
	 * @param WC_Product|null $product  Picked product.
	 * @param string          $role     Role or ''.
	 * @param int             $quantity Quantity.
	 */
	private static function render_result( $product, string $role, int $quantity ): void {
		if ( ! $product ) {
			self::notice( __( 'Product not found.', 'performant-wholesale-prices-for-woocommerce' ) );
			return;
		}
		if ( $product->is_type( 'variable' ) ) {
			self::notice( __( 'Pick a variation: each variation has its own price.', 'performant-wholesale-prices-for-woocommerce' ) );
			return;
		}
		if ( ! $product->is_type( array( 'simple', 'variation' ) ) ) {
			self::notice( __( 'This product type keeps its own price.', 'performant-wholesale-prices-for-woocommerce' ) );
			return;
		}

		$result = Resolver::resolve( $product, '' === $role ? array() : array( $role ), $quantity );
		$hidden = self::hidden_text( $role );
		?>
		<h2><?php esc_html_e( 'Result', 'performant-wholesale-prices-for-woocommerce' ); ?></h2>
		<table class="widefat striped" style="max-width: 640px;"><tbody>
			<?php
			self::row( __( 'Store price', 'performant-wholesale-prices-for-woocommerce' ), PriceCheckText::store_text( $product ) );
			self::row( __( 'Role price', 'performant-wholesale-prices-for-woocommerce' ), PriceCheckText::role_price( $product, $role ) );
			self::row( __( 'Break', 'performant-wholesale-prices-for-woocommerce' ), PriceCheckText::break_text( $product, $role, $quantity ) );
			self::row( __( 'Result', 'performant-wholesale-prices-for-woocommerce' ), '' === $result->price ? '—' : wc_price( (float) $result->price ), true );
			self::row( self::displayed_label(), '' === $result->price ? '—' : wc_price( (float) wc_get_price_to_display( $product, array( 'price' => (float) $result->price ) ) ), true );
			?>
		</tbody></table>
		<?php if ( null !== $hidden ) : ?>
			<p><strong><?php echo esc_html( sprintf( /* translators: %s: the text shown instead of a price */ __( 'No price shown: %s', 'performant-wholesale-prices-for-woocommerce' ), $hidden ) ); ?></strong></p>
		<?php endif; ?>
		<h2><?php esc_html_e( 'Steps', 'performant-wholesale-prices-for-woocommerce' ); ?></h2>
		<ol>
			<?php foreach ( $result->steps as $step ) : ?>
				<li><?php echo wp_kses_post( PriceCheckText::step_text( $step ) ); ?></li>
			<?php endforeach; ?>
		</ol>
		<?php
	}

	/**
	 * What a viewer who may not see prices is shown, or null when they see them.
	 *
	 * @param string $role Role or '' for a visitor.
	 */
	private static function hidden_text( string $role ): ?string {
		if ( '' === $role ) {
			return Gate::can_see_prices( 0 ) ? null : Gate::message( 0 );
		}
		if ( 'roles' === Gate::mode() && ! in_array( $role, Gate::roles(), true ) ) {
			return Gate::message( 1 ); // Any logged-in id gives the denied text.
		}
		return null;
	}

	/**
	 * Print a notice line.
	 *
	 * @param string $text Text.
	 */
	private static function notice( string $text ): void {
		echo '<p>' . esc_html( $text ) . '</p>';
	}

	/**
	 * Print one table row. The value is already safe HTML.
	 *
	 * @param string $label  Label.
	 * @param string $value  Value, escaped.
	 * @param bool   $strong Bold the value.
	 */
	private static function row( string $label, string $value, bool $strong = false ): void {
		$value = $strong ? '<strong>' . $value . '</strong>' : $value;
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . wp_kses_post( $value ) . '</td></tr>';
	}

	/**
	 * The label of the displayed price row, with the store's shop tax setting.
	 */
	private static function displayed_label(): string {
		return 'incl' === get_option( 'woocommerce_tax_display_shop', 'excl' )
			? __( 'Displayed price (including tax)', 'performant-wholesale-prices-for-woocommerce' )
			: __( 'Displayed price (excluding tax)', 'performant-wholesale-prices-for-woocommerce' );
	}
}
