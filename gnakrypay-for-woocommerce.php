<?php
/**
 * Plugin Name:       GnakryPay for WooCommerce
 * Plugin URI:        https://gnakrypay.com
 * Description:       Encaissez en Orange Money, MTN MoMo et par carte avec GnakryPay.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * Author:            GnakryPay
 * License:           GPL-2.0-or-later
 * Text Domain:       gnakrypay-for-woocommerce
 * Domain Path:       /languages
 *
 * @package GnakryPay_Woo
 */

defined( 'ABSPATH' ) || exit;

define( 'GNAKRYPAY_WOO_VERSION', '0.1.0' );
define( 'GNAKRYPAY_WOO_FILE', __FILE__ );
define( 'GNAKRYPAY_WOO_DIR', plugin_dir_path( __FILE__ ) );
define( 'GNAKRYPAY_WOO_URL', plugin_dir_url( __FILE__ ) );

// Le SDK est livré dans le zip (vendor/ ou lib/, voir bin/build.sh).
$gnakrypay_autoload = file_exists( GNAKRYPAY_WOO_DIR . 'vendor/autoload.php' ) ? GNAKRYPAY_WOO_DIR . 'vendor/autoload.php' : '';
if ( '' === $gnakrypay_autoload ) {
	add_action( 'admin_notices', static function () {
		echo '<div class="notice notice-error"><p>GnakryPay for WooCommerce : dépendances manquantes (vendor/autoload.php).</p></div>';
	} );
	return;
}
require_once $gnakrypay_autoload;

foreach ( array( 'Contracts', 'class-payment-applier', 'class-settings', 'class-reference', 'class-event-processor', 'class-wc-adapters', 'class-rest-controller', 'class-plugin' ) as $gnakrypay_file ) {
	require_once GNAKRYPAY_WOO_DIR . 'includes/' . $gnakrypay_file . '.php';
}

add_action(
	'plugins_loaded',
	static function () {
		load_plugin_textdomain( 'gnakrypay-for-woocommerce', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		require_once GNAKRYPAY_WOO_DIR . 'includes/class-gateway.php';
		GnakryPay_Woo\Plugin::instance()->init();
	}
);

register_deactivation_hook( __FILE__, array( 'GnakryPay_Woo\Plugin', 'deactivate' ) );
