<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class DMEC_Admin {
    private static $pages = array( 'overview', 'banner', 'services', 'scanner', 'declaration', 'privacy', 'logs', 'diagnostics', 'developers' );

    public static function init() {
        add_action( 'admin_init', array( __CLASS__, 'redirect_legacy_menu' ), 0 );
        add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
        add_filter( 'submenu_file', array( __CLASS__, 'selected_submenu' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
        add_action( 'admin_notices', array( 'DMEC_Reminders', 'notice' ) );
        foreach ( array( 'save_settings', 'save_scan_settings', 'save_services', 'add_service', 'delete_service', 'run_scan', 'activate_detected', 'save_cookie_categories', 'erase_visitor', 'export_logs', 'reset_plugin', 'setup_action' ) as $action ) {
            add_action( 'admin_post_dmec_' . $action, array( __CLASS__, $action ) );
        }
        // Preview is an isolated, read-only document served via WordPress' asset APIs.
        // Both hooks are required: iframe sandboxing can withhold WP auth cookies.
        add_action( 'wp_ajax_dmec_preview', array( __CLASS__, 'preview_frame' ) );
        add_action( 'wp_ajax_nopriv_dmec_preview', array( __CLASS__, 'preview_frame' ) );
        add_action( 'wp_ajax_dmec_run_scan', array( __CLASS__, 'ajax_scan' ) );
        add_action( 'wp_ajax_dmec_scan_start', array( __CLASS__, 'ajax_scan_start' ) );
        add_action( 'wp_ajax_dmec_scan_batch', array( __CLASS__, 'ajax_scan_batch' ) );
        add_action( 'wp_ajax_dmec_scan_browser', array( __CLASS__, 'ajax_scan_browser' ) );
    }

    /** Keep old bookmarked admin links working after the public name and menu slug change. */
    public static function redirect_legacy_menu() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This is a read-only navigation redirect, not a settings action.
        if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['page'] ) || ! is_string( $_GET['page'] ) ) { return; }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This is a read-only navigation redirect, not a settings action.
        $page = sanitize_key( wp_unslash( $_GET['page'] ) );
        $slugs = array(
            'privacy-gate' => 'demech-consent-cookie-scanner',
            'privacy-gate-banner' => 'demech-consent-cookie-scanner-banner',
            'privacy-gate-scanner' => 'demech-consent-cookie-scanner-scanner',
            'privacy-gate-cookies' => 'demech-consent-cookie-scanner-cookies',
            'privacy-gate-privacy' => 'demech-consent-cookie-scanner-privacy',
            'privacy-gate-developers' => 'demech-consent-cookie-scanner-developers',
        );
        if ( ! isset( $slugs[ $page ] ) ) { return; }
        $target = admin_url( 'admin.php?page=' . $slugs[ $page ] );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preserving a validated view-selection parameter only.
        if ( isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preserving a validated view-selection parameter only.
            $tab = sanitize_key( wp_unslash( $_GET['tab'] ) );
            if ( in_array( $tab, array( 'overview', 'banner', 'scanner', 'declaration', 'privacy', 'developers' ), true ) ) {
                $target = add_query_arg( 'tab', $tab, $target );
            }
        }
        wp_safe_redirect( $target, 302 );
        exit;
    }

    /** Public WordPress submenus; technical tracking rules stay inside Developers. */
    private static function submenu_tabs() {
        return array(
            'demech-consent-cookie-scanner' => 'overview',
            'demech-consent-cookie-scanner-banner' => 'banner',
            'demech-consent-cookie-scanner-scanner' => 'scanner',
            'demech-consent-cookie-scanner-cookies' => 'declaration',
            'demech-consent-cookie-scanner-privacy' => 'privacy',
            'demech-consent-cookie-scanner-developers' => 'developers',
        );
    }

    public static function menu() {
        $icon = file_get_contents( DMEC_PATH . 'assets/img/cookie-menu.svg' );
        add_menu_page( 'Demech Consent', 'Demech Consent', 'manage_options', 'demech-consent-cookie-scanner', array( __CLASS__, 'page' ),
            'data:image/svg+xml;base64,' . base64_encode( $icon ), 66 );
        $labels = array(
            'demech-consent-cookie-scanner' => __( 'Home', 'demech-consent-cookie-scanner' ),
            'demech-consent-cookie-scanner-banner' => __( 'Cookie banner', 'demech-consent-cookie-scanner' ),
            'demech-consent-cookie-scanner-scanner' => __( 'Cookie scan', 'demech-consent-cookie-scanner' ),
            'demech-consent-cookie-scanner-cookies' => __( 'Cookie list', 'demech-consent-cookie-scanner' ),
            'demech-consent-cookie-scanner-privacy' => __( 'Privacy requests', 'demech-consent-cookie-scanner' ),
            'demech-consent-cookie-scanner-developers' => __( 'Developers', 'demech-consent-cookie-scanner' ),
        );
        foreach ( self::submenu_tabs() as $slug => $tab ) {
            add_submenu_page( 'demech-consent-cookie-scanner', 'Demech Consent — ' . $labels[ $slug ], $labels[ $slug ],
                'manage_options', $slug, array( __CLASS__, 'page' ) );
        }
    }

    /** Select the correct submenu when following an older ?tab= URL. */
    public static function selected_submenu( $submenu_file ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page navigation/display only; no state mutation, and protected actions have separate nonce checks.
        if ( empty( $_GET['page'] ) || 'demech-consent-cookie-scanner' !== sanitize_key( wp_unslash( $_GET['page'] ) ) || empty( $_GET['tab'] ) ) {
            return $submenu_file;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page navigation/display only; no state mutation, and protected actions have separate nonce checks.
        $tab = sanitize_key( wp_unslash( $_GET['tab'] ) );
        $slug = array_search( $tab, self::submenu_tabs(), true );
        return $slug ? $slug : $submenu_file;
    }

    public static function assets( $hook ) {
        if ( 'toplevel_page_demech-consent-cookie-scanner' !== $hook && 0 !== strpos( $hook, 'demech-consent-cookie-scanner_page_demech-consent-cookie-scanner-' ) ) { return; }
        wp_enqueue_style( 'dmec-admin', DMEC_URL . 'assets/css/admin.css', array(), DMEC_VERSION );
        wp_enqueue_script( 'dmec-admin', DMEC_URL . 'assets/js/admin.js', array(), DMEC_VERSION, true );
        $languages = DMEC_Settings::language_options();
        $labels = self::translation_labels();
        $config = array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( 'dmec_ajax_scan' ),
            'scanInProgress' => __( 'Scanning public pages…', 'demech-consent-cookie-scanner' ),
            /* translators: %1$d: pages checked; %2$d: total pages to check. */
            'scanPagesProgress' => __( 'Checking pages: %1$d of %2$d', 'demech-consent-cookie-scanner' ),
            /* translators: %1$d: pages checked in the browser; %2$d: number of browser pages. */
            'scanBrowserProgress' => __( 'Checking scripts and cookies in your browser: %1$d of %2$d pages', 'demech-consent-cookie-scanner' ),
            'scanBrowserLimit' => __( 'The browser check could not finish.', 'demech-consent-cookie-scanner' ),
            'scanError' => __( 'Scan failed', 'demech-consent-cookie-scanner' ),
            'scanErrorPrefix' => __( 'Scan could not complete: ', 'demech-consent-cookie-scanner' ),
            'languageNames' => $languages,
            'translationLabels' => $labels,
            'defaultCopy' => DMEC_Settings::defaults_for_locale( 'en_US' ),
            'greekCopy' => DMEC_Settings::defaults_for_locale( 'el' ),
            'baseLanguage' => DMEC_Language::code( DMEC_Settings::base_locale() ),
            'previewCopies' => self::built_in_preview_copies(),
            'previewStrings' => self::built_in_preview_strings(),
            'removeLanguage' => __( 'Remove language', 'demech-consent-cookie-scanner' ),
            'previewBase' => __( 'Main language', 'demech-consent-cookie-scanner' ),
            'wizardSummary' => self::wizard_summary(),
            'wizardNoScan' => __( 'No pages have been scanned yet. You can still continue and return to scanning later.', 'demech-consent-cookie-scanner' ),
            /* translators: %1$d: public pages scanned; %2$d: detected cookies. */
            'wizardCounts' => __( 'Pages checked: %1$d · Cookies found: %2$d', 'demech-consent-cookie-scanner' ),
            'wizardNoFlags' => __( 'No findings currently need review. This does not prove the website is compliant.', 'demech-consent-cookie-scanner' ),
            'wizardScanDone' => __( 'Scan completed. Review the results below.', 'demech-consent-cookie-scanner' ),
            'adminBase' => admin_url( 'admin.php?page=demech-consent-cookie-scanner' ),
            'wizardReview' => __( 'Review', 'demech-consent-cookie-scanner' ),
            'browserNoPages' => __( 'The page scan finished, but none of the public pages could be opened for browser inspection. Check the page scan results.', 'demech-consent-cookie-scanner' ),
            'browserOriginError' => __( 'Browser inspection could not start. Check that the WordPress admin and public site use the same domain and HTTPS setting.', 'demech-consent-cookie-scanner' ),
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page navigation/display only; no state mutation, and protected actions have separate nonce checks.
            'browserReturned' => isset( $_GET['dmec_browser_finished'] ) && is_scalar( $_GET['dmec_browser_finished'] ) && '1' === sanitize_key( wp_unslash( $_GET['dmec_browser_finished'] ) ),
        );
        wp_add_inline_script( 'dmec-admin', 'window.DMECAdmin = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
    }

    private static function built_in_preview_copies() {
        $out = array();
        foreach ( DMEC_Language::supported() as $lang ) { $out[ $lang ] = DMEC_Language::copy( $lang ); }
        return $out;
    }
    private static function built_in_preview_strings() {
        $out = array();
        foreach ( DMEC_Language::supported() as $lang ) { $out[ $lang ] = DMEC_Language::strings( $lang ); }
        return $out;
    }

    private static function authorize() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied', 'demech-consent-cookie-scanner' ), '', array( 'response' => 403 ) );
        }
    }

    private static function redirect( $tab, $notice = 'saved' ) {
        wp_safe_redirect( add_query_arg( array( 'page' => 'demech-consent-cookie-scanner', 'tab' => $tab, 'dmec_notice' => $notice ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public static function save_settings() {
        self::authorize();
        check_admin_referer( 'dmec_save_settings' );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Authorized, nonce-checked input is unslashed and validated in DMEC_Settings/DMEC_Catalog or the allowed-category loop.
        DMEC_Settings::save( isset( $_POST['pg'] ) && is_array( $_POST['pg'] ) ? $_POST['pg'] : array() );
        self::redirect( 'banner' );
    }

    public static function save_scan_settings() {
        self::authorize();
        check_admin_referer( 'dmec_save_scan_settings' );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Authorized, nonce-checked input is unslashed and validated in DMEC_Settings/DMEC_Catalog or the allowed-category loop.
        $input = isset( $_POST['pg'] ) && is_array( $_POST['pg'] ) ? $_POST['pg'] : array();
        $current = DMEC_Settings::get();
        $current['scan_enabled'] = ! empty( $input['scan_enabled'] ) ? 1 : 0;
        $current['scan_sitemap'] = ! empty( $input['scan_sitemap'] ) ? 1 : 0;
        $current['scan_max_pages'] = isset( $input['scan_max_pages'] ) ? min( 2000, max( 50, absint( $input['scan_max_pages'] ) ) ) : 1000;
        $current['scan_extra_urls'] = isset( $input['scan_extra_urls'] ) ? substr( sanitize_textarea_field( wp_unslash( $input['scan_extra_urls'] ) ), 0, 3000 ) : '';
        $interval = isset( $input['scan_reminder_days'] ) ? absint( $input['scan_reminder_days'] ) : 30;
        $current['scan_reminder_days'] = in_array( $interval, array( 0, 7, 14, 30, 60, 90 ), true ) ? $interval : 30;
        update_option( DMEC_Settings::OPTION, $current, false );
        self::redirect( 'scanner' );
    }

    public static function save_services() {
        self::authorize();
        check_admin_referer( 'dmec_save_services' );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Authorized, nonce-checked input is unslashed and validated in DMEC_Settings/DMEC_Catalog or the allowed-category loop.
        $input = isset( $_POST['services'] ) && is_array( $_POST['services'] ) ? $_POST['services'] : array();
        $services = array();
        foreach ( array_slice( $input, 0, 60 ) as $entry ) {
            if ( ! is_array( $entry ) ) { continue; }
            $item = DMEC_Catalog::sanitize_service( $entry );
            if ( $item['id'] && $item['name'] && ( $item['patterns'] || $item['handles'] ) ) { $services[ $item['id'] ] = $item; }
        }
        if ( $services ) {
            $settings = DMEC_Settings::get();
            $settings['services'] = array_values( $services );
            update_option( DMEC_Settings::OPTION, $settings, false );
        }
        self::redirect( 'services' );
    }

    public static function add_service() {
        self::authorize();
        check_admin_referer( 'dmec_add_service' );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Authorized, nonce-checked input is unslashed and validated in DMEC_Settings/DMEC_Catalog or the allowed-category loop.
        $data = isset( $_POST['service'] ) && is_array( $_POST['service'] ) ? $_POST['service'] : array();
        $data['id'] = sanitize_title( isset( $data['name'] ) ? wp_unslash( $data['name'] ) : '' );
        $item = DMEC_Catalog::sanitize_service( $data );
        if ( ! $item['id'] || ! $item['name'] || ( ! $item['patterns'] && ! $item['handles'] ) ) { self::redirect( 'services', 'invalid' ); }
        $settings = DMEC_Settings::get();
        foreach ( $settings['services'] as $entry ) {
            if ( $entry['id'] === $item['id'] ) { self::redirect( 'services', 'exists' ); }
        }
        $settings['services'][] = $item;
        update_option( DMEC_Settings::OPTION, $settings, false );
        self::redirect( 'services' );
    }

    public static function delete_service() {
        self::authorize();
        check_admin_referer( 'dmec_delete_service' );
        $id = isset( $_POST['service_id'] ) ? sanitize_key( wp_unslash( $_POST['service_id'] ) ) : '';
        foreach ( DMEC_Catalog::services() as $builtin ) {
            if ( $builtin['id'] === $id ) { self::redirect( 'services', 'builtin' ); }
        }
        $settings = DMEC_Settings::get();
        $settings['services'] = array_values( array_filter( $settings['services'], static function ( $item ) use ( $id ) { return $item['id'] !== $id; } ) );
        update_option( DMEC_Settings::OPTION, $settings, false );
        self::redirect( 'services' );
    }

    /** A review action, never an automatic reactivation of an admin-disabled rule. */
    public static function activate_detected() {
        self::authorize();
        check_admin_referer( 'dmec_activate_detected' );
        $id = isset( $_POST['service_id'] ) ? sanitize_key( wp_unslash( $_POST['service_id'] ) ) : '';
        $observed = array_column( DMEC_Insights::detected_services(), 'id' );
        if ( ! $id || ! in_array( $id, $observed, true ) ) { self::redirect( 'scanner', 'invalid' ); }
        $settings = DMEC_Settings::get();
        $changed = false;
        foreach ( $settings['services'] as &$rule ) {
            if ( $rule['id'] === $id && empty( $rule['enabled'] ) ) { $rule['enabled'] = true; $changed = true; }
        }
        unset( $rule );
        if ( $changed ) { update_option( DMEC_Settings::OPTION, $settings, false ); }
        self::redirect( 'scanner', $changed ? 'rule-enabled' : 'saved' );
    }

    public static function run_scan() {
        self::authorize();
        check_admin_referer( 'dmec_run_scan' );
        DMEC_Scan_Queue::begin();
        DMEC_Scan_Queue::advance();
        self::redirect( 'scanner', 'scanned' );
    }

    /** Save categories for observed cookies only; never changes script blocking rules. */
    public static function save_cookie_categories() {
        self::authorize();
        check_admin_referer( 'dmec_save_cookie_categories' );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Authorized, nonce-checked input is unslashed and validated in DMEC_Settings/DMEC_Catalog or the allowed-category loop.
        $input = isset( $_POST['cookie_categories'] ) && is_array( $_POST['cookie_categories'] ) ? wp_unslash( $_POST['cookie_categories'] ) : array();
        $settings = DMEC_Settings::get();
        $allowed = array_merge( DMEC_Settings::categories(), array( 'unknown' ) );
        $overrides = array();
        // Derive allowed keys on the server so callers cannot add imaginary cookies.
        foreach ( array_slice( DMEC_Declaration::inventory(), 0, 200 ) as $item ) {
            $key = DMEC_Declaration::cookie_key( $item['cookie'] );
            if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) { continue; }
            $category = sanitize_key( $input[ $key ] );
            if ( in_array( $category, $allowed, true ) ) { $overrides[ $key ] = $category; }
        }
        $settings['cookie_categories'] = $overrides;
        update_option( DMEC_Settings::OPTION, $settings, false );
        self::redirect( 'declaration' );
    }

    private static function valid_scan_nonce() {
        return (bool) check_ajax_referer( 'dmec_ajax_scan', 'nonce', false );
    }

    public static function ajax_scan() {
        if ( ! current_user_can( 'manage_options' ) || ! self::valid_scan_nonce() ) {
            wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
        }
        $report = DMEC_Scanner::scan();
        wp_send_json_success( array( 'pages' => count( $report['server']['pages'] ), 'services' => count( $report['server']['services'] ), 'cookies' => count( $report['server']['cookies'] ), 'summary' => self::wizard_summary() ) );
    }

    private static function authorize_scan_ajax() {
        if ( ! current_user_can( 'manage_options' ) || ! self::valid_scan_nonce() ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied', 'demech-consent-cookie-scanner' ) ), 403 );
        }
    }

    /** One visible scan button, small resumable requests behind the scenes. */
    public static function ajax_scan_start() {
        self::authorize_scan_ajax();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Input is validated downstream; this AJAX action verifies admin capability and a nonce first.
        wp_send_json_success( DMEC_Scan_Queue::begin( 'manual', isset( $_POST['browser_access'] ) && is_scalar( $_POST['browser_access'] ) && '1' === sanitize_key( wp_unslash( $_POST['browser_access'] ) ) ) );
    }

    public static function ajax_scan_batch() {
        self::authorize_scan_ajax();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize_scan_ajax() checks manage_options and dmec_ajax_scan nonce before accessing request data.
        $id = isset( $_POST['scan_id'] ) ? sanitize_text_field( wp_unslash( $_POST['scan_id'] ) ) : '';
        $result = DMEC_Scan_Queue::advance( $id );
        if ( ! empty( $result['complete'] ) ) { $result['summary'] = self::wizard_summary(); }
        if ( ! empty( $result['complete'] ) && ! empty( $result['sample'] ) && ! empty( DMEC_Scanner::report()['server']['browser_requested'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize_scan_ajax() checks manage_options and dmec_ajax_scan nonce before accessing request data.
            $return_to = isset( $_POST['dmec_origin'] ) && 'overview' === sanitize_key( wp_unslash( $_POST['dmec_origin'] ) ) ? 'overview' : 'scanner';
            $result['browserVisitUrl'] = DMEC_Browser_Walk::start_url( $id, $return_to );
        }
        if ( ! empty( $result['error'] ) ) { wp_send_json_error( array( 'message' => __( 'The scan was interrupted. Please try again.', 'demech-consent-cookie-scanner' ) ), 409 ); }
        wp_send_json_success( $result );
    }

    public static function ajax_scan_browser() {
        self::authorize_scan_ajax();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize_scan_ajax() checks manage_options and dmec_ajax_scan nonce before accessing request data.
        $id = isset( $_POST['scan_id'] ) ? sanitize_text_field( wp_unslash( $_POST['scan_id'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Authorized, nonce-checked JSON is size-limited, decoded and validated by DMEC_Browser_Audit.
        $raw = isset( $_POST['pages'] ) && is_string( $_POST['pages'] ) ? wp_unslash( $_POST['pages'] ) : '';
        if ( strlen( $raw ) > 120000 ) { wp_send_json_error( array( 'message' => __( 'Browser results were too large to save.', 'demech-consent-cookie-scanner' ) ), 413 ); }
        $pages = $raw ? json_decode( $raw, true ) : array();
        $result = DMEC_Browser_Audit::save( $pages, $id );
        if ( is_wp_error( $result ) ) { wp_send_json_error( array( 'message' => $result->get_error_message() ), 409 ); }
        wp_send_json_success( array_merge( $result, array( 'summary' => self::wizard_summary() ) ) );
    }

    public static function erase_visitor() {
        self::authorize();
        check_admin_referer( 'dmec_erase_visitor' );
        $id = isset( $_POST['visitor_id'] ) ? sanitize_text_field( wp_unslash( $_POST['visitor_id'] ) ) : '';
        if ( preg_match( '/^[a-f0-9-]{36}$/i', $id ) ) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin operates on its own private, time-sensitive consent-history table; these reads/writes should not be cached.
            $wpdb->delete( DMEC_Migration::consent_table(), array( 'visitor_id' => $id ), array( '%s' ) );
        }
        self::redirect( 'logs', 'erased' );
    }


    /** Admin-only, nonce-protected completion or dismissal; never mutates consent rules. */
    public static function setup_action() {
        self::authorize();
        check_admin_referer( 'dmec_setup_action' );
        $choice = isset( $_POST['dmec_setup_choice'] ) && is_string( $_POST['dmec_setup_choice'] )
            ? sanitize_key( wp_unslash( $_POST['dmec_setup_choice'] ) ) : '';
        if ( ! in_array( $choice, array( 'completed', 'dismissed' ), true ) ) {
            self::redirect( 'overview', 'setup-invalid' );
        }
        DMEC_Onboarding::set_status( $choice );
        self::redirect( 'overview', 'completed' === $choice ? 'setup-complete' : 'setup-later' );
    }

    /** The same findings the Home screen displays; safe for the setup dialog. */
    private static function wizard_summary() {
        $summary = DMEC_Insights::summary();
        return array(
            'cookies' => $summary['cookies'],
            'pages' => $summary['page_count'],
            'attention' => array_map( static function ( $item ) {
                return array(
                    'title' => $item['title'],
                    'description' => $item['description'],
                    'tab' => $item['tab'],
                );
            }, $summary['attention'] ),
        );
    }

    /** Explicitly reset only Demech Consent's data for the current WordPress site. */
    public static function reset_plugin() {
        self::authorize();
        check_admin_referer( 'dmec_reset_plugin' );
        $confirmation = isset( $_POST['dmec_reset_confirmation'] ) && is_string( $_POST['dmec_reset_confirmation'] )
            ? sanitize_text_field( wp_unslash( $_POST['dmec_reset_confirmation'] ) ) : '';
        if ( 'RESET' !== $confirmation ) { self::redirect( 'developers', 'reset-confirm' ); }

        global $wpdb;
        // Delete records before resetting settings, so a database failure cannot
        // be disguised as a successful reset.
        $table = DMEC_Migration::consent_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin operates on its own private, time-sensitive consent-history table; these reads/writes should not be cached.
        $result = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) );
        if ( false === $result ) { self::redirect( 'developers', 'reset-failed' ); }

        delete_option( DMEC_Settings::OPTION );
        delete_option( DMEC_Scanner::OPTION );
        delete_option( 'dmec_active_scan' );
        delete_option( 'dmec_last_manual_scan' );
        delete_option( 'dmec_worker_status' ); // Legacy browser-worker status from versions before 1.7.7.
        if ( function_exists( 'wp_clear_scheduled_hook' ) ) { wp_clear_scheduled_hook( 'dmec_continue_scan' ); }
        // A fresh, unpredictable policy version invalidates all existing browser
        // consent choices, even if the previous policy version was already "1".
        $new_settings = DMEC_Settings::defaults();
        $new_settings['policy_version'] = 'reset-' . substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 24 );
        update_option( DMEC_Settings::OPTION, $new_settings, false );
        update_option( 'dmec_last_reset_time', time(), false );
        DMEC_Onboarding::reset();
        // Keep the existing tables and recurring jobs; this is a data reset,
        // not an uninstall. Third-party provider data is untouched.
        self::redirect( 'overview', 'reset-done' );
    }

    public static function export_logs() {
        self::authorize();
        check_admin_referer( 'dmec_export_logs' );
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin operates on its own private, time-sensitive consent-history table; these reads/writes should not be cached.
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT visitor_id,decision,categories,policy_version,created_at FROM %i ORDER BY id DESC LIMIT 10000', DMEC_Migration::consent_table() ), ARRAY_A );
        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="demech-consent-cookie-scanner-consent-events.csv"' );
        $out = fopen( 'php://output', 'w' );
        fputcsv( $out, array( 'Visitor ID', 'Decision', 'Categories', __( 'Policy version', 'demech-consent-cookie-scanner' ), 'UTC timestamp' ) );
        foreach ( $rows as $row ) {
            // Defend spreadsheet programs against formula execution in exported data.
            foreach ( $row as &$value ) { if ( preg_match( '/^[=+@\-\t\r]/', (string) $value ) ) { $value = "'" . $value; } }
            unset( $value );
            fputcsv( $out, array_values( $row ) );
        }
        // The php://output stream closes when PHP finishes this download.
        exit;
    }

    private static function form_open( $action, $class = '' ) {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $class ) . '">';
        echo '<input type="hidden" name="action" value="dmec_' . esc_attr( $action ) . '">';
        wp_nonce_field( 'dmec_' . $action );
    }

    private static function nav( $tab ) {
        $tabs = array(
            'overview' => __( 'Home', 'demech-consent-cookie-scanner' ),
            'banner' => __( 'Cookie banner', 'demech-consent-cookie-scanner' ),
            'scanner' => __( 'Cookie scan', 'demech-consent-cookie-scanner' ),
            'declaration' => __( 'Cookie list', 'demech-consent-cookie-scanner' ),
            'privacy' => __( 'Privacy requests', 'demech-consent-cookie-scanner' ),
            'developers' => __( 'Developers', 'demech-consent-cookie-scanner' ),
        );
        echo '<nav class="pg-nav" aria-label="' . esc_attr__( 'Demech Consent sections', 'demech-consent-cookie-scanner' ) . '">';
        foreach ( $tabs as $key => $name ) {
            $active = $key === $tab || ( in_array( $tab, array( 'logs', 'diagnostics', 'services' ), true ) && 'developers' === $key ) ? ' pg-active' : '';
            echo '<a class="pg-nav-link' . esc_attr( $active ) . '" href="' . esc_url( add_query_arg( array( 'page' => 'demech-consent-cookie-scanner', 'tab' => $key ), admin_url( 'admin.php' ) ) ) . '">' . esc_html( $name ) . '</a>';
        }
        echo '</nav>';
    }

    private static function developers() {
        $base = admin_url( 'admin.php?page=demech-consent-cookie-scanner&tab=' );
        echo '<div class="pg-section-title"><div><h2>' . esc_html__( 'Developer tools', 'demech-consent-cookie-scanner' ) . '</h2><p>' . esc_html__( 'Advanced checks and records. Most websites do not need to change these.', 'demech-consent-cookie-scanner' ) . '</p></div></div>';
        echo '<div class="pg-two-columns"><section class="pg-card"><h3>' . esc_html__( 'Site checks', 'demech-consent-cookie-scanner' ) . '</h3><p>' . esc_html__( 'Check technical settings, caching and tracking compatibility.', 'demech-consent-cookie-scanner' ) . '</p><a class="pg-button pg-button-outline" href="' . esc_url( $base . 'diagnostics' ) . '">' . esc_html__( 'View technical checks', 'demech-consent-cookie-scanner' ) . '</a></section>';
        echo '<section class="pg-card"><h3>' . esc_html__( 'Consent records', 'demech-consent-cookie-scanner' ) . '</h3><p>' . esc_html__( 'View, export or delete stored consent records.', 'demech-consent-cookie-scanner' ) . '</p><a class="pg-button pg-button-outline" href="' . esc_url( $base . 'logs' ) . '">' . esc_html__( 'View consent records', 'demech-consent-cookie-scanner' ) . '</a></section></div>';
        echo '<details class="pg-advanced-settings pg-reset-settings"><summary>' . esc_html__( 'Reset Demech Consent', 'demech-consent-cookie-scanner' ) . '</summary>';
        echo '<p>' . esc_html__( 'Delete all Demech Consent settings, scan results and stored consent history for this website. Visitors will be asked for cookie consent again, and the setup guide will reopen. This cannot be undone.', 'demech-consent-cookie-scanner' ) . '</p>';
        echo '<p class="pg-muted">' . esc_html__( 'This does not remove data held by Google, other services or visitors\' browsers. Back up your website before continuing.', 'demech-consent-cookie-scanner' ) . '</p>';
        self::form_open( 'reset_plugin', 'pg-reset-form' );
        echo '<label class="pg-field"><span>' . esc_html__( 'Type RESET to confirm', 'demech-consent-cookie-scanner' ) . '</span><input name="dmec_reset_confirmation" type="text" autocomplete="off" spellcheck="false" required pattern="RESET" maxlength="5" placeholder="RESET"></label>';
        echo '<button class="pg-button pg-button-danger" type="submit">' . esc_html__( 'Reset all plugin data', 'demech-consent-cookie-scanner' ) . '</button></form></details>';
        echo '<details class="pg-advanced-settings"><summary>' . esc_html__( 'Tracking rules (advanced)', 'demech-consent-cookie-scanner' ) . '</summary><p class="pg-muted">' . esc_html__( 'Change which known third-party scripts Demech Consent blocks before consent. Most websites can leave these rules as they are.', 'demech-consent-cookie-scanner' ) . '</p><a class="pg-button pg-button-outline" href="' . esc_url( $base . 'services' ) . '">' . esc_html__( 'Manage tracking rules', 'demech-consent-cookie-scanner' ) . '</a></details>';
    }

    public static function page() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page navigation/display only; no state mutation, and protected actions have separate nonce checks.
        $slug = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'demech-consent-cookie-scanner';
        $tabs = self::submenu_tabs();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page navigation/display only; no state mutation, and protected actions have separate nonce checks.
        $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) :
            ( isset( $tabs[ $slug ] ) ? $tabs[ $slug ] : 'overview' );
        if ( ! in_array( $tab, self::$pages, true ) ) { $tab = 'overview'; }
        // Keep the real page heading OUTSIDE the hero. WordPress extensions commonly
        // insert admin notices after the first .wrap h1; they must not become hero children.
        echo '<div class="wrap pg-admin"><h1 class="screen-reader-text">Demech Consent</h1>';
        echo '<header class="pg-top"><div class="pg-top-mark" aria-hidden="true"><img src="' . esc_url( DMEC_URL . 'assets/img/cookie-icon.svg' ) . '" alt="" width="40" height="40"></div><div class="pg-top-copy"><div class="pg-overline">' . esc_html__( 'COOKIE PRIVACY', 'demech-consent-cookie-scanner' ) . '</div><div class="pg-top-heading">Demech Consent <span class="pg-version">v' . esc_html( DMEC_VERSION ) . '</span></div><p>' . esc_html__( 'Manage cookies and visitor choices.', 'demech-consent-cookie-scanner' ) . '</p></div></header>';
        echo '<div class="pg-content">';
        self::nav( $tab );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page navigation/display only; no state mutation, and protected actions have separate nonce checks.
        if ( isset( $_GET['dmec_notice'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page navigation/display only; no state mutation, and protected actions have separate nonce checks.
            $notice = sanitize_key( wp_unslash( $_GET['dmec_notice'] ) );
            $messages = array( 'saved' => __( 'Settings saved.', 'demech-consent-cookie-scanner' ), 'scanned' => __( 'Scan completed.', 'demech-consent-cookie-scanner' ), 'erased' => __( 'Matching history deleted.', 'demech-consent-cookie-scanner' ), 'invalid' => __( 'Enter a service name and at least one URL pattern or script handle.', 'demech-consent-cookie-scanner' ), 'exists' => __( 'A service with that name already exists.', 'demech-consent-cookie-scanner' ), 'builtin' => __( 'Built-in services can be disabled instead of removed.', 'demech-consent-cookie-scanner' ), 'rule-enabled' => __( 'Blocking rule enabled. Test it in a fresh browser before relying on it.', 'demech-consent-cookie-scanner' ), 'reset-done' => __( 'Demech Consent was reset. Previous visitor choices will be requested again.', 'demech-consent-cookie-scanner' ), 'reset-confirm' => __( 'Reset cancelled: type RESET exactly.', 'demech-consent-cookie-scanner' ), 'reset-failed' => __( 'The reset failed because consent records could not be deleted.', 'demech-consent-cookie-scanner' ), 'setup-complete' => __( 'Setup guide finished. You can reopen it from Home.', 'demech-consent-cookie-scanner' ), 'setup-later' => __( 'Setup guide closed. Open it again from Home whenever you want.', 'demech-consent-cookie-scanner' ), 'setup-invalid' => __( 'That setup action was not recognized.', 'demech-consent-cookie-scanner' ) );
            if ( isset( $messages[ $notice ] ) ) { echo '<div class="pg-flash" role="status">' . esc_html( $messages[ $notice ] ) . '</div>'; }
        }
        echo '<main class="pg-main">';
        switch ( $tab ) {
            case 'banner': self::banner(); break;
            case 'services': self::services(); break;
            case 'scanner': self::scanner(); break;
            case 'declaration': self::declaration(); break;
            case 'privacy': self::privacy(); break;
            case 'diagnostics': self::diagnostics(); break;
            case 'logs': self::logs(); break;
            case 'developers': self::developers(); break;
            default: self::overview(); break;
        }
        echo '</main>';
        if ( 'overview' === $tab && DMEC_Onboarding::should_show( $tab ) ) { self::setup_wizard(); }
        echo '<footer class="pg-footnote"><p>' . esc_html__( 'Demech Consent helps enforce consent choices, but does not automatically certify GDPR compliance. Test third-party plugins before going live.', 'demech-consent-cookie-scanner' ) . '</p><p>' . esc_html__( 'Developed by', 'demech-consent-cookie-scanner' ) . ' <a href="https://demechtech.com" target="_blank" rel="noopener noreferrer">Demech Tech</a></p></footer></div></div>';
    }

    /** A focused first-run dialog, shown after a data reset or when explicitly reopened. */
    private static function setup_wizard() {
        echo '<div class="pg-wizard-backdrop" data-pg-setup>';
        echo '<section class="pg-wizard-dialog" role="dialog" aria-modal="true" aria-labelledby="pg-wizard-title" tabindex="-1">';
        echo '<header class="pg-wizard-head"><div><span class="pg-kicker">' . esc_html__( 'GET STARTED', 'demech-consent-cookie-scanner' ) . '</span><h2 id="pg-wizard-title">' . esc_html__( 'Set up Demech Consent', 'demech-consent-cookie-scanner' ) . '</h2></div>';
        self::form_open( 'setup_action', 'pg-wizard-dismiss' );
        echo '<input type="hidden" name="dmec_setup_choice" value="dismissed"><button type="submit" class="pg-button pg-button-outline">' . esc_html__( 'Skip for now', 'demech-consent-cookie-scanner' ) . '</button></form></header>';
        echo '<ol class="pg-wizard-steps" aria-label="' . esc_attr__( 'Setup steps', 'demech-consent-cookie-scanner' ) . '">';
        foreach ( array( __( 'Scan', 'demech-consent-cookie-scanner' ), __( 'Review', 'demech-consent-cookie-scanner' ), __( 'Finish', 'demech-consent-cookie-scanner' ) ) as $index => $label ) {
            echo '<li data-pg-setup-step-label="' . esc_attr( $index + 1 ) . '"' . ( 0 === $index ? ' aria-current="step"' : '' ) . '><span>' . esc_html( $index + 1 ) . '</span> ' . esc_html( $label ) . '</li>';
        }
        echo '</ol>';
        echo '<div class="pg-wizard-page" data-pg-setup-step="1">';
        echo '<h3>' . esc_html__( 'Scan your website', 'demech-consent-cookie-scanner' ) . '</h3><p>' . esc_html__( 'Check the public pages on your website for cookies and known tracking services.', 'demech-consent-cookie-scanner' ) . '</p>';
        echo '<label class="pg-browser-opt-in"><input type="checkbox" data-pg-browser-access> <span><strong>' . esc_html__( 'Also check pages in my browser', 'demech-consent-cookie-scanner' ) . '</strong><small>' . esc_html__( 'With your permission, this tab will visit up to 8 public pages and then return to setup. It checks cookie names, storage names and loaded scripts without reading cookie values. Your existing consent choices apply.', 'demech-consent-cookie-scanner' ) . '</small></span></label>';
        echo '<div class="pg-wizard-actions"><button type="button" class="pg-button pg-button-primary" data-pg-setup-scan>' . esc_html__( 'Scan website', 'demech-consent-cookie-scanner' ) . '</button><button type="button" class="pg-button pg-button-outline" data-pg-setup-next>' . esc_html__( 'Review findings', 'demech-consent-cookie-scanner' ) . '</button></div>';
        echo '<p class="pg-wizard-message" role="status" data-pg-setup-message></p></div>';
        echo '<div class="pg-wizard-page" data-pg-setup-step="2" hidden><h3>' . esc_html__( 'Review what was found', 'demech-consent-cookie-scanner' ) . '</h3>';
        echo '<div data-pg-setup-summary aria-live="polite"></div>';
        echo '<p class="pg-wizard-resource-links"><a href="' . esc_url( admin_url( 'admin.php?page=demech-consent-cookie-scanner&tab=declaration' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Review detected cookies', 'demech-consent-cookie-scanner' ) . '</a> <a href="' . esc_url( admin_url( 'admin.php?page=demech-consent-cookie-scanner&tab=scanner' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Full scan details', 'demech-consent-cookie-scanner' ) . '</a></p>';
        echo '<div class="pg-wizard-actions"><button type="button" class="pg-button pg-button-outline" data-pg-setup-back>' . esc_html__( 'Back', 'demech-consent-cookie-scanner' ) . '</button><button type="button" class="pg-button pg-button-primary" data-pg-setup-next>' . esc_html__( 'Continue', 'demech-consent-cookie-scanner' ) . '</button></div></div>';
        echo '<div class="pg-wizard-page" data-pg-setup-step="3" hidden><h3>' . esc_html__( 'Check your cookie banner', 'demech-consent-cookie-scanner' ) . '</h3>';
        echo '<p>' . esc_html__( 'Your banner is ready to customize. Review its wording and appearance before relying on the plugin on a live website.', 'demech-consent-cookie-scanner' ) . '</p>';
        echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=demech-consent-cookie-scanner&tab=banner' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open cookie banner settings', 'demech-consent-cookie-scanner' ) . '</a></p>';
        echo '<p class="pg-muted">' . esc_html__( 'Finishing setup does not certify GDPR compliance. Check live tracking and your legal notices separately.', 'demech-consent-cookie-scanner' ) . '</p>';
        echo '<div class="pg-wizard-actions"><button type="button" class="pg-button pg-button-outline" data-pg-setup-back>' . esc_html__( 'Back', 'demech-consent-cookie-scanner' ) . '</button>';
        self::form_open( 'setup_action', 'pg-wizard-finish' );
        echo '<input type="hidden" name="dmec_setup_choice" value="completed"><button type="submit" class="pg-button pg-button-primary">' . esc_html__( 'Finish setup', 'demech-consent-cookie-scanner' ) . '</button></form></div></div>';
        echo '</section></div>';
    }

    private static function overview() {
        $summary = DMEC_Insights::summary();
        $scan_link = admin_url( 'admin.php?page=demech-consent-cookie-scanner&tab=scanner' );
        echo '<div class="pg-title-row"><div><h2>' . esc_html__( 'Website privacy', 'demech-consent-cookie-scanner' ) . '</h2><p>' . esc_html__( 'See what was found and what you need to check.', 'demech-consent-cookie-scanner' ) . '</p></div><div class="pg-link-row"><a class="pg-button pg-button-outline" href="' . esc_url( admin_url( 'admin.php?page=demech-consent-cookie-scanner&tab=overview&dmec_setup=1' ) ) . '">' . esc_html__( 'Setup guide', 'demech-consent-cookie-scanner' ) . '</a><a class="pg-button pg-button-primary" href="' . esc_url( $scan_link ) . '">' . esc_html__( 'Scan website', 'demech-consent-cookie-scanner' ) . '</a></div></div>';
        echo '<div class="pg-stats pg-health-stats">';
        echo '<div class="pg-stat"><span>' . esc_html__( 'Cookies found', 'demech-consent-cookie-scanner' ) . '</span><strong>' . esc_html( $summary['cookies'] ) . '</strong><small>' . esc_html__( 'Observed in completed checks', 'demech-consent-cookie-scanner' ) . '</small></div>';
        echo '<div class="pg-stat"><span>' . esc_html__( 'Services found', 'demech-consent-cookie-scanner' ) . '</span><strong>' . esc_html( count( $summary['services'] ) ) . '</strong><small>' . esc_html__( 'Linked to known blocking rules where possible', 'demech-consent-cookie-scanner' ) . '</small></div>';
        echo '<div class="pg-stat"><span>' . esc_html__( 'Needs attention', 'demech-consent-cookie-scanner' ) . '</span><strong>' . esc_html( count( $summary['attention'] ) ) . '</strong><small>' . esc_html__( 'Items to review, not a legal compliance score', 'demech-consent-cookie-scanner' ) . '</small></div></div>';
        echo '<section class="pg-card pg-health-card"><div class="pg-card-header"><div><h3>' . esc_html__( 'What needs attention', 'demech-consent-cookie-scanner' ) . '</h3><p>' . esc_html__( 'Only findings that need your input are listed here.', 'demech-consent-cookie-scanner' ) . '</p></div></div>';
        if ( ! $summary['attention'] ) {
            echo '<p class="pg-health-empty">' . esc_html__( 'No issues are flagged in the available results. This is not proof that every tracker is blocked.', 'demech-consent-cookie-scanner' ) . '</p>';
        }
        foreach ( $summary['attention'] as $item ) {
            $url = admin_url( 'admin.php?page=demech-consent-cookie-scanner&tab=' . $item['tab'] );
            echo '<div class="pg-health-item"><div><strong>' . esc_html( $item['title'] ) . '</strong><p>' . esc_html( $item['description'] ) . '</p></div><a class="pg-button pg-button-outline" href="' . esc_url( $url ) . '">' . esc_html__( 'Review', 'demech-consent-cookie-scanner' ) . '</a></div>';
        }
        echo '</section>';
        echo '<div class="pg-two-columns"><section class="pg-card"><h3>' . esc_html__( 'Quick actions', 'demech-consent-cookie-scanner' ) . '</h3><p>' . esc_html__( 'Review the visitor banner or correct cookie types.', 'demech-consent-cookie-scanner' ) . '</p><div class="pg-link-row"><a class="pg-button pg-button-outline" href="' . esc_url( admin_url( 'admin.php?page=demech-consent-cookie-scanner&tab=banner' ) ) . '">' . esc_html__( 'Cookie banner', 'demech-consent-cookie-scanner' ) . '</a><a class="pg-button pg-button-outline" href="' . esc_url( admin_url( 'admin.php?page=demech-consent-cookie-scanner&tab=declaration' ) ) . '">' . esc_html__( 'Cookie list', 'demech-consent-cookie-scanner' ) . '</a></div></section>';
        /* translators: %s: time of the last page scan in UTC. */
        $last_scan_label = $summary['last_scan'] ? sprintf( __( 'Last page scan: %s UTC', 'demech-consent-cookie-scanner' ), $summary['last_scan'] ) : __( 'No scan yet', 'demech-consent-cookie-scanner' );
        /* translators: %d: number of checked website pages. */
        $pages_checked_label = sprintf( __( 'Pages checked: %d', 'demech-consent-cookie-scanner' ), $summary['page_count'] );
        echo '<section class="pg-card"><h3>' . esc_html__( 'Scan coverage', 'demech-consent-cookie-scanner' ) . '</h3><p>' . esc_html( $last_scan_label ) . '</p><p>' . esc_html( $pages_checked_label ) . '</p><p class="pg-muted">' . esc_html__( 'Page scans do not run JavaScript. A fresh-browser check is recommended for important services.', 'demech-consent-cookie-scanner' ) . '</p></section></div>';
    }

    private static function field( $key, $label, $settings, $long = false, $hint = '' ) {
        echo '<label class="pg-field"><span>' . esc_html( $label ) . '</span>';
        if ( $long ) {
            echo '<textarea rows="3" name="pg[' . esc_attr( $key ) . ']">' . esc_textarea( $settings[ $key ] ) . '</textarea>';
        } else {
            echo '<input type="text" name="pg[' . esc_attr( $key ) . ']" value="' . esc_attr( $settings[ $key ] ) . '">';
        }
        if ( $hint ) { echo '<small>' . esc_html( $hint ) . '</small>'; }
        echo '</label>';
    }

    private static function translation_labels() {
        return array(
            'banner_title' => __( 'Banner title', 'demech-consent-cookie-scanner' ),
            'banner_description' => __( 'Description', 'demech-consent-cookie-scanner' ),
            'accept_label' => __( 'Accept button', 'demech-consent-cookie-scanner' ),
            'reject_label' => __( 'Reject button', 'demech-consent-cookie-scanner' ),
            'customize_label' => __( 'Customize button', 'demech-consent-cookie-scanner' ),
            'save_label' => __( 'Save button', 'demech-consent-cookie-scanner' ),
        );
    }

    private static function language_fields( $locale, $name, $s ) {
        $defaults = DMEC_Settings::defaults_for_locale( $locale );
        $fields = isset( $s['localized_copy'][ $locale ] ) && is_array( $s['localized_copy'][ $locale ] ) ? $s['localized_copy'][ $locale ] : array();
        echo '<details class="pg-language-fields" data-pg-language="' . esc_attr( $locale ) . '"><summary>' . esc_html( $name ) . ' <small>' . esc_html( $locale ) . '</small></summary>';
        echo '<input type="hidden" name="pg[enabled_languages][]" value="' . esc_attr( $locale ) . '">';
        echo '<div class="pg-language-toolbar"><button class="pg-button pg-button-outline" type="button" data-pg-remove-language>' . esc_html__( 'Remove language', 'demech-consent-cookie-scanner' ) . '</button></div>';
        foreach ( self::translation_labels() as $key => $label ) {
            $value = isset( $fields[ $key ] ) && '' !== trim( $fields[ $key ] ) ? $fields[ $key ] : $defaults[ $key ];
            echo '<label class="pg-field"><span>' . esc_html( $label ) . '</span>';
            if ( 'banner_description' === $key ) { echo '<textarea name="pg[localized_copy][' . esc_attr( $locale ) . '][' . esc_attr( $key ) . ']" rows="3">' . esc_textarea( $value ) . '</textarea>'; }
            else { echo '<input type="text" name="pg[localized_copy][' . esc_attr( $locale ) . '][' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '">'; }
            echo '</label>';
        }
        echo '</details>';
    }

    /**
     * A signed public preview URL works in sandboxed iframes without exposing
     * administrator credentials, even when third-party cookie rules are strict.
     * Tokens are valid for today and yesterday across timezone/date rollovers.
     */
    private static function preview_token( $day ) {
        return hash_hmac( 'sha256', 'dmec-preview|' . $day, wp_salt( 'nonce' ) );
    }

    private static function preview_url() {
        return add_query_arg( array(
            'action' => 'dmec_preview',
            'token' => self::preview_token( gmdate( 'Y-m-d' ) ),
        ), admin_url( 'admin-ajax.php' ) );
    }

    /**
     * Render a dedicated preview document. Unlike srcdoc this document can
     * print its registered scripts and styles through WordPress' loader, while
     * still being sandboxed with only allow-scripts by the parent admin page.
     * No user data, account secrets, or admin mutation endpoints are exposed.
     */
    public static function preview_frame() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preview access requires the day-bound HMAC verified immediately below.
        $provided = isset( $_GET['token'] ) && is_string( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
        $today = self::preview_token( gmdate( 'Y-m-d' ) );
        $yesterday = self::preview_token( gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) );
        if ( ! hash_equals( $today, $provided ) && ! hash_equals( $yesterday, $provided ) ) {
            status_header( 403 );
            exit;
        }
        nocache_headers();
        header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset', 'UTF-8' ) );
        header( 'X-Content-Type-Options: nosniff' );

        // The script is the same as the frontend script; only the preview
        // configuration and isolated page background differ.
        wp_enqueue_style( 'dmec-consent', DMEC_URL . 'assets/css/consent.css', array(), DMEC_VERSION );
        wp_enqueue_style( 'dmec-embeds', DMEC_URL . 'assets/css/embeds.css', array(), DMEC_VERSION );
        wp_enqueue_style( 'dmec-preview', DMEC_URL . 'assets/css/preview.css', array(), DMEC_VERSION );
        wp_enqueue_script( 'dmec-consent', DMEC_URL . 'assets/js/consent.js', array(), DMEC_VERSION, false );
        $config = array(
            'previewMode' => true,
            'cookieName' => 'dmec_preview',
            'policyVersion' => 'preview',
            'receiptEnabled' => false,
            'shadowStyleUrl' => add_query_arg( 'ver', DMEC_VERSION, DMEC_URL . 'assets/css/consent.css' ),
            'embedStyleUrl' => add_query_arg( 'ver', DMEC_VERSION, DMEC_URL . 'assets/css/embeds.css' ),
        );
        wp_add_inline_script( 'dmec-consent', 'window.DemechConsentConfig=window.PrivacyGateConfig=' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );

        ob_start();
        DMEC_Language::set_preview_locale( DMEC_Settings::base_locale() );
        DMEC_Consent::render_banner();
        $visitor_html = ob_get_clean();
        DMEC_Language::set_preview_locale( null );
        // A sandboxed frame has an opaque origin: use an embedded local icon.
        $icon_url = esc_url( DMEC_URL . 'assets/img/cookie-icon.svg' );
        $icon_file = DMEC_PATH . 'assets/img/cookie-icon.svg';
        $svg_bytes = is_readable( $icon_file ) ? file_get_contents( $icon_file ) : false;
        if ( false !== $svg_bytes ) {
            $visitor_html = str_replace( $icon_url, 'data:image/svg+xml;base64,' . base64_encode( $svg_bytes ), $visitor_html );
        }
        echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        wp_print_styles( array( 'dmec-consent', 'dmec-embeds', 'dmec-preview' ) );
        wp_print_scripts( array( 'dmec-consent' ) );
        echo '</head><body><div class="pg-demo-page" aria-hidden="true"><div class="pg-demo-line"></div><div class="pg-demo-line short"></div></div>';
        echo $visitor_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered through the same escaped frontend template.
        echo '</body></html>';
        exit;
    }

    private static function banner() {
        $s = DMEC_Settings::get();
        echo '<div class="pg-section-title"><div><h2>' . esc_html__( 'Cookie banner', 'demech-consent-cookie-scanner' ) . '</h2><p>' . esc_html__( 'Edit what visitors see when they arrive on your site.', 'demech-consent-cookie-scanner' ) . '</p></div></div>';
        echo '<section class="pg-card pg-live-preview"><div class="pg-live-preview-head"><div><h3>' . esc_html__( 'Live preview', 'demech-consent-cookie-scanner' ) . '</h3><p>' . esc_html__( 'Uses the same layout and styles as your website. Try the buttons below; preview choices are not saved.', 'demech-consent-cookie-scanner' ) . '</p></div>';
        echo '<div class="pg-preview-switch" role="group" aria-label="' . esc_attr__( 'Preview size', 'demech-consent-cookie-scanner' ) . '"><button type="button" class="pg-button pg-button-outline pg-current" data-pg-preview-device="desktop" aria-pressed="true">' . esc_html__( 'Desktop', 'demech-consent-cookie-scanner' ) . '</button><button type="button" class="pg-button pg-button-outline" data-pg-preview-device="mobile" aria-pressed="false">' . esc_html__( 'Mobile', 'demech-consent-cookie-scanner' ) . '</button></div></div>';
        echo '<div class="pg-preview-controls"><div role="group" aria-label="' . esc_attr__( 'Preview view', 'demech-consent-cookie-scanner' ) . '"><button type="button" class="pg-button pg-button-outline pg-current" data-pg-preview-mode="banner" aria-pressed="true">' . esc_html__( 'Banner', 'demech-consent-cookie-scanner' ) . '</button><button type="button" class="pg-button pg-button-outline" data-pg-preview-mode="preferences" aria-pressed="false">' . esc_html__( 'Preferences', 'demech-consent-cookie-scanner' ) . '</button><button type="button" class="pg-button pg-button-outline" data-pg-preview-mode="floating" aria-pressed="false">' . esc_html__( 'Privacy button', 'demech-consent-cookie-scanner' ) . '</button></div><label>' . esc_html__( 'Language to preview', 'demech-consent-cookie-scanner' ) . ' <select data-pg-preview-language><option value="base">' . esc_html__( 'Main language', 'demech-consent-cookie-scanner' ) . '</option></select></label></div>';
        echo '<div class="pg-preview-stage" data-pg-preview-stage><iframe data-pg-preview-frame title="' . esc_attr__( 'Live cookie banner preview', 'demech-consent-cookie-scanner' ) . '" sandbox="allow-scripts" src="' . esc_url( self::preview_url() ) . '"></iframe></div></section>';
        echo '<div class="pg-settings-layout"><section class="pg-card pg-banner-editor">';
        self::form_open( 'save_settings', 'pg-banner-form' );
        echo '<div class="pg-card-header"><h3>' . esc_html__( 'Banner text and buttons', 'demech-consent-cookie-scanner' ) . '</h3></div>';
        self::field( 'banner_title', __( 'Banner title', 'demech-consent-cookie-scanner' ), $s );
        self::field( 'banner_description', __( 'Description', 'demech-consent-cookie-scanner' ), $s, true );
        echo '<div class="pg-field-grid">';
        self::field( 'accept_label', __( 'Accept button', 'demech-consent-cookie-scanner' ), $s );
        self::field( 'reject_label', __( 'Reject button', 'demech-consent-cookie-scanner' ), $s );
        self::field( 'customize_label', __( 'Customize button', 'demech-consent-cookie-scanner' ), $s );
        self::field( 'save_label', __( 'Save button', 'demech-consent-cookie-scanner' ), $s );
        echo '</div><div class="pg-form-divider"></div><div class="pg-card-header"><h3>' . esc_html__( 'Policy & storage', 'demech-consent-cookie-scanner' ) . '</h3></div>';
        echo '<details class="pg-advanced-settings"><summary>' . esc_html__( 'Advanced settings', 'demech-consent-cookie-scanner' ) . '</summary><p class="pg-muted">' . esc_html__( 'These settings are usually best left unchanged.', 'demech-consent-cookie-scanner' ) . '</p>';
        self::field( 'policy_version', __( 'Policy version', 'demech-consent-cookie-scanner' ), $s, false, __( 'Increment to ask all visitors to choose again after material policy changes.', 'demech-consent-cookie-scanner' ) );
        echo '<label class="pg-field"><span>' . esc_html__( 'Consent log retention (days)', 'demech-consent-cookie-scanner' ) . '</span><input type="number" min="30" max="730" name="pg[retention_days]" value="' . esc_attr( $s['retention_days'] ) . '"></label>';
        echo '<label class="pg-inline-checkbox"><input type="checkbox" name="pg[show_floating_button]" value="1" ' . checked( $s['show_floating_button'], 1, false ) . '> ' . esc_html__( 'Show floating “Privacy” settings button', 'demech-consent-cookie-scanner' ) . '</label>';
        echo '<label class="pg-inline-checkbox"><input type="checkbox" name="pg[dynamic_guard]" value="1" ' . checked( $s['dynamic_guard'], 1, false ) . '> ' . esc_html__( 'Protect dynamically injected known trackers (early browser guard)', 'demech-consent-cookie-scanner' ) . '</label>';
        echo '<label class="pg-inline-checkbox"><input type="checkbox" name="pg[consent_receipts]" value="1" ' . checked( $s['consent_receipts'], 1, false ) . '> ' . esc_html__( 'Enable visitor consent history export and erasure', 'demech-consent-cookie-scanner' ) . '</label>';
        echo '<div class="pg-form-divider"></div><div class="pg-card-header"><h3>' . esc_html__( 'Regional copy (optional)', 'demech-consent-cookie-scanner' ) . '</h3></div>';
        echo '<p class="pg-muted">' . esc_html__( 'Only a trusted geo integration can select the non-EEA copy. Unknown visitors always receive standard opt-in. Blocking and consent rules remain strict for every region.', 'demech-consent-cookie-scanner' ) . '</p>';
        echo '<label class="pg-inline-checkbox"><input type="checkbox" name="pg[regional_copy_enabled]" value="1" ' . checked( $s['regional_copy_enabled'], 1, false ) . '> ' . esc_html__( 'Enable alternative copy outside the EEA, UK and Switzerland', 'demech-consent-cookie-scanner' ) . '</label>';
        echo '<label class="pg-field"><span>' . esc_html__( 'Other regions: title', 'demech-consent-cookie-scanner' ) . '</span><input type="text" name="pg[regional_other_title]" value="' . esc_attr( $s['regional_other_title'] ) . '"></label>';
        echo '<label class="pg-field"><span>' . esc_html__( 'Other regions: description', 'demech-consent-cookie-scanner' ) . '</span><textarea rows="3" name="pg[regional_other_description]">' . esc_textarea( $s['regional_other_description'] ) . '</textarea></label>';
        echo '</details><section class="pg-theme-editor"><h3>' . esc_html__( 'Appearance', 'demech-consent-cookie-scanner' ) . '</h3><p class="pg-muted">' . esc_html__( 'Customize the consent banner without changing your WordPress theme.', 'demech-consent-cookie-scanner' ) . '</p>';
        echo '<div class="pg-theme-fields">';
        $choices = array(
            'theme_preset' => array( 'minimal' => __( 'Minimal', 'demech-consent-cookie-scanner' ), 'soft' => __( 'Soft', 'demech-consent-cookie-scanner' ), 'dark' => __( 'Dark', 'demech-consent-cookie-scanner' ) ),
            'theme_position' => array( 'bottom' => __( 'Bottom', 'demech-consent-cookie-scanner' ), 'top' => __( 'Top', 'demech-consent-cookie-scanner' ), 'center' => __( 'Center', 'demech-consent-cookie-scanner' ) ),
            'theme_floating' => array( 'left' => __( 'Bottom left', 'demech-consent-cookie-scanner' ), 'right' => __( 'Bottom right', 'demech-consent-cookie-scanner' ) ),
        );
        $labels = array( 'theme_preset' => __( 'Style', 'demech-consent-cookie-scanner' ), 'theme_position' => __( 'Banner position', 'demech-consent-cookie-scanner' ), 'theme_floating' => __( 'Privacy button position', 'demech-consent-cookie-scanner' ) );
        foreach ( $choices as $key => $options ) {
            echo '<label class="pg-field"><span>' . esc_html( $labels[ $key ] ) . '</span><select name="pg[' . esc_attr( $key ) . ']" data-pg-theme-control>';
            foreach ( $options as $value => $name ) { echo '<option value="' . esc_attr( $value ) . '" ' . selected( $s[ $key ], $value, false ) . '>' . esc_html( $name ) . '</option>'; }
            echo '</select></label>';
        }
        foreach ( array( 'theme_accent' => __( 'Button color', 'demech-consent-cookie-scanner' ), 'theme_surface' => __( 'Background color', 'demech-consent-cookie-scanner' ), 'theme_text' => __( 'Text color', 'demech-consent-cookie-scanner' ) ) as $key => $name ) {
            echo '<label class="pg-field"><span>' . esc_html( $name ) . '</span><input type="color" name="pg[' . esc_attr( $key ) . ']" data-pg-theme-control value="' . esc_attr( $s[ $key ] ) . '"></label>';
        }
        echo '<label class="pg-field"><span>' . esc_html__( 'Corner roundness', 'demech-consent-cookie-scanner' ) . '</span><input type="range" name="pg[theme_radius]" data-pg-theme-control min="0" max="28" value="' . esc_attr( $s['theme_radius'] ) . '"></label>';
        echo '<label class="pg-field"><span>' . esc_html__( 'Text size', 'demech-consent-cookie-scanner' ) . '</span><select name="pg[theme_scale]" data-pg-theme-control>';
        foreach ( array( 90 => __( 'Small', 'demech-consent-cookie-scanner' ), 100 => __( 'Normal', 'demech-consent-cookie-scanner' ), 110 => __( 'Large', 'demech-consent-cookie-scanner' ), 120 => __( 'Extra large', 'demech-consent-cookie-scanner' ) ) as $value => $name ) { echo '<option value="' . esc_attr( $value ) . '" ' . selected( $s['theme_scale'], $value, false ) . '>' . esc_html( $name ) . '</option>'; }
        echo '</select></label></div><p class="pg-muted" data-pg-contrast-warning role="status" aria-live="polite">' . esc_html__( 'Colors must keep text readable. Low-contrast combinations cannot be saved.', 'demech-consent-cookie-scanner' ) . '</p></section>';
        echo '</details><section class="pg-language-section"><h3>' . esc_html__( 'Languages', 'demech-consent-cookie-scanner' ) . '</h3><p class="pg-muted">' . esc_html__( 'Visitor text is translated automatically using the page language. WordPress, WPML and Polylang languages are recognized. There is no separate translation editor.', 'demech-consent-cookie-scanner' ) . '</p></section>';
        echo '<button class="pg-button pg-button-primary" type="submit">' . esc_html__( 'Save changes', 'demech-consent-cookie-scanner' ) . '</button></form></section>';
        echo '</div>';
    }

    private static function services() {
        echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=demech-consent-cookie-scanner&tab=developers' ) ) . '">' . esc_html__( 'Back to Developers', 'demech-consent-cookie-scanner' ) . '</a></p>'; 
        $settings = DMEC_Settings::get();
        echo '<div class="pg-section-title"><div><h2>' . esc_html__( 'Services on your website', 'demech-consent-cookie-scanner' ) . '</h2><p>' . esc_html__( 'Choose which services are allowed after a visitor agrees.', 'demech-consent-cookie-scanner' ) . '</p></div><span class="pg-count">' . esc_html( count( $settings['services'] ) ) . ' ' . esc_html__( 'configured', 'demech-consent-cookie-scanner' ) . '</span></div>';
        echo '<div class="pg-note pg-note-wide"><strong>' . esc_html__( 'Important:', 'demech-consent-cookie-scanner' ) . '</strong> ' . esc_html__( 'Google Tag Manager is treated as marketing by default because one container can load multiple kinds of tags. Audit what is inside your GTM container and configure its triggers. Custom matchers use case-insensitive URL fragments or exact WordPress script handles.', 'demech-consent-cookie-scanner' ) . '</div>';
        self::form_open( 'save_services', 'pg-service-form' );
        echo '<div class="pg-services-grid">';
        foreach ( $settings['services'] as $i => $service ) {
            echo '<article class="pg-service-card"><div class="pg-service-top"><div class="pg-service-avatar">' . esc_html( strtoupper( substr( $service['name'], 0, 1 ) ) ) . '</div><div class="pg-service-ident"><strong>' . esc_html( $service['name'] ) . '</strong><small>' . esc_html( $service['id'] ) . '</small></div><label class="pg-switch"><input type="checkbox" name="services[' . esc_attr( $i ) . '][enabled]" value="1" ' . checked( $service['enabled'], true, false ) . ' aria-label="' . esc_attr__( 'Enable', 'demech-consent-cookie-scanner' ) . ' ' . esc_attr( $service['name'] ) . '"><span></span></label></div>';
            echo '<input type="hidden" name="services[' . esc_attr( $i ) . '][id]" value="' . esc_attr( $service['id'] ) . '"><input type="hidden" name="services[' . esc_attr( $i ) . '][name]" value="' . esc_attr( $service['name'] ) . '">';
            echo '<div class="pg-service-meta"><span class="pg-pill pg-' . esc_attr( $service['category'] ) . '">' . esc_html( DMEC_Settings::category_label( $service['category'] ) ) . '</span><span>' . esc_html( count( $service['patterns'] ) ) . ' ' . esc_html__( 'patterns', 'demech-consent-cookie-scanner' ) . '</span></div>';
            echo '<details class="pg-service-details"><summary>' . esc_html__( 'Edit technical rule', 'demech-consent-cookie-scanner' ) . ' <span>⌄</span></summary><label class="pg-field"><span>' . esc_html__( 'Category', 'demech-consent-cookie-scanner' ) . '</span><select name="services[' . esc_attr( $i ) . '][category]">';
            foreach ( array( 'preferences', 'analytics', 'marketing' ) as $category ) { echo '<option value="' . esc_attr( $category ) . '" ' . selected( $service['category'], $category, false ) . '>' . esc_html( DMEC_Settings::category_label( $category ) ) . '</option>'; }
            echo '</select></label><label class="pg-field"><span>' . esc_html__( 'Description of purpose', 'demech-consent-cookie-scanner' ) . '</span><textarea rows="2" name="services[' . esc_attr( $i ) . '][purpose]" placeholder="' . esc_attr__( 'Explain what this service does', 'demech-consent-cookie-scanner' ) . '">' . esc_textarea( isset( $service['purpose'] ) ? $service['purpose'] : '' ) . '</textarea></label><label class="pg-field"><span>' . esc_html__( 'URL contains (one per line)', 'demech-consent-cookie-scanner' ) . '</span><textarea rows="4" name="services[' . esc_attr( $i ) . '][patterns]">' . esc_textarea( implode( "\n", $service['patterns'] ) ) . '</textarea></label><label class="pg-field"><span>' . esc_html__( 'WordPress script handles (exact match)', 'demech-consent-cookie-scanner' ) . '</span><textarea rows="2" name="services[' . esc_attr( $i ) . '][handles]">' . esc_textarea( implode( "\n", $service['handles'] ) ) . '</textarea></label><label class="pg-field"><span>' . esc_html__( 'Cookie name prefixes', 'demech-consent-cookie-scanner' ) . '</span><textarea rows="2" name="services[' . esc_attr( $i ) . '][cookies]">' . esc_textarea( implode( "\n", $service['cookies'] ) ) . '</textarea></label></details></article>';
        }
        echo '</div><div class="pg-save-bar"><span>' . esc_html__( 'Changes affect which scripts and embeds are held back.', 'demech-consent-cookie-scanner' ) . '</span><button class="pg-button pg-button-primary">' . esc_html__( 'Save blocking rules', 'demech-consent-cookie-scanner' ) . '</button></div></form>';
        echo '<details class="pg-advanced-settings"><summary>' . esc_html__( 'Add a service manually', 'demech-consent-cookie-scanner' ) . '</summary><section class="pg-card pg-add-service"><div class="pg-card-header"><div><h3>' . esc_html__( 'Add a custom service', 'demech-consent-cookie-scanner' ) . '</h3><p>' . esc_html__( 'Create a rule for a plugin or third-party asset the scanner did not recognize.', 'demech-consent-cookie-scanner' ) . '</p></div></div>';
        self::form_open( 'add_service', 'pg-add-service-form' );
        echo '<label class="pg-field"><span>' . esc_html__( 'Service name', 'demech-consent-cookie-scanner' ) . '</span><input name="service[name]" placeholder="' . esc_attr__( 'e.g. My Analytics Platform', 'demech-consent-cookie-scanner' ) . '" required></label><label class="pg-field"><span>' . esc_html__( 'Category', 'demech-consent-cookie-scanner' ) . '</span><select name="service[category]"><option value="analytics">' . esc_html__( 'Analytics', 'demech-consent-cookie-scanner' ) . '</option><option value="marketing">' . esc_html__( 'Marketing', 'demech-consent-cookie-scanner' ) . '</option><option value="preferences">' . esc_html__( 'Preferences', 'demech-consent-cookie-scanner' ) . '</option></select></label><label class="pg-field"><span>' . esc_html__( 'Description of purpose', 'demech-consent-cookie-scanner' ) . '</span><textarea name="service[purpose]" rows="2"></textarea></label><label class="pg-field"><span>' . esc_html__( 'URL fragments (one per line)', 'demech-consent-cookie-scanner' ) . '</span><textarea name="service[patterns]" rows="2" placeholder="analytics.example.com/tracker.js"></textarea></label><label class="pg-field"><span>' . esc_html__( 'Script handles / cookie prefixes (optional)', 'demech-consent-cookie-scanner' ) . '</span><input name="service[handles]" placeholder="my-analytics-script"><input name="service[cookies]" placeholder="_my_analytics" style="margin-top:6px"></label><button class="pg-button pg-button-outline">' . esc_html__( 'Add service', 'demech-consent-cookie-scanner' ) . '</button></form></section></details>';
    }

    /** One everyday scan workflow; technical methods remain available under Details. */
    private static function scanner() {
        $report = DMEC_Scanner::report();
        $summary = DMEC_Insights::summary( $report );
        $server = $report['server'];
        $s = DMEC_Settings::get();
        $scan_actions = array_values( array_filter( $summary['attention'], static function ( $item ) { return 'scan' !== $item['type']; } ) );
        ?>
        <div class="pg-section-title"><div><h2><?php esc_html_e( 'Cookie scan', 'demech-consent-cookie-scanner' ); ?></h2><p><?php esc_html_e( 'Find cookies and services, then review anything that needs attention.', 'demech-consent-cookie-scanner' ); ?></p></div></div>
        <div class="pg-scan-actions pg-unified-scan"><div>
            <h3><?php esc_html_e( 'Scan your website', 'demech-consent-cookie-scanner' ); ?></h3>
            <p><?php esc_html_e( 'Checks your public pages. You can also allow this browser to check JavaScript, cookies and loaded services on a sample of pages.', 'demech-consent-cookie-scanner' ); ?></p>
            <p class="pg-scan-last"><?php
                /* translators: %s: last successful scan time in UTC. */
                echo esc_html( $summary['last_scan'] ? sprintf( __( 'Last scan: %s UTC', 'demech-consent-cookie-scanner' ), $summary['last_scan'] ) : __( 'No scan yet', 'demech-consent-cookie-scanner' ) );
            ?></p>
        </div><?php self::form_open( 'run_scan', 'pg-scan-form' ); ?>
        <label class="pg-browser-opt-in pg-browser-opt-in-scan"><input type="checkbox" data-pg-browser-access> <span><strong><?php esc_html_e( 'Also check pages in my browser', 'demech-consent-cookie-scanner' ); ?></strong><small><?php esc_html_e( 'After checking page HTML, this tab visits up to 8 public pages, then returns here with the results. It checks cookie names and loaded scripts, not cookie values. Your current consent choices apply.', 'demech-consent-cookie-scanner' ); ?></small></span></label>
        <button class="pg-button pg-button-primary" type="submit"><?php esc_html_e( 'Scan website', 'demech-consent-cookie-scanner' ); ?></button><p class="pg-scan-live-status" role="status" aria-live="polite"></p></form></div>
        <div class="pg-scan-summary pg-scan-summary-3 pg-unified-results">
            <div><span><?php esc_html_e( 'Pages checked', 'demech-consent-cookie-scanner' ); ?></span><strong><?php echo esc_html( $summary['page_count'] ); ?></strong></div>
            <div><span><?php esc_html_e( 'Browser pages checked', 'demech-consent-cookie-scanner' ); ?></span><strong><?php echo esc_html( $summary['browser_pages'] ); ?></strong></div>
            <div><span><?php esc_html_e( 'Cookies found', 'demech-consent-cookie-scanner' ); ?></span><strong><?php echo esc_html( $summary['cookies'] ); ?></strong></div>
            <div><span><?php esc_html_e( 'Services found', 'demech-consent-cookie-scanner' ); ?></span><strong><?php echo esc_html( count( $summary['services'] ) ); ?></strong></div>
        </div>
        <section class="pg-card"><div class="pg-card-header"><div><h3><?php esc_html_e( 'Detected services', 'demech-consent-cookie-scanner' ); ?></h3><p><?php esc_html_e( 'Known services are already linked to their blocking rules. Inactive rules need your approval before they are enabled.', 'demech-consent-cookie-scanner' ); ?></p></div></div>
          <?php if ( ! $summary['services'] ) : ?><p class="pg-muted"><?php esc_html_e( 'No known services found in completed scans.', 'demech-consent-cookie-scanner' ); ?></p><?php endif; ?>
          <?php foreach ( $summary['services'] as $service ) : ?>
            <div class="pg-health-item"><div><strong><?php echo esc_html( $service['name'] ); ?></strong><p><?php echo esc_html( DMEC_Settings::category_label( $service['category'] ) ); ?> · <?php echo esc_html( 'configured' === $service['status'] ? __( 'Blocking rule is ready (not yet verified)', 'demech-consent-cookie-scanner' ) : __( 'Blocking needs review', 'demech-consent-cookie-scanner' ) ); ?></p></div>
            <?php if ( 'disabled' === $service['status'] ) : ?>
              <?php self::form_open( 'activate_detected' ); ?><input type="hidden" name="service_id" value="<?php echo esc_attr( $service['id'] ); ?>"><button class="pg-button pg-button-outline" type="submit"><?php esc_html_e( 'Enable blocking', 'demech-consent-cookie-scanner' ); ?></button></form>
            <?php elseif ( 'unknown' === $service['status'] ) : ?><a class="pg-button pg-button-outline" href="<?php echo esc_url( admin_url( 'admin.php?page=demech-consent-cookie-scanner&tab=services' ) ); ?>"><?php esc_html_e( 'Review rule', 'demech-consent-cookie-scanner' ); ?></a>
            <?php else : ?><span class="pg-health-ok"><?php esc_html_e( 'Rule active', 'demech-consent-cookie-scanner' ); ?></span><?php endif; ?></div>
          <?php endforeach; ?>
        </section>
        <section class="pg-card"><div class="pg-card-header"><div><h3><?php esc_html_e( 'What needs attention', 'demech-consent-cookie-scanner' ); ?></h3></div></div>
          <?php if ( ! $scan_actions ) : ?><p class="pg-muted"><?php esc_html_e( 'No issues flagged in available scan results. This does not certify compliance.', 'demech-consent-cookie-scanner' ); ?></p><?php endif; ?>
          <?php foreach ( $scan_actions as $item ) : ?><div class="pg-health-item"><div><strong><?php echo esc_html( $item['title'] ); ?></strong><p><?php echo esc_html( $item['description'] ); ?></p></div><a class="pg-button pg-button-outline" href="<?php echo esc_url( admin_url( 'admin.php?page=demech-consent-cookie-scanner&tab=' . $item['tab'] ) ); ?>"><?php esc_html_e( 'Review', 'demech-consent-cookie-scanner' ); ?></a></div><?php endforeach; ?>
        </section>
        <details class="pg-card pg-scan-expanded"><summary><?php esc_html_e( 'Scan settings and more checks', 'demech-consent-cookie-scanner' ); ?></summary><div class="pg-scan-expanded-body">
            <?php self::form_open( 'save_scan_settings' ); ?>
            <label class="pg-inline-checkbox pg-check-large"><input type="checkbox" name="pg[scan_enabled]" value="1" <?php checked( $s['scan_enabled'], 1 ); ?>> <?php esc_html_e( 'Automatic daily scan', 'demech-consent-cookie-scanner' ); ?></label>
            <label class="pg-field pg-reminder-field"><span><?php esc_html_e( 'Remind administrators to scan again', 'demech-consent-cookie-scanner' ); ?></span><select name="pg[scan_reminder_days]">
              <?php foreach ( array( 0 => __( 'Off', 'demech-consent-cookie-scanner' ), 7 => __( 'Every 7 days', 'demech-consent-cookie-scanner' ), 14 => __( 'Every 14 days', 'demech-consent-cookie-scanner' ), 30 => __( 'Every 30 days', 'demech-consent-cookie-scanner' ), 60 => __( 'Every 60 days', 'demech-consent-cookie-scanner' ), 90 => __( 'Every 90 days', 'demech-consent-cookie-scanner' ) ) as $days => $title ) : ?>
                <option value="<?php echo esc_attr( $days ); ?>" <?php selected( $s['scan_reminder_days'], $days ); ?>><?php echo esc_html( $title ); ?></option>
              <?php endforeach; ?>
            </select><small><?php esc_html_e( 'This is an admin reminder, not an automatic browser scan.', 'demech-consent-cookie-scanner' ); ?></small></label>
            <details class="pg-advanced-settings"><summary><?php esc_html_e( 'Limits for large websites', 'demech-consent-cookie-scanner' ); ?></summary><label class="pg-field"><span><?php esc_html_e( 'Maximum public pages (50–2000)', 'demech-consent-cookie-scanner' ); ?></span><input type="number" name="pg[scan_max_pages]" min="50" max="2000" value="<?php echo esc_attr( $s['scan_max_pages'] ); ?>"></label><p class="pg-muted"><?php esc_html_e( 'The scan continues in small batches. Increase this only for larger sites.', 'demech-consent-cookie-scanner' ); ?></p></details>
            <label class="pg-inline-checkbox"><input type="checkbox" name="pg[scan_sitemap]" value="1" <?php checked( $s['scan_sitemap'], 1 ); ?>> <?php esc_html_e( 'Include public sitemap', 'demech-consent-cookie-scanner' ); ?></label>
            <label class="pg-field"><span><?php esc_html_e( 'Additional public URLs (one per line)', 'demech-consent-cookie-scanner' ); ?></span><textarea name="pg[scan_extra_urls]" rows="3" placeholder="/contact/"><?php echo esc_textarea( $s['scan_extra_urls'] ); ?></textarea></label>
            <button class="pg-button pg-button-outline" type="submit"><?php esc_html_e( 'Save scan settings', 'demech-consent-cookie-scanner' ); ?></button></form>

        </div></details>
        <details class="pg-card pg-scan-expanded"><summary><?php esc_html_e( 'Detailed scan results', 'demech-consent-cookie-scanner' ); ?></summary><div class="pg-scan-expanded-body">
          <h3><?php esc_html_e( 'Page scan', 'demech-consent-cookie-scanner' ); ?></h3><?php self::scan_warnings( $report['server'] ); self::scan_findings( $report['server'] ); ?>
          <h3><?php esc_html_e( 'Browser check (current session)', 'demech-consent-cookie-scanner' ); ?></h3><p class="pg-muted"><?php esc_html_e( 'Automatically checks a sample of pages with JavaScript. This uses your current browser cookies and cannot replace a fresh-visitor audit.', 'demech-consent-cookie-scanner' ); ?></p><?php self::scan_warnings( $report['browser'] ); self::scan_findings( $report['browser'] ); ?>
          <p class="pg-muted"><?php esc_html_e( 'A source-code match does not mean a cookie was stored. Page scans do not execute JavaScript; browser checks can miss HttpOnly and third-party cookies. Verify actual requests in a fresh browser.', 'demech-consent-cookie-scanner' ); ?></p>
        </div></details>
        <?php
    }

    private static function scan_warnings( $method ) {
        if ( empty( $method['warnings'] ) && empty( $method['recommendations'] ) ) { return; }
        echo '<section class="pg-card pg-scan-warnings"><h3>' . esc_html__( 'Review these findings', 'demech-consent-cookie-scanner' ) . '</h3><ul>';
        foreach ( array_slice( array_merge( isset( $method['warnings'] ) ? $method['warnings'] : array(), isset( $method['recommendations'] ) ? $method['recommendations'] : array() ), 0, 30 ) as $warning ) {
            echo '<li>' . esc_html( $warning ) . '</li>';
        }
        echo '</ul><p class="pg-muted">' . esc_html__( 'Findings are leads for investigation, not proof of legal non-compliance.', 'demech-consent-cookie-scanner' ) . '</p></section>';
    }

    private static function scan_findings( $method ) {
        ?>
        <div class="pg-two-columns pg-scan-findings">
            <section class="pg-card"><div class="pg-card-header"><h3><?php esc_html_e( 'Detected services', 'demech-consent-cookie-scanner' ); ?></h3></div>
                <?php if ( ! empty( $method['services'] ) ) : foreach ( $method['services'] as $service ) : ?>
                    <div class="pg-result-row pg-evidence-result">
                        <div><strong><?php echo esc_html( $service['name'] ); ?></strong>
                            <p><?php echo esc_html( DMEC_Explain::service_purpose( $service['id'], $service['category'] ) ); ?></p>
                            <small><?php echo esc_html( DMEC_Explain::source_label( isset( $service['source'] ) ? $service['source'] : '' ) ); ?></small>
                            <?php self::locations( isset( $service['locations'] ) ? $service['locations'] : array() ); ?>
                        </div><span class="pg-pill pg-<?php echo esc_attr( $service['category'] ); ?>"><?php echo esc_html( DMEC_Settings::category_label( $service['category'] ) ); ?></span>
                    </div>
                <?php endforeach; else : ?>
                    <p class="pg-muted"><?php esc_html_e( 'No known services detected by this method.', 'demech-consent-cookie-scanner' ); ?></p>
                <?php endif; ?>
            </section>
            <section class="pg-card"><div class="pg-card-header"><h3><?php esc_html_e( 'Detected cookie names', 'demech-consent-cookie-scanner' ); ?></h3></div>
                <?php if ( ! empty( $method['cookies'] ) ) : foreach ( $method['cookies'] as $cookie ) : ?>
                    <?php $matched = DMEC_Catalog::cookie_match( $cookie['name'] ); ?>
                    <div class="pg-result-row pg-evidence-result">
                        <div><strong><code><?php echo esc_html( $cookie['name'] ); ?></code></strong>
                            <p><?php echo esc_html( DMEC_Explain::cookie_purpose( $cookie['name'], $matched ) ); ?></p>
                            <small><?php echo esc_html( DMEC_Explain::source_label( isset( $cookie['source'] ) ? $cookie['source'] : '' ) ); ?></small>
                            <?php self::locations( isset( $cookie['locations'] ) ? $cookie['locations'] : array() ); ?>
                        </div><span class="pg-muted"><?php echo esc_html( $cookie['service'] ); ?></span>
                    </div>
                <?php endforeach; else : ?>
                    <p class="pg-muted"><?php esc_html_e( 'No cookie names detected by this method.', 'demech-consent-cookie-scanner' ); ?></p>
                <?php endif; ?>
            </section>
        </div>
        <?php
    }

    private static function locations( $locations ) {
        if ( ! is_array( $locations ) || ! $locations ) {
            echo '<small class="pg-evidence-location">' . esc_html__( 'Exact page was not recorded by an older scan.', 'demech-consent-cookie-scanner' ) . '</small>';
            return;
        }
        echo '<div class="pg-evidence-locations"><span>' . esc_html__( 'Found at:', 'demech-consent-cookie-scanner' ) . '</span>';
        foreach ( array_slice( array_unique( $locations ), 0, 5 ) as $location ) {
            echo '<code title="' . esc_attr( $location ) . '">' . esc_html( $location ) . '</code>';
        }
        echo '</div>';
    }

    private static function declaration() {
        $inventory = DMEC_Declaration::inventory();
        echo '<div class="pg-section-title"><div><h2>' . esc_html__( 'Detected cookies', 'demech-consent-cookie-scanner' ) . '</h2><p>' . esc_html__( 'Only cookies observed during a page scan, browser check, or automated browser audit appear here.', 'demech-consent-cookie-scanner' ) . '</p></div></div>';
        if ( ! $inventory ) {
            echo '<section class="pg-card pg-empty"><h3>' . esc_html__( 'No cookies detected yet', 'demech-consent-cookie-scanner' ) . '</h3><p>' . esc_html__( 'Run a cookie scan to see what your website uses.', 'demech-consent-cookie-scanner' ) . '</p><p><a class="pg-button pg-button-primary" href="' . esc_url( admin_url( 'admin.php?page=demech-consent-cookie-scanner&tab=scanner' ) ) . '">' . esc_html__( 'Go to Cookie scan', 'demech-consent-cookie-scanner' ) . '</a></p></section>';
        } else {
            echo '<p class="pg-muted pg-cookie-type-help">' . esc_html__( 'Cookie types and likely providers are suggested automatically. Check uncertain matches. Changing a type does not change script blocking.', 'demech-consent-cookie-scanner' ) . '</p>';
            self::form_open( 'save_cookie_categories', 'pg-cookie-category-form' );
            echo '<section class="pg-card pg-cookie-list-card"><div class="pg-table-wrap"><table class="pg-log-table pg-cookie-admin-table"><thead><tr>';
            foreach ( array( __( 'Cookie', 'demech-consent-cookie-scanner' ), __( 'What it does', 'demech-consent-cookie-scanner' ), __( 'Likely source', 'demech-consent-cookie-scanner' ), __( 'Where found', 'demech-consent-cookie-scanner' ), __( 'Type', 'demech-consent-cookie-scanner' ) ) as $column ) {
                echo '<th scope="col">' . esc_html( $column ) . '</th>';
            }
            echo '</tr></thead><tbody>';
            $types = array(
                'unknown' => __( 'Needs review', 'demech-consent-cookie-scanner' ),
                'necessary' => __( 'Necessary', 'demech-consent-cookie-scanner' ),
                'preferences' => __( 'Preferences', 'demech-consent-cookie-scanner' ),
                'analytics' => __( 'Analytics', 'demech-consent-cookie-scanner' ),
                'marketing' => __( 'Marketing', 'demech-consent-cookie-scanner' ),
            );
            foreach ( array_slice( $inventory, 0, 200 ) as $item ) {
                $key = DMEC_Declaration::cookie_key( $item['cookie'] );
                echo '<tr><th scope="row"><code>' . esc_html( $item['cookie'] ) . '</code></th>';
                echo '<td>' . esc_html( $item['purpose'] ) . '</td><td>' . esc_html( $item['service'] ) . '</td>';
                echo '<td class="pg-cookie-evidence">';
                foreach ( array_slice( $item['locations'], 0, 3 ) as $location ) { echo '<small>' . esc_html( $location ) . '</small>'; }
                foreach ( array_slice( $item['evidence'], 0, 2 ) as $evidence ) { echo '<small class="pg-muted">' . esc_html( $evidence ) . '</small>'; }
                if ( ! $item['locations'] ) { echo '<small class="pg-muted">' . esc_html__( 'Page not recorded', 'demech-consent-cookie-scanner' ) . '</small>'; }
                /* translators: %s: cookie name whose consent category can be changed. */
                echo '</td><td><label class="screen-reader-text" for="pg-category-' . esc_attr( $key ) . '">' . esc_html( sprintf( __( 'Cookie type for %s', 'demech-consent-cookie-scanner' ), $item['cookie'] ) ) . '</label>';
                echo '<select class="pg-cookie-type" id="pg-category-' . esc_attr( $key ) . '" name="cookie_categories[' . esc_attr( $key ) . ']">';
                foreach ( $types as $value => $label ) {
                    echo '<option value="' . esc_attr( $value ) . '"' . selected( $item['category'], $value, false ) . '>' . esc_html( $label ) . '</option>';
                }
                echo '</select></td></tr>';
            }
            echo '</tbody></table></div><div class="pg-cookie-list-actions"><button type="submit" class="pg-button pg-button-primary">' . esc_html__( 'Save cookie types', 'demech-consent-cookie-scanner' ) . '</button></div></section></form>';
        }
        echo '<details class="pg-advanced-settings pg-cookie-declaration-details"><summary>' . esc_html__( 'Show public cookie list', 'demech-consent-cookie-scanner' ) . '</summary>';
        echo '<p class="pg-muted">' . esc_html__( 'Add this shortcode to your cookie policy page:', 'demech-consent-cookie-scanner' ) . ' <code>[demech_consent_cookie_declaration]</code></p>';
        echo '<p class="pg-muted">' . esc_html__( 'This list shows detected cookies only. Check the suggested explanations before publishing.', 'demech-consent-cookie-scanner' ) . '</p>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- DMEC_Declaration::render() escapes each dynamic field with esc_html/esc_url before returning safe HTML.
        echo '<div class="pg-declaration-preview">' . DMEC_Declaration::render() . '</div></details>';
    }

    private static function privacy() {
        $export = admin_url( 'tools.php?page=export_personal_data' );
        $erase = admin_url( 'tools.php?page=remove_personal_data' );
        echo '<div class="pg-section-title"><div><h2>' . esc_html__( 'Privacy rights & data requests', 'demech-consent-cookie-scanner' ) . '</h2><p>' . esc_html__( 'Verified WordPress requests plus browser-held consent history receipts.', 'demech-consent-cookie-scanner' ) . '</p></div></div>';
        echo '<div class="pg-two-columns"><section class="pg-card"><h3>' . esc_html__( 'Verified requests by email', 'demech-consent-cookie-scanner' ) . '</h3><p>' . esc_html__( 'WordPress provides email verification and processes data exporters/erasers from compatible plugins. Demech Consent includes consent history linked to logged-in accounts.', 'demech-consent-cookie-scanner' ) . '</p><p class="pg-link-row"><a class="pg-button pg-button-outline" href="' . esc_url( $export ) . '">' . esc_html__( 'Export personal data', 'demech-consent-cookie-scanner' ) . '</a> <a class="pg-button pg-button-outline" href="' . esc_url( $erase ) . '">' . esc_html__( 'Erase personal data', 'demech-consent-cookie-scanner' ) . '</a></p><p class="pg-muted">' . esc_html__( 'Verify identity, assess exceptions and retain records where legally required. Other services must be handled independently.', 'demech-consent-cookie-scanner' ) . '</p></section>';
        echo '<section class="pg-card"><h3>' . esc_html__( 'Anonymous visitor receipts', 'demech-consent-cookie-scanner' ) . '</h3><p>' . esc_html__( 'Visitors can download or erase their plugin consent history from the privacy preferences dialog when this feature is enabled. A secret retained in that browser proves control of the matching consent records.', 'demech-consent-cookie-scanner' ) . '</p><p class="pg-muted">' . esc_html__( 'Clearing browser data can permanently lose this proof. Older consent records created before v1.0 cannot be self-serviced; administrators can erase them by visitor ID.', 'demech-consent-cookie-scanner' ) . '</p></section></div>';
        echo '<section class="pg-card"><h3>' . esc_html__( 'Coverage and limitations', 'demech-consent-cookie-scanner' ) . '</h3><p>' . esc_html__( 'These tools cover records stored by Demech Consent and WordPress privacy exporters. They cannot automatically collect or delete customer data held by external marketing services, hosting providers, analytics vendors, or unrelated plugins.', 'demech-consent-cookie-scanner' ) . '</p></section>';
    }

    private static function diagnostics() {
        $s = DMEC_Settings::get();
        $checks = array(
            array( __( 'HTTPS site URL', 'demech-consent-cookie-scanner' ), 'https' === wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ), __( 'Use HTTPS before production.', 'demech-consent-cookie-scanner' ) ),
            array( __( 'Daily page scanner scheduled', 'demech-consent-cookie-scanner' ), (bool) wp_next_scheduled( 'dmec_scheduled_scan' ), __( 'WP-Cron requires site traffic or a real scheduled cron trigger.', 'demech-consent-cookie-scanner' ) ),
            array( __( 'Audit log cleanup scheduled', 'demech-consent-cookie-scanner' ), (bool) wp_next_scheduled( 'dmec_purge_logs' ), __( 'Check WP-Cron configuration.', 'demech-consent-cookie-scanner' ) ),
            array( __( 'Early dynamic guard enabled', 'demech-consent-cookie-scanner' ), (bool) $s['dynamic_guard'], __( 'Disabled: dynamically inserted known trackers might bypass blocking.', 'demech-consent-cookie-scanner' ) ),
            array( __( 'WP Consent API available', 'demech-consent-cookie-scanner' ), function_exists( 'wp_has_consent' ), __( 'Optional interoperability plugin is not active.', 'demech-consent-cookie-scanner' ) ),
            array( __( 'Visitor privacy receipts enabled', 'demech-consent-cookie-scanner' ), (bool) $s['consent_receipts'], __( 'Anonymous visitors cannot use consent history self-service when disabled.', 'demech-consent-cookie-scanner' ) ),
        );
        echo '<div class="pg-section-title"><div><h2>' . esc_html__( 'Diagnostics & release checks', 'demech-consent-cookie-scanner' ) . '</h2><p>' . esc_html__( 'Configuration checks are not a substitute for a fresh-browser network audit.', 'demech-consent-cookie-scanner' ) . '</p></div></div><section class="pg-card"><h3>' . esc_html__( 'Configuration checks', 'demech-consent-cookie-scanner' ) . '</h3>';
        foreach ( $checks as $check ) {
            echo '<div class="pg-status-line"><span>' . esc_html( $check[0] ) . '</span><strong class="' . ( $check[1] ? 'pg-green' : 'pg-warning' ) . '">' . esc_html( $check[1] ? __( 'OK', 'demech-consent-cookie-scanner' ) : __( 'Needs review', 'demech-consent-cookie-scanner' ) ) . '</strong></div>';
            if ( ! $check[1] ) { echo '<p class="pg-muted">' . esc_html( $check[2] ) . '</p>'; }
        }
        echo '</section><section class="pg-card"><h3>' . esc_html__( 'Production verification checklist', 'demech-consent-cookie-scanner' ) . '</h3><ol class="pg-diagnostics-checklist"><li>' . esc_html__( 'Clear site/CDN caches after deployment and verify head script order.', 'demech-consent-cookie-scanner' ) . '</li><li>' . esc_html__( 'In a fresh browser, reject consent and inspect Network, Cookies and Storage.', 'demech-consent-cookie-scanner' ) . '</li><li>' . esc_html__( 'Accept analytics only and check Google Analytics while marketing remains blocked.', 'demech-consent-cookie-scanner' ) . '</li><li>' . esc_html__( 'Withdraw consent and confirm requests stop after reload.', 'demech-consent-cookie-scanner' ) . '</li><li>' . esc_html__( 'Test WooCommerce checkout, page builders, embeds, logged-in users, mobile and keyboard navigation.', 'demech-consent-cookie-scanner' ) . '</li><li>' . esc_html__( 'Review legal documentation and third-party data processing separately.', 'demech-consent-cookie-scanner' ) . '</li></ol></section>';
    }

    private static function logs() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin operates on its own private, time-sensitive consent-history table; these reads/writes should not be cached.
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT visitor_id,decision,categories,policy_version,created_at FROM %i ORDER BY id DESC LIMIT 50', DMEC_Migration::consent_table() ), ARRAY_A );
        echo '<div class="pg-section-title"><div><h2>' . esc_html__( 'Consent history', 'demech-consent-cookie-scanner' ) . '</h2><p>' . esc_html__( 'Pseudonymous decisions and policy versions. No IP addresses are stored in the audit table.', 'demech-consent-cookie-scanner' ) . '</p></div>';
        self::form_open( 'export_logs' );
        echo '<button class="pg-button pg-button-outline">' . esc_html__( 'Export last 10,000 events ↓', 'demech-consent-cookie-scanner' ) . '</button></form></div><section class="pg-card pg-log-card">';
        if ( ! $rows ) { echo '<div class="pg-empty"><span>◎</span><h3>' . esc_html__( 'No decisions recorded', 'demech-consent-cookie-scanner' ) . '</h3><p>' . esc_html__( 'Events will appear after visitors submit choices.', 'demech-consent-cookie-scanner' ) . '</p></div>'; }
        else {
            echo '<div class="pg-table-wrap"><table class="pg-log-table"><thead><tr><th>' . esc_html__( 'Timestamp (UTC)', 'demech-consent-cookie-scanner' ) . '</th><th>' . esc_html__( 'Visitor ID', 'demech-consent-cookie-scanner' ) . '</th><th>' . esc_html__( 'Decision', 'demech-consent-cookie-scanner' ) . '</th><th>' . esc_html__( 'Permissions', 'demech-consent-cookie-scanner' ) . '</th><th>' . esc_html__( 'Policy', 'demech-consent-cookie-scanner' ) . '</th></tr></thead><tbody>';
            foreach ( $rows as $row ) {
                $categories = json_decode( $row['categories'], true );
                $granted = is_array( $categories ) ? implode( ', ', array_keys( array_filter( $categories ) ) ) : '—';
                echo '<tr><td>' . esc_html( $row['created_at'] ) . '</td><td><code title="' . esc_attr( $row['visitor_id'] ) . '">' . esc_html( substr( $row['visitor_id'], 0, 8 ) ) . '…</code></td><td><span class="pg-pill pg-neutral">' . esc_html( $row['decision'] ) . '</span></td><td>' . esc_html( $granted ) . '</td><td>' . esc_html( $row['policy_version'] ) . '</td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</section><section class="pg-card"><div class="pg-card-header"><div><h3>' . esc_html__( 'Erase consent history for a visitor', 'demech-consent-cookie-scanner' ) . '</h3><p>' . esc_html__( 'Remove entries using the pseudonymous visitor ID from an export. This does not erase data held by third parties.', 'demech-consent-cookie-scanner' ) . '</p></div></div>';
        self::form_open( 'erase_visitor', 'pg-erase-form' );
        echo '<label class="pg-field"><span>' . esc_html__( 'Full visitor UUID', 'demech-consent-cookie-scanner' ) . '</span><input type="text" name="visitor_id" pattern="[a-fA-F0-9-]{36}" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx" required></label><button class="pg-button pg-button-outline">' . esc_html__( 'Erase matching events', 'demech-consent-cookie-scanner' ) . '</button></form></section>';
    }
}
