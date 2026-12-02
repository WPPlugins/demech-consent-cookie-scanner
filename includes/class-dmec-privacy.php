<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Privacy rights: anonymous receipt self-service and WordPress verified email requests. */
final class DMEC_Privacy {
    public static function install() {
        // Consent schema is installed by DMEC_Consent::install().
    }

    public static function init() {
        add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
        add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
    }

    public static function routes() {
        foreach ( array( 'demech-consent-cookie-scanner/v1', 'privacy-gate/v1' ) as $namespace ) {
            foreach ( array( 'export', 'erase' ) as $action ) {
                register_rest_route( $namespace, '/receipt/' . $action, array(
                    'methods' => 'POST',
                    'callback' => array( __CLASS__, 'receipt_' . $action ),
                    'permission_callback' => '__return_true',
                ) );
            }
        }
    }

    public static function token_hash( $token ) {
        return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
    }

    public static function valid_id( $id ) {
        return is_string( $id ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $id );
    }

    public static function valid_token( $token ) {
        return is_string( $token ) && 1 === preg_match( '/^[a-f0-9]{64}$/i', $token );
    }

    /** Tombstone a deleted receipt so delayed consent requests cannot resurrect it. */
    public static function erasure_key( $id, $receipt_hash ) {
        return 'dmec_erased_' . substr( hash_hmac( 'sha256', $id . ':' . $receipt_hash, wp_salt( 'secure_auth' ) ), 0, 32 );
    }

    public static function receipt_credentials( $request ) {
        if ( ! DMEC_Settings::get()['consent_receipts'] ) {
            return new WP_Error( 'dmec_disabled', 'Consent receipt self-service is disabled.', array( 'status' => 404 ) );
        }
        // Bound anonymous attempts without retaining the raw IP address.
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
        $limit_key = 'dmec_receipt_rate_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 30 );
        $attempts = (int) get_transient( $limit_key );
        if ( $attempts >= 120 ) { return new WP_Error( 'dmec_rate_limited', 'Too many requests.', array( 'status' => 429 ) ); }
        set_transient( $limit_key, $attempts + 1, HOUR_IN_SECONDS );
        $data = $request->get_json_params();
        $id = is_array( $data ) && isset( $data['visitorId'] ) ? $data['visitorId'] : '';
        $token = is_array( $data ) && isset( $data['receipt'] ) ? $data['receipt'] : '';
        if ( ! self::valid_id( $id ) || ! self::valid_token( $token ) ) {
            return new WP_Error( 'dmec_invalid_receipt', 'Consent receipt unavailable.', array( 'status' => 403 ) );
        }
        // The random secret is not in a URL or a PHP cookie. It is only supplied explicitly by the visitor's browser.
        $origin = $request->get_header( 'origin' );
        if ( $origin && ! DMEC_Consent::same_origin( $origin ) ) {
            return new WP_Error( 'dmec_bad_origin', 'Invalid origin.', array( 'status' => 403 ) );
        }
        $hash = self::token_hash( $token );
        global $wpdb;
        $table = DMEC_Migration::consent_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin operates on its own private, time-sensitive consent-history table; these reads/writes should not be cached.
        $exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE visitor_id = %s AND receipt_hash = %s LIMIT 1", $table, $id, $hash ) );
        if ( ! $exists ) { return new WP_Error( 'dmec_no_receipt', 'No matching receipt records.', array( 'status' => 404 ) ); }
        return array( $id, $hash );
    }

