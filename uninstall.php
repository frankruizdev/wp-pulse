<?php
/**
 * WP Pulse uninstall routine.
 *
 * Removes cached audit post meta, options, and transients cleanly on plugin deletion.
 *
 * @package WpPulse
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_post_meta_by_key( '_wp_pulse_audit_cache' );
delete_option( 'wp_pulse_summary_epoch' );

global $wpdb;

if ( $wpdb instanceof wpdb ) {
	$wp_pulse_transient_like         = $wpdb->esc_like( '_transient_wp_pulse_' ) . '%';
	$wp_pulse_transient_timeout_like = $wpdb->esc_like( '_transient_timeout_wp_pulse_' ) . '%';

	$wp_pulse_sql = $wpdb->prepare(
		'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
		$wpdb->options,
		$wp_pulse_transient_like,
		$wp_pulse_transient_timeout_like
	);

	if ( is_string( $wp_pulse_sql ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared directly above with %i/%s placeholders.
		$wpdb->query( $wp_pulse_sql );
	}
}
