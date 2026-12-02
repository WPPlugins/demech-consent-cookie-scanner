<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Administrator-initiated, top-level browser inspection on public site pages.
 * Unlike an iframe in wp-admin, these pages execute in their normal origin.
 * This is a current-session diagnostic, NOT an isolated fresh-visitor audit.
 */
final class DMEC_Browser_Walk {
    const MAX_PAGES = 8;
    const TIMEOUT = 30 * MINUTE_IN_SECONDS;

    public static function init() {
        add_action( 'template_redirect', array( __CLASS__, 'disable_cache' ), 0 );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 90 );
        add_action( 'wp_ajax_dmec_browser_walk_step', array( __CLASS__, 'step' ) );
        add_filter( 'redirect_canonical', array( __CLASS__, 'prevent_canonical_redirect' ) );
    }

    private static function sample( $run_id ) {
        $report = DMEC_Scanner::report();
        $scan = isset( $report['server'] ) ? $report['server'] : array();
        if ( ! is_string( $run_id ) || empty( $scan['run_id'] ) ||
            ! hash_equals( (string) $scan['run_id'], $run_id ) || empty( $scan['browser_requested'] ) ) {
            return array();
        }
        $successful = array();
        foreach ( isset( $scan['pages'] ) ? (array) $scan['pages'] : array() as $page ) {
            if ( is_array( $page ) && isset( $page['status'], $page['url'] ) &&
                '200' === (string) $page['status'] && DMEC_Scanner::same_site_url( $page['url'] ) ) {
                $successful[] = $page['url'];
            }
        }
        return DMEC_Scan_Queue::browser_sample( $successful, self::MAX_PAGES );
    }

    public static function start_url( $run_id, $return_to = 'scanner' ) {
        $sample = self::sample( $run_id );
        if ( ! $sample ) { return ''; }
        // The public page must be able to POST to wp-admin without cross-origin
        // credentials/CORS failures. Different path prefixes are fine.
        $site = wp_parse_url( $sample[0] );
        $admin = wp_parse_url( admin_url( 'admin-ajax.php' ) );
        foreach ( array( 'scheme', 'host' ) as $key ) {
            if ( ! isset( $site[ $key ], $admin[ $key ] ) || strtolower( $site[ $key ] ) !== strtolower( $admin[ $key ] ) ) { return ''; }
        }
        $site_port = isset( $site['port'] ) ? (int) $site['port'] : ( 'https' === $site['scheme'] ? 443 : 80 );
        $admin_port = isset( $admin['port'] ) ? (int) $admin['port'] : ( 'https' === $admin['scheme'] ? 443 : 80 );
        if ( $site_port !== $admin_port ) { return ''; }
        return self::page_url( $sample[0], $run_id, 0, $return_to );
    }

    private static function page_url( $url, $run_id, $index, $return_to ) {
        return add_query_arg( array(
            'dmec_scan_view' => $run_id,
            'dmec_scan_page' => $index,
            'dmec_scan_from' => 'overview' === $return_to ? 'overview' : 'scanner',
        ), $url );
    }

    private static function done_url( $return_to, $finished = false ) {
        $args = array( 'page' => 'demech-consent-cookie-scanner', 'tab' => 'overview' === $return_to ? 'overview' : 'scanner' );
        if ( $finished ) {
            $args['dmec_browser_finished'] = 1;
            if ( 'overview' === $return_to ) { $args['dmec_setup'] = 1; }
        }
        return add_query_arg( $args, admin_url( 'admin.php' ) );
    }

    /** Query parameter is ignored for visitors and non-admin accounts. */
    private static function context() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only browser-scan navigation; AJAX writes require capability and nonce checks.
        $run_id = isset( $_GET['dmec_scan_view'] ) && is_string( $_GET['dmec_scan_view'] ) ? sanitize_text_field( wp_unslash( $_GET['dmec_scan_view'] ) ) : '';
        if ( is_admin() || ! current_user_can( 'manage_options' ) || '' === $run_id ) { return false; }
        $sample = self::sample( $run_id );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only an authorized administrator's view index is read.
        $raw_index = isset( $_GET['dmec_scan_page'] ) && is_string( $_GET['dmec_scan_page'] ) ? sanitize_text_field( wp_unslash( $_GET['dmec_scan_page'] ) ) : '0';
        $index = absint( $raw_index );
        if ( ! $sample || ! isset( $sample[ $index ] ) ) { return false; }
        // A scan page must be the expected public route. Do not enable scan UI on arbitrary pages.
        $expected = wp_parse_url( $sample[ $index ], PHP_URL_PATH );
        $actual = wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH );
        if ( rtrim( (string) $expected, '/' ) !== rtrim( (string) $actual, '/' ) ) { return false; }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation; user roles and the expected scanned URL are validated above.
        $raw_from = isset( $_GET['dmec_scan_from'] ) && is_string( $_GET['dmec_scan_from'] ) ? sanitize_key( wp_unslash( $_GET['dmec_scan_from'] ) ) : '';
        $return_to = 'overview' === $raw_from ? 'overview' : 'scanner';
        return array( 'id' => $run_id, 'index' => $index, 'sample' => $sample, 'return_to' => $return_to );
    }

    public static function prevent_canonical_redirect( $redirect ) {
        return self::context() ? false : $redirect;
    }

    public static function disable_cache() {
        if ( ! self::context() ) { return; }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- DONOTCACHEPAGE is the standard cache-plugin interoperability constant.
        if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
        nocache_headers();
        if ( ! headers_sent() ) { header( 'X-Robots-Tag: noindex, nofollow', true ); }
    }

    public static function assets() {
        $context = self::context();
        if ( ! $context ) { return; }
        wp_enqueue_style( 'dmec-browser-walk', DMEC_URL . 'assets/css/browser-walk.css', array(), DMEC_VERSION );
        wp_enqueue_script( 'dmec-browser-walk', DMEC_URL . 'assets/js/browser-walk.js', array(), DMEC_VERSION, false );
        $config = array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( 'dmec_ajax_scan' ),
            'runId' => $context['id'],
            'index' => $context['index'],
            'total' => count( $context['sample'] ),
            'url' => $context['sample'][ $context['index'] ],
            'returnUrl' => self::done_url( $context['return_to'] ),
            'styleUrl' => add_query_arg( 'ver', DMEC_VERSION, DMEC_URL . 'assets/css/browser-walk.css' ),
            'title' => __( 'Demech Consent: checking this page', 'demech-consent-cookie-scanner' ),
            /* translators: %1$d: current page number; %2$d: number of pages in the scan. */
            'progress' => __( 'Browser check: page %1$d of %2$d', 'demech-consent-cookie-scanner' ),
            'info' => __( 'The website is being checked in your browser. Cookie values are never saved.', 'demech-consent-cookie-scanner' ),
            'saving' => __( 'Saving browser findings…', 'demech-consent-cookie-scanner' ),
            'retry' => __( 'Retry this page', 'demech-consent-cookie-scanner' ),
            'cancel' => __( 'Stop and return to results', 'demech-consent-cookie-scanner' ),
            'error' => __( 'Could not save this page. Check your connection and retry.', 'demech-consent-cookie-scanner' ),
        );
        wp_add_inline_script( 'dmec-browser-walk', 'window.DemechConsentBrowserWalk = window.PrivacyGateBrowserWalk = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
    }

    private static function transient_key() {
        return 'dmec_browser_walk_' . get_current_user_id();
    }

    public static function step() {
        if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'dmec_ajax_scan', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied', 'demech-consent-cookie-scanner' ) ), 403 );
        }
        $id = isset( $_POST['run_id'] ) ? sanitize_text_field( wp_unslash( $_POST['run_id'] ) ) : '';
        $sample = self::sample( $id );
        $index = isset( $_POST['index'] ) && is_scalar( $_POST['index'] ) ? absint( $_POST['index'] ) : 0;
        if ( ! $sample || ! isset( $sample[ $index ] ) ) {
            wp_send_json_error( array( 'message' => __( 'This browser scan has expired. Run the scan again.', 'demech-consent-cookie-scanner' ) ), 409 );
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is size-checked and parsed before strict validation by DMEC_Browser_Audit; text sanitization would corrupt JSON.
        $raw = isset( $_POST['page'] ) && is_string( $_POST['page'] ) ? wp_unslash( $_POST['page'] ) : '';
        if ( strlen( $raw ) > 120000 ) {
            wp_send_json_error( array( 'message' => __( 'Browser results were too large to save.', 'demech-consent-cookie-scanner' ) ), 413 );
        }
        $page = json_decode( $raw, true );
        if ( ! is_array( $page ) || ! isset( $page['url'] ) || $page['url'] !== $sample[ $index ] ) {
            wp_send_json_error( array( 'message' => __( 'This scan page does not match the expected address.', 'demech-consent-cookie-scanner' ) ), 400 );
        }
        $key = self::transient_key();
        $stored = get_transient( $key );
        if ( ! is_array( $stored ) || ! isset( $stored['id'] ) || $stored['id'] !== $id ) {
            if ( 0 !== $index ) {
                wp_send_json_error( array( 'message' => __( 'The scan session ended. Start another scan.', 'demech-consent-cookie-scanner' ) ), 409 );
            }
            $stored = array( 'id' => $id, 'pages' => array(), 'return_to' => 'scanner' );
        }
        // Reject skipped steps rather than presenting partial coverage as a full scan.
        for ( $i = 0; $i < $index; ++$i ) {
            if ( ! isset( $stored['pages'][ $i ] ) ) {
                wp_send_json_error( array( 'message' => __( 'A page was skipped. Please run the scan again.', 'demech-consent-cookie-scanner' ) ), 409 );
            }
        }
        $stored['pages'][ $index ] = $page;
        $return_to = isset( $_POST['return_to'] ) && 'overview' === sanitize_key( wp_unslash( $_POST['return_to'] ) ) ? 'overview' : 'scanner';
        $stored['return_to'] = $return_to;
        if ( $index + 1 < count( $sample ) ) {
            set_transient( $key, $stored, self::TIMEOUT );
            wp_send_json_success( array( 'complete' => false,
                'nextUrl' => self::page_url( $sample[ $index + 1 ], $id, $index + 1, $return_to ),
                'checked' => $index + 1, 'total' => count( $sample ) ) );
        }
        ksort( $stored['pages'], SORT_NUMERIC );
        $result = DMEC_Browser_Audit::save( array_values( $stored['pages'] ), $id );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ), 409 );
        }
        delete_transient( $key );
        wp_send_json_success( array( 'complete' => true, 'checked' => count( $stored['pages'] ),
            'returnUrl' => self::done_url( $return_to, true ), 'summary' => $result ) );
    }
}
