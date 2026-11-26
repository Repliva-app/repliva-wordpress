<?php
/**
 * Plugin Name:       Repliva Chat
 * Plugin URI:        https://repliva.app
 * Description:       Add the Repliva AI chat to your site: a floating chat bubble, an inline chat block and shortcode, signed-in visitor identity and WooCommerce cart context.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Repliva
 * Author URI:        https://repliva.app
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       repliva
 * Domain Path:       /languages
 *
 * @package Repliva
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'REPLIVA_VERSION', '0.1.0' );
define( 'REPLIVA_FILE', __FILE__ );
define( 'REPLIVA_DIR', plugin_dir_path( __FILE__ ) );
define( 'REPLIVA_URL', plugin_dir_url( __FILE__ ) );

/*
 * The Repliva service this plugin talks to. Fixed per plugin release, not a
 * setting; a developer may define it in wp-config.php to test against a local
 * Repliva.
 */
if ( ! defined( 'REPLIVA_BASE_URL' ) ) {
	define( 'REPLIVA_BASE_URL', 'https://repliva.app' );
}

require_once REPLIVA_DIR . 'includes/functions.php';
require_once REPLIVA_DIR . 'includes/class-repliva-settings.php';
require_once REPLIVA_DIR . 'includes/class-repliva-frontend.php';
require_once REPLIVA_DIR . 'includes/class-repliva-embed.php';
require_once REPLIVA_DIR . 'includes/class-repliva-woocommerce.php';
require_once REPLIVA_DIR . 'includes/class-repliva-orders.php';

Repliva_Settings::init();
Repliva_Frontend::init();
Repliva_Embed::init();
Repliva_WooCommerce::init();
Repliva_Orders::init();

register_activation_hook( __FILE__, 'repliva_activate' );
register_deactivation_hook( __FILE__, 'repliva_deactivate' );

/**
 * On activation, ask for rewrite rules to be rebuilt (the My Account endpoint).
 */
function repliva_activate() {
	update_option( 'repliva_flush_rewrite', 1, false );
}

/**
 * On deactivation, drop our rewrite endpoint.
 */
function repliva_deactivate() {
	flush_rewrite_rules( false );
}
