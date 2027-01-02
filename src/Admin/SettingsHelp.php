<?php
/**
 * The How prices combine section of the settings screen (SPEC F5, §7).
 *
 * @package Performant\WholesalePrices
 */

namespace Performant\WholesalePrices\Admin;

/**
 * Plain words for the rules and the F5 worked example. The figures are the ones Prices\Resolver gives;
 * HowPricesCombineTest keeps them in step with the code.
 */
final class SettingsHelp {

	/**
	 * Print the section: the rules, the example, the product types.
	 */
	public static function render(): void {
		?>
		<h2><?php esc_html_e( 'How prices combine', 'performant-wholesale-prices-for-woocommerce' ); ?></h2>
		<ol>
			<?php foreach ( self::rules() as $rule ) : ?>
				<li><?php echo esc_html( $rule ); ?></li>
			<?php endforeach; ?>
		</ol>
		<p><?php echo esc_html( __( 'Order: quantity break, role price on the product, category percent, percent for every product; never above the store\'s current price.', 'performant-wholesale-prices-for-woocommerce' ) ); ?></p>
		<p><?php echo esc_html( __( 'Example: regular price 100, sale price 85, Wholesale price 80, Wholesale break from 12: 72.', 'performant-wholesale-prices-for-woocommerce' ) ); ?></p>
		<table class="widefat striped">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Who', 'performant-wholesale-prices-for-woocommerce' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Quantity', 'performant-wholesale-prices-for-woocommerce' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Price per unit', 'performant-wholesale-prices-for-woocommerce' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Why', 'performant-wholesale-prices-for-woocommerce' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( self::example_rows() as $row ) : ?>
				<tr>
					<td><?php echo esc_html( $row[0] ); ?></td>
					<td><?php echo esc_html( $row[1] ); ?></td>
					<td><?php echo esc_html( $row[2] ); ?></td>
					<td><?php echo esc_html( $row[3] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e( 'Only simple products and variations get role prices; other product types keep their own prices.', 'performant-wholesale-prices-for-woocommerce' ); ?></p>
		<?php
	}

	/**
	 * The six rules, in the order they apply.
	 *
	 * @return string[]
	 */
	private static function rules(): array {
		return array(
			__( 'A role price replaces the regular price for customers with that role.', 'performant-wholesale-prices-for-woocommerce' ),
			__( 'If the store\'s sale price is lower, the lower price applies.', 'performant-wholesale-prices-for-woocommerce' ),
			__( 'From its quantity, a quantity break replaces the role price, per cart line.', 'performant-wholesale-prices-for-woocommerce' ),
			__( 'A customer is never charged more than the store\'s current price: a role price above it is ignored.', 'performant-wholesale-prices-for-woocommerce' ),
			__( 'A customer with several dealer roles gets the lowest price.', 'performant-wholesale-prices-for-woocommerce' ),
			__( 'Coupons apply afterwards.', 'performant-wholesale-prices-for-woocommerce' ),
		);
	}

	/**
	 * The F5 worked example: who, quantity, price per unit, and why.
	 *
	 * @return string[][]
	 */
	private static function example_rows(): array {
		return array(
			array( __( 'Visitor', 'performant-wholesale-prices-for-woocommerce' ), '1', '85', __( 'The sale price is the store\'s current price', 'performant-wholesale-prices-for-woocommerce' ) ),
			array( __( 'Wholesale customer', 'performant-wholesale-prices-for-woocommerce' ), '1', '80', __( 'The role price is below the sale price', 'performant-wholesale-prices-for-woocommerce' ) ),
			array( __( 'Wholesale customer', 'performant-wholesale-prices-for-woocommerce' ), '12', '72', __( 'The break replaces the role price', 'performant-wholesale-prices-for-woocommerce' ) ),
			array( __( 'Wholesale customer, sale price changed to 70', 'performant-wholesale-prices-for-woocommerce' ), '1', '70', __( 'The sale price is lower than the role price: the lower applies', 'performant-wholesale-prices-for-woocommerce' ) ),
			array( __( 'Wholesale customer, sale price 70', 'performant-wholesale-prices-for-woocommerce' ), '12', '70', __( 'The sale price is lower than the break: the lower applies', 'performant-wholesale-prices-for-woocommerce' ) ),
			array( __( 'Wholesale customer, role price set to 120', 'performant-wholesale-prices-for-woocommerce' ), '1', '85', __( 'A role price above the store\'s current price is ignored', 'performant-wholesale-prices-for-woocommerce' ) ),
		);
	}
}