    public static function receipt_export( $request ) {
        $auth = self::receipt_credentials( $request );
        if ( is_wp_error( $auth ) ) { return $auth; }
        global $wpdb;
        $table = DMEC_Migration::consent_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin operates on its own private, time-sensitive consent-history table; these reads/writes should not be cached.
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT decision, categories, policy_version, created_at, event_mac FROM %i WHERE visitor_id = %s AND receipt_hash = %s ORDER BY id DESC LIMIT 500",
            $table, $auth[0], $auth[1]
        ), ARRAY_A );
        $events = array();
        foreach ( $rows as $row ) {
            $events[] = array(
                'decision' => $row['decision'],
                'categories' => json_decode( $row['categories'], true ),
                'policyVersion' => $row['policy_version'],
                'timestampUtc' => $row['created_at'],
                'integrity' => DMEC_Consent::verify_event( $auth[0], $row ) ? 'valid' : 'unverified',
            );
        }
        return rest_ensure_response( array( 'visitorId' => $auth[0], 'events' => $events, 'limited' => count( $rows ) >= 500 ) );
    }

    public static function receipt_erase( $request ) {
        $auth = self::receipt_credentials( $request );
        if ( is_wp_error( $auth ) ) { return $auth; }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin operates on its own private, time-sensitive consent-history table; these reads/writes should not be cached.
        $deleted = $wpdb->delete( DMEC_Migration::consent_table(), array( 'visitor_id' => $auth[0], 'receipt_hash' => $auth[1] ), array( '%s', '%s' ) );
        if ( false === $deleted ) { return new WP_Error( 'dmec_delete_failed', 'Could not erase receipt records.', array( 'status' => 500 ) ); }
        if ( $deleted < 1 ) { return new WP_Error( 'dmec_delete_empty', 'No matching history was erased.', array( 'status' => 409 ) ); }
        set_transient( self::erasure_key( $auth[0], $auth[1] ), 1, DAY_IN_SECONDS );
        return rest_ensure_response( array( 'erased' => true, 'count' => (int) $deleted ) );
    }

    public static function exporters( $exporters ) {
        $exporters['demech-consent-cookie-scanner'] = array( 'exporter_friendly_name' => __( 'Demech Consent consent history', 'demech-consent-cookie-scanner' ), 'callback' => array( __CLASS__, 'export_account' ) );
        return $exporters;
    }

    public static function erasers( $erasers ) {
        $erasers['demech-consent-cookie-scanner'] = array( 'eraser_friendly_name' => __( 'Demech Consent consent history', 'demech-consent-cookie-scanner' ), 'callback' => array( __CLASS__, 'erase_account' ) );
        return $erasers;
    }

    /** WordPress verifies the request email before dispatching these core privacy callbacks. */
    public static function export_account( $email, $page = 1 ) {
        $user = get_user_by( 'email', $email );
        if ( ! $user ) { return array( 'data' => array(), 'done' => true ); }
        global $wpdb;
        $table = DMEC_Migration::consent_table();
        $limit = 50;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin operates on its own private, time-sensitive consent-history table; these reads/writes should not be cached.
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, decision, categories, policy_version, created_at FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT %d OFFSET %d", $table, $user->ID, $limit, max( 0, ( (int) $page - 1 ) * $limit ) ) );
        $data = array();
        foreach ( $rows as $row ) {
            $data[] = array( 'group_id' => 'demech-consent-cookie-scanner', 'group_label' => __( 'Demech Consent consent history', 'demech-consent-cookie-scanner' ),
                'item_id' => 'pg-' . $row->id, 'data' => array(
                    array( 'name' => __( 'Decision', 'demech-consent-cookie-scanner' ), 'value' => $row->decision ),
                    array( 'name' => __( 'Categories', 'demech-consent-cookie-scanner' ), 'value' => $row->categories ),
                    array( 'name' => __( 'Policy version', 'demech-consent-cookie-scanner' ), 'value' => $row->policy_version ),
                    array( 'name' => __( 'Timestamp (UTC)', 'demech-consent-cookie-scanner' ), 'value' => $row->created_at ),
                ),
            );
        }
        return array( 'data' => $data, 'done' => count( $rows ) < $limit );
    }

    public static function erase_account( $email, $page = 1 ) {
        $user = get_user_by( 'email', $email );
        if ( ! $user ) { return array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true ); }
        global $wpdb;
        $table = DMEC_Migration::consent_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin operates on its own private, time-sensitive consent-history table; these reads/writes should not be cached.
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT 50", $table, $user->ID ) );
        $deleted = 0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin operates on its own private, time-sensitive consent-history table; these reads/writes should not be cached.
        foreach ( $ids as $id ) { $deleted += (int) $wpdb->delete( $table, array( 'id' => (int) $id ), array( '%d' ) ); }
        return array( 'items_removed' => $deleted > 0, 'items_retained' => false, 'messages' => array(), 'done' => count( $ids ) < 50 );
    }
}
