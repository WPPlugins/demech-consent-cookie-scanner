<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Current-session JavaScript observations submitted by the authenticated admin scanner. */
final class DMEC_Browser_Audit {
    public static function save( $input, $run_id ) {
        $report = DMEC_Scanner::report();
        if ( empty( $report['server']['run_id'] ) || ! is_string( $run_id ) ||
            ! hash_equals( (string) $report['server']['run_id'], $run_id ) ) {
            return new WP_Error( 'dmec_scan_stale', __( 'The scan changed. Please scan again.', 'demech-consent-cookie-scanner' ), array( 'status' => 409 ) );
        }
        $browser = array( 'scanned_at' => current_time( 'mysql', true ), 'pages' => array(), 'services' => array(),
            'cookies' => array(), 'storage' => array(), 'consent' => array(), 'url' => '', 'warnings' => array(),
            'run_id' => $run_id, 'mode' => 'current-session' );
        $cookies = array();
        $services = array();
        $storage = array();
        $allowed = array_column( $report['server']['pages'], 'url' );
        foreach ( array_slice( is_array( $input ) ? $input : array(), 0, 8 ) as $page ) {
            if ( ! is_array( $page ) || empty( $page['url'] ) || ! is_string( $page['url'] ) ||
                ! DMEC_Scanner::same_site_url( $page['url'] ) || ! in_array( $page['url'], $allowed, true ) ) { continue; }
            $url = strtok( esc_url_raw( $page['url'] ), '?' );
            $failed = ! empty( $page['error'] );
            $browser['pages'][] = array( 'url' => $url, 'status' => $failed ? 'Browser unavailable' : 'Inspected' );
            /* translators: %s: public page URL that the browser could not open. */
            if ( $failed ) { $browser['warnings'][] = sprintf( __( 'Browser check could not open %s.', 'demech-consent-cookie-scanner' ), $url ); continue; }
            $consent = isset( $page['consent'] ) && is_array( $page['consent'] ) ? $page['consent'] : array();
            foreach ( array_slice( isset( $page['cookies'] ) && is_array( $page['cookies'] ) ? $page['cookies'] : array(), 0, 100 ) as $name ) {
                if ( ! is_string( $name ) ) { continue; }
                $name = substr( sanitize_text_field( $name ), 0, 100 );
                if ( ! $name || DMEC_Catalog::is_internal_cookie( $name ) ||
                    preg_match( '/^(wordpress_(?:logged_in|sec|test_cookie|[a-f0-9]{32})|wp-settings-|wp-postpass_)/i', $name ) ) { continue; }
                $known = DMEC_Catalog::cookie_match( $name );
                if ( ! isset( $cookies[ $name ] ) ) {
                    $cookies[ $name ] = array( 'name' => $name, 'service' => $known ? $known['name'] : 'Unknown',
                        'category' => $known ? $known['category'] : 'unknown', 'source' => 'Browser cookie', 'locations' => array() );
                }
                if ( count( $cookies[ $name ]['locations'] ) < 5 ) { $cookies[ $name ]['locations'][] = $url; }
                if ( $known && isset( $consent[ $known['category'] ] ) && false === $consent[ $known['category'] ] ) {
                    /* translators: %1$s: cookie name; %2$s: cookie consent category. */
                    $browser['warnings'][] = sprintf( __( 'Check whether %1$s is set without %2$s consent.', 'demech-consent-cookie-scanner' ), $name, $known['category'] );
                }
            }
            foreach ( array_slice( isset( $page['storage'] ) && is_array( $page['storage'] ) ? $page['storage'] : array(), 0, 100 ) as $key ) {
                if ( is_string( $key ) && '' !== $key ) { $storage[ substr( sanitize_text_field( $key ), 0, 100 ) ] = true; }
            }
            foreach ( array_slice( isset( $page['resources'] ) && is_array( $page['resources'] ) ? $page['resources'] : array(), 0, 200 ) as $resource ) {
                if ( ! is_string( $resource ) || strlen( $resource ) > 1500 ) { continue; }
                $matched = DMEC_Catalog::find( $resource, 'url', true );
                if ( ! $matched ) { continue; }
                $key = $matched['id'];
                if ( ! isset( $services[ $key ] ) ) {
                    $services[ $key ] = array( 'id' => $key, 'name' => $matched['name'],
                        'category' => $matched['category'], 'source' => 'Browser resource', 'locations' => array() );
                }
                $safe = strtok( esc_url_raw( $resource ), '?' );
                if ( count( $services[ $key ]['locations'] ) < 5 && $safe ) { $services[ $key ]['locations'][] = $safe; }
                if ( isset( $consent[ $matched['category'] ] ) && false === $consent[ $matched['category'] ] ) {
                    /* translators: %1$s: tracking service name; %2$s: consent category. */
                    $browser['warnings'][] = sprintf( __( 'Check whether %1$s loads without %2$s consent.', 'demech-consent-cookie-scanner' ), $matched['name'], $matched['category'] );
                }
            }
        }
        $browser['cookies'] = array_values( $cookies );
        $browser['services'] = array_values( $services );
        $browser['storage'] = array_keys( $storage );
        $browser['warnings'] = array_slice( array_values( array_unique( $browser['warnings'] ) ), 0, 60 );
        $report['browser'] = $browser;
        update_option( DMEC_Scanner::OPTION, $report, false );
        return array( 'pages' => count( $browser['pages'] ), 'cookies' => count( $cookies ), 'services' => count( $services ) );
    }
}
