<?php
/**
 * Plugin Name:       apifirme for WooCommerce
 * Description:       Cumpărături pe firmă: clientul scrie CUI-ul, iar denumirea, numărul din registrul comerțului și adresa firmei se completează singure, din datele oficiale (ANAF, ONRC) prin apifirme.dev.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Cubus Arts S.R.L.
 * Author URI:        https://apifirme.dev
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       apifirme-for-woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   11.3
 *
 * @package Apifirme_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'APIFIRME_WC_VERSION', '0.1.0' );
define( 'APIFIRME_WC_FILE', __FILE__ );
define( 'APIFIRME_WC_DIR', plugin_dir_path( __FILE__ ) );

require_once APIFIRME_WC_DIR . 'includes/class-apifirme-cui.php';
require_once APIFIRME_WC_DIR . 'includes/class-apifirme-company.php';
require_once APIFIRME_WC_DIR . 'includes/class-apifirme-client.php';
require_once APIFIRME_WC_DIR . 'includes/class-apifirme-settings.php';
require_once APIFIRME_WC_DIR . 'includes/class-apifirme-checkout.php';

// The orders table of its own (HPOS): the plugin reads and writes order meta
// through the order object only, so it works with either storage.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', APIFIRME_WC_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		Apifirme_Settings::init();
		Apifirme_Checkout::init();
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		$url = admin_url( 'admin.php?page=wc-settings&tab=advanced&section=apifirme' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Setări', 'apifirme-for-woocommerce' ) . '</a>' );
		return $links;
	}
);
