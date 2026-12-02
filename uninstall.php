<?php
/**
 * Privacy-preserving default: uninstall does not delete historical data silently.
 * Explicitly define DMEC_DELETE_DATA_ON_UNINSTALL to true in wp-config.php to purge plugin data on uninstall.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }
$dmec_delete_data = ( defined( 'DMEC_DELETE_DATA_ON_UNINSTALL' ) && true === DMEC_DELETE_DATA_ON_UNINSTALL ) ||
    ( defined( 'PG_DELETE_DATA_ON_UNINSTALL' ) && true === PG_DELETE_DATA_ON_UNINSTALL );
if ( ! $dmec_delete_data ) { return; }
global $wpdb;
// The explicit uninstall opt-in permits removing only the plugin-owned audit table.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall opt-in explicitly removes this plugin-owned table only.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'dmec_consent_events' ) );
// Clean up the old table too if a rename was blocked, but only with explicit opt-in.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall opt-in explicitly removes this plugin-owned legacy table only.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'pg_consent_events' ) );
delete_option( 'dmec_settings' );
delete_option( 'dmec_scan_report' );
delete_option( 'dmec_active_scan' );
delete_option( 'dmec_last_manual_scan' );
wp_clear_scheduled_hook( 'dmec_continue_scan' );
delete_option( 'dmec_schema_version' );

delete_option( 'dmec_last_reset_time' );
delete_option( 'dmec_onboarding_status' );

delete_option( 'dmec_browser_scan_status' );

delete_option( 'pg_settings' ); // Legacy rollback copy; explicit uninstall purge only.
delete_option( 'pg_scan_report' ); // Legacy rollback copy; explicit uninstall purge only.
delete_option( 'pg_active_scan' ); // Legacy rollback copy; explicit uninstall purge only.
delete_option( 'pg_last_manual_scan' ); // Legacy rollback copy; explicit uninstall purge only.
delete_option( 'pg_schema_version' ); // Legacy rollback copy; explicit uninstall purge only.
delete_option( 'pg_last_reset_time' ); // Legacy rollback copy; explicit uninstall purge only.
delete_option( 'pg_onboarding_status' ); // Legacy rollback copy; explicit uninstall purge only.
delete_option( 'pg_browser_scan_status' ); // Legacy rollback copy; explicit uninstall purge only.
delete_option( 'dmec_options_migrated' );
delete_option( 'dmec_cron_migrated' );
delete_option( 'dmec_consent_table_ready' );
delete_option( 'dmec_legacy_consent_table' );
wp_clear_scheduled_hook( 'pg_continue_scan' );
wp_clear_scheduled_hook( 'pg_scheduled_scan' );
wp_clear_scheduled_hook( 'pg_purge_logs' );
