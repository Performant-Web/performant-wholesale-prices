<?php
/**
 * Plugin Name:       Performant Wholesale Prices for WooCommerce
 * Description:       A price for each customer role and quantity price breaks, with the regular price never touched; optionally hide prices until login.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * WC requires at least: 11.2
 * WC tested up to:     11.4.1
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-wholesale-prices-for-woocommerce
 *
 * @package Performant\WholesalePrices
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFWHOLE_VERSION', '0.1.0' );
define( 'PERFWHOLE_FILE', __FILE__ );
define( 'PERFWHOLE_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\WholesalePrices\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\WholesalePrices\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\WholesalePrices\Autoloader::register( __DIR__ . '/src' );
require_once __DIR__ . '/src/functions.php';

add_action( 'plugins_loaded', array( Performant\WholesalePrices\Plugin::class, 'boot' ) );
