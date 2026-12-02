<?php
/**
 * Plugin Name: Demech Consent — Cookie Banner & Scanner
 * Description: Consent-first WordPress privacy manager with configurable blocking, evidence-rich cookie inventory, Google Consent Mode v2, and same-site scanning.
 * Version: 1.7.9
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Demech Tech
 * Author URI: https://demechtech.com
 * License: GPL-2.0-or-later
 * Text Domain: demech-consent-cookie-scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'DMEC_VERSION', '1.7.9' );
define( 'DMEC_FILE', __FILE__ );
define( 'DMEC_PATH', plugin_dir_path( __FILE__ ) );
define( 'DMEC_URL', plugin_dir_url( __FILE__ ) );

require_once DMEC_PATH . 'includes/class-dmec-migration.php';

// WordPress.org loads the plugin's language packs automatically through Text Domain.

require_once DMEC_PATH . 'includes/class-dmec-language.php';
require_once DMEC_PATH . 'includes/class-dmec-settings.php';
require_once DMEC_PATH . 'includes/class-dmec-theme.php';
require_once DMEC_PATH . 'includes/class-dmec-reminders.php';
require_once DMEC_PATH . 'includes/class-dmec-onboarding.php';
require_once DMEC_PATH . 'includes/class-dmec-catalog.php';
require_once DMEC_PATH . 'includes/class-dmec-explain.php';
require_once DMEC_PATH . 'includes/class-dmec-consent.php';
require_once DMEC_PATH . 'includes/class-dmec-blocker.php';
require_once DMEC_PATH . 'includes/class-dmec-scanner.php';
require_once DMEC_PATH . 'includes/class-dmec-scan-queue.php';
require_once DMEC_PATH . 'includes/class-dmec-browser-audit.php';
require_once DMEC_PATH . 'includes/class-dmec-browser-walk.php';
require_once DMEC_PATH . 'includes/class-dmec-declaration.php';
require_once DMEC_PATH . 'includes/class-dmec-privacy.php';
require_once DMEC_PATH . 'includes/class-dmec-region.php';
require_once DMEC_PATH . 'includes/class-dmec-network.php';
require_once DMEC_PATH . 'includes/class-dmec-insights.php';
require_once DMEC_PATH . 'includes/class-dmec-admin.php';

register_activation_hook( __FILE__, function () {
    DMEC_Migration::migrate_options();
    DMEC_Migration::migrate_consent_table();
    DMEC_Migration::migrate_cron();
    DMEC_Onboarding::initialize_on_activation();
    DMEC_Consent::install();
    DMEC_Privacy::install();
    update_option( 'dmec_schema_version', DMEC_VERSION, false );
    if ( ! wp_next_scheduled( 'dmec_scheduled_scan' ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'dmec_scheduled_scan' );
    }
    if ( ! wp_next_scheduled( 'dmec_purge_logs' ) ) {
        wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'dmec_purge_logs' );
    }
} );

register_deactivation_hook( __FILE__, function () {
    wp_clear_scheduled_hook( 'dmec_scheduled_scan' );
    wp_clear_scheduled_hook( 'dmec_purge_logs' );
    wp_clear_scheduled_hook( 'dmec_continue_scan' );
} );

add_action( 'plugins_loaded', function () {
    DMEC_Migration::migrate_options();
    DMEC_Migration::migrate_consent_table();
    DMEC_Migration::migrate_cron();
    // In Multisite, each subsite must initialize its own tables and cron hooks.
    // This is lazy on the first site visit to avoid network-wide timeouts on activation.
    $needs_upgrade = get_option( 'dmec_schema_version' ) !== DMEC_VERSION;
    if ( $needs_upgrade && ( is_admin() || is_multisite() ) ) {
        if ( version_compare( (string) get_option( 'dmec_schema_version', '0' ), '1.6.3', '<' ) ) {
            DMEC_Catalog::migrate_unknown_classifications();
        }
        DMEC_Onboarding::migrate_existing_installation();
        DMEC_Consent::install();
        DMEC_Privacy::install();
        update_option( 'dmec_schema_version', DMEC_VERSION, false );
        if ( is_multisite() ) {
            if ( ! wp_next_scheduled( 'dmec_scheduled_scan' ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'dmec_scheduled_scan' ); }
            if ( ! wp_next_scheduled( 'dmec_purge_logs' ) ) { wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'dmec_purge_logs' ); }
        }
    }
    DMEC_Consent::init();
    DMEC_Blocker::init();
    DMEC_Scanner::init();
    DMEC_Scan_Queue::init();
    DMEC_Browser_Walk::init();
    DMEC_Network::init();
    DMEC_Declaration::init();
    DMEC_Privacy::init();
    if ( is_admin() ) {
        DMEC_Admin::init();
    }
}, 1 );
