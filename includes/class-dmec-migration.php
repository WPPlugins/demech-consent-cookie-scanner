<?php
/**
 * Upgrade short legacy identifiers without throwing away historical consent.
 *
 * All option values are copied once (never overwritten). The previous options
 * remain as a rollback snapshot. The database table rename is atomic on MySQL;
 * if it cannot complete, the plugin continues using the original table.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class DMEC_Migration {
    private const OPTION_NAMES = array(
        'pg_settings'             => 'dmec_settings',
        'pg_scan_report'          => 'dmec_scan_report',
        'pg_active_scan'          => 'dmec_active_scan',
        'pg_last_manual_scan'     => 'dmec_last_manual_scan',
        'pg_schema_version'       => 'dmec_schema_version',
        'pg_last_reset_time'      => 'dmec_last_reset_time',
        'pg_onboarding_status'    => 'dmec_onboarding_status',
        'pg_browser_scan_status'  => 'dmec_browser_scan_status',
    );

    public static function migrate_options() {
        if ( 'yes' === get_option( 'dmec_options_migrated', '' ) ) { return; }
        foreach ( self::OPTION_NAMES as $old => $new ) {
            $value = get_option( $old, null );
            // Never replace settings that may already have been changed by 1.7.4.
            if ( null !== $value && null === get_option( $new, null ) ) {
                update_option( $new, $value, false );
            }
        }
        update_option( 'dmec_options_migrated', 'yes', false );
    }

    private static function table_exists( $name ) {
        global $wpdb;
        // Both candidate names are derived from WordPress's own table prefix.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema migration must check the actual database, not a stale cache.
        return $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) );
    }

    public static function consent_table() {
        global $wpdb;
        return $wpdb->prefix . ( get_option( 'dmec_legacy_consent_table', false ) ? 'pg_consent_events' : 'dmec_consent_events' );
    }

    public static function migrate_consent_table() {
        if ( 'yes' === get_option( 'dmec_consent_table_ready', '' ) ) { return; }
        global $wpdb;
        $old = $wpdb->prefix . 'pg_consent_events';
        $new = $wpdb->prefix . 'dmec_consent_events';
        $old_exists = self::table_exists( $old );
        $new_exists = self::table_exists( $new );
        if ( ! $old_exists && $new_exists ) {
            delete_option( 'dmec_legacy_consent_table' );
            update_option( 'dmec_consent_table_ready', 'yes', false );
            return;
        }
        if ( ! $old_exists ) { return; } // Fresh installation: dbDelta creates the new table during activation.
        if ( ! $new_exists ) {
            // RENAME TABLE moves rows and indexes together atomically, retaining IDs,
            // receipt hashes and integrity HMACs without JSON re-encoding.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time migration of this plugin's own consent-history table; identifier placeholders prevent SQL injection.
            $wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $old, $new ) );
            $old_exists = self::table_exists( $old );
            $new_exists = self::table_exists( $new );
        }
        if ( ! $old_exists && $new_exists ) {
            delete_option( 'dmec_legacy_consent_table' );
            update_option( 'dmec_consent_table_ready', 'yes', false );
        } else {
            // Rename rejected, or two tables exist: never silently switch to an
            // empty table or merge histories that could contain duplicate IDs.
            update_option( 'dmec_legacy_consent_table', 1, false );
        }
    }

    public static function migrate_cron() {
        if ( 'yes' === get_option( 'dmec_cron_migrated', '' ) ) { return; }
        foreach ( array(
            'pg_scheduled_scan' => 'dmec_scheduled_scan',
            'pg_purge_logs'     => 'dmec_purge_logs',
        ) as $old => $new ) {
            if ( ! wp_next_scheduled( $new ) ) {
                $when = wp_next_scheduled( $old );
                wp_schedule_event( $when ? max( time() + 1, $when ) : time() + HOUR_IN_SECONDS, 'daily', $new );
            }
            if ( wp_next_scheduled( $new ) ) { wp_clear_scheduled_hook( $old ); }
        }
        if ( get_option( 'dmec_active_scan', false ) && ! wp_next_scheduled( 'dmec_continue_scan' ) ) {
            wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'dmec_continue_scan' );
        }
        if ( ! get_option( 'dmec_active_scan', false ) || wp_next_scheduled( 'dmec_continue_scan' ) ) {
            wp_clear_scheduled_hook( 'pg_continue_scan' );
        }
        if ( wp_next_scheduled( 'dmec_scheduled_scan' ) && wp_next_scheduled( 'dmec_purge_logs' ) ) {
            update_option( 'dmec_cron_migrated', 'yes', false );
        }
    }
}
