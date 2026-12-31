<?php
/**
 * Removes the settings of this plugin when it is deleted. Orders, subscriptions and memberships stay in Paid Memberships Pro,
 * because they are the history of your members.
 *
 * @package Blokbay_PMPro
 * @license GPL-2.0-or-later
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( is_multisite() ) {
	$blokbay_pmpro_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $blokbay_pmpro_site_ids as $blokbay_pmpro_site_id ) {
		switch_to_blog( (int) $blokbay_pmpro_site_id );
		delete_option( 'blokbay_pmpro' );
		delete_option( 'blokbay_pmpro_connected' );
		delete_option( 'blokbay_pmpro_webhook_ok' );
		delete_option( 'blokbay_pmpro_coins' );
		delete_transient( 'blokbay_pmpro_connect_status' );
		delete_transient( 'blokbay_pmpro_account' );
		wp_clear_scheduled_hook( 'blokbay_pmpro_renewals' );
		restore_current_blog();
	}
} else {
	delete_option( 'blokbay_pmpro' );
	delete_option( 'blokbay_pmpro_connected' );
	delete_option( 'blokbay_pmpro_webhook_ok' );
	delete_option( 'blokbay_pmpro_coins' );
	delete_transient( 'blokbay_pmpro_connect_status' );
	delete_transient( 'blokbay_pmpro_account' );
	wp_clear_scheduled_hook( 'blokbay_pmpro_renewals' );
}

require_once __DIR__ . '/includes/class-blokbay-pmpro-chat.php';
Blokbay_PMPro_Chat::uninstall( WP_UNINSTALL_PLUGIN );
