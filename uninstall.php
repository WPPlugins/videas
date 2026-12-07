<?php
/**
 * Désinstallation : purge les données du plugin.
 *
 * @package Videas
 */

// Appelé uniquement par WordPress lors de la suppression du plugin.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'videas_settings' );
// The media count the plugin's page shows (Videas_Settings::MEDIA_COUNT_TRANSIENT).
delete_transient( 'videas_media_count' );

global $wpdb;

// Each user's pending connection is a transient, videas_connect_pending_<user_id>;
// videas_oauth_state_<user_id> goes too, which an install that ran the OAuth
// sign-in may still hold. The names carry the user, so they are looked up in
// the database before being deleted.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- aucune API WordPress ne liste les transients par préfixe.
$videas_transients = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_videas_connect_pending_' ) . '%',
		$wpdb->esc_like( '_transient_videas_oauth_state_' ) . '%'
	)
);

foreach ( $videas_transients as $videas_option_name ) {
	// delete_transient() plutôt que delete_option() : purge aussi le timeout
	// associé et l'éventuel cache objet externe.
	delete_transient( substr( $videas_option_name, strlen( '_transient_' ) ) );
}
