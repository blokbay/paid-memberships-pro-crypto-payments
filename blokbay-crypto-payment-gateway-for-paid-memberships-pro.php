<?php
/**
 * Plugin Name:       Blokbay Crypto Payment Gateway for Paid Memberships Pro – Decentralized USDT & USDC
 * Plugin URI:        https://blokbay.com/crypto-payment-gateway
 * Description:       Decentralized Crypto Payment Gateway. Sell memberships and recurring subscriptions in crypto with Paid Memberships Pro: USDT, USDC, ETH, BTC and SOL paid straight to your wallet. Renewals are paid with a "Pay now" link, never charged automatically. 1% per payment.
 * Version:           1.2.0
 * Requires at least: 6.7
 * Requires PHP:      7.4
 * Author:            Blokbay
 * Author URI:        https://blokbay.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       blokbay-crypto-payment-gateway-for-paid-memberships-pro
 * Domain Path:       /languages
 *
 * @package Blokbay_PMPro
 */

defined( 'ABSPATH' ) || exit;

define( 'BLOKBAY_PMPRO_VERSION', '1.2.0' );
define( 'BLOKBAY_PMPRO_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-blokbay-pmpro-api.php';
require_once __DIR__ . '/includes/class-blokbay-pmpro-connect.php';
require_once __DIR__ . '/includes/class-blokbay-pmpro-settings.php';
require_once __DIR__ . '/includes/class-blokbay-pmpro-payments.php';
require_once __DIR__ . '/includes/class-blokbay-pmpro-renewals.php';

/**
 * One-click connection to Blokbay and status panel (payment settings of Paid Memberships Pro).
 */
function blokbay_pmpro_connect_init() {
	Blokbay_PMPro_Connect::init(
		array(
			'capability'   => 'manage_options',
			'settings_url' => admin_url( 'admin.php?page=pmpro-paymentsettings&edit_gateway=blokbay' ),
			'webhook_url'  => Blokbay_PMPro_Settings::webhook_url(),
			'get'          => array( 'Blokbay_PMPro_Settings', 'connection_settings' ),
			'save'         => array( 'Blokbay_PMPro_Settings', 'save_connection' ),
		)
	);
}
add_action( 'init', 'blokbay_pmpro_connect_init', 2 );

/**
 * Loads the gateway class once Paid Memberships Pro is loaded (the class name PMProGateway_blokbay is required by Paid Memberships Pro,
 * which builds the class name from the gateway id).
 */
function blokbay_pmpro_boot() {
	if ( ! class_exists( 'PMProGateway' ) ) {
		add_action( 'admin_notices', 'blokbay_pmpro_missing_notice' );
		return;
	}
	require_once __DIR__ . '/includes/class-pmprogateway-blokbay.php';
	add_action( 'init', array( 'PMProGateway_blokbay', 'init' ) );
	Blokbay_PMPro_Payments::instance();
	Blokbay_PMPro_Renewals::instance();
	require_once __DIR__ . '/includes/class-blokbay-pmpro-chat.php';
	Blokbay_PMPro_Chat::init( __FILE__, BLOKBAY_PMPRO_VERSION );
}
add_action( 'plugins_loaded', 'blokbay_pmpro_boot', 20 );

/**
 * One line under the settings of the plugin, with the link to the settings of the optional chat button.
 */
function blokbay_pmpro_chat_row() {
	if ( ! current_user_can( Blokbay_PMPro_Chat::CAPABILITY ) ) {
		return;
	}
	echo '<p id="blokbay-chat-row"><strong>' . esc_html__( 'Chat button', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ) . ':</strong> ' . esc_html__( 'Give your customers a private way to write to you. It is optional and off until you turn it on.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ) . ' <a href="' . esc_url( Blokbay_PMPro_Chat::settings_url() ) . '">' . esc_html__( 'Set up the chat button', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ) . '</a></p>';
}

/**
 * Notice shown when Paid Memberships Pro is not active.
 */
function blokbay_pmpro_missing_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'Blokbay Crypto Payment Gateway for Paid Memberships Pro needs the Paid Memberships Pro plugin. Install and activate it to accept crypto payments for your memberships.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ) . '</p></div>';
}

/**
 * Schedules the hourly renewal check on activation.
 */
function blokbay_pmpro_activate() {
	if ( ! wp_next_scheduled( 'blokbay_pmpro_renewals' ) ) {
		wp_schedule_event( time() + 300, 'hourly', 'blokbay_pmpro_renewals' );
	}
}
register_activation_hook( __FILE__, 'blokbay_pmpro_activate' );

/**
 * Removes the scheduled renewal check on deactivation.
 */
function blokbay_pmpro_deactivate() {
	wp_clear_scheduled_hook( 'blokbay_pmpro_renewals' );
}
register_deactivation_hook( __FILE__, 'blokbay_pmpro_deactivate' );

/**
 * Adds a "Settings" link on the Plugins screen (Memberships > Settings > Payment Gateways).
 *
 * @param array $links Action links.
 * @return array
 */
function blokbay_pmpro_action_links( $links ) {
	$url = admin_url( 'admin.php?page=pmpro-paymentsettings&edit_gateway=blokbay' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'blokbay_pmpro_action_links' );
