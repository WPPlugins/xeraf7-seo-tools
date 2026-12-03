<?php
/**
 * Runs when the plugin is deleted. Removes data only if the admin opted in.
 *
 * @package XeraF7SEOTools
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$ttseo_settings = get_option( 'ttseo_settings', array() );

if ( is_array( $ttseo_settings ) && ! empty( $ttseo_settings['wipe_on_delete'] ) ) {
	global $wpdb;
	foreach ( array( 'rules', 'log', 'daily' ) as $ttseo_t ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'ttseo_' . $ttseo_t ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables.
	}
	delete_option( 'ttseo_settings' );
	delete_option( 'ttseo_db_version' );
	delete_option( 'ttseo_rule_count' );
	delete_option( 'ttseo_empty_defaults_done' );
	delete_transient( 'ttseo_log_count' );
}

wp_clear_scheduled_hook( 'ttseo_daily_cleanup' );
