<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** A single inventory with same-site server and administrator-browser collection methods. */
final class DMEC_Scanner {
    const OPTION = 'dmec_scan_report';

    public static function init() {
        add_action( 'dmec_scheduled_scan', array( __CLASS__, 'scheduled' ) );
        add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
    }

    public static function scheduled() {
        if ( DMEC_Settings::get()['scan_enabled'] ) { DMEC_Scan_Queue::begin( 'scheduled' ); DMEC_Scan_Queue::advance(); }
    }

    public static function routes() {
        foreach ( array( 'demech-consent-cookie-scanner/v1', 'privacy-gate/v1' ) as $namespace ) {
            register_rest_route( $namespace, '/browser-scan', array(
                'methods' => 'POST',
                'callback' => array( __CLASS__, 'browser_report' ),
                'permission_callback' => static function () { return current_user_can( 'manage_options' ); },
            ) );
        }
    }

    /** Include a transition from the 0.1.x mixed report without losing existing findings. */
    public static function report() {
        $stored = get_option( self::OPTION, array() );
        $empty = array(
            'schema' => 2,
            'server' => array( 'scanned_at' => null, 'pages' => array(), 'services' => array(), 'cookies' => array(), 'warnings' => array(), 'recommendations' => array() ),
            'browser' => array( 'scanned_at' => null, 'services' => array(), 'cookies' => array(), 'storage' => array(), 'consent' => array(), 'url' => '', 'warnings' => array() ),
        );
        if ( ! is_array( $stored ) ) { return $empty; }
        if ( isset( $stored['schema'] ) && 2 === (int) $stored['schema'] ) {
            $parsed = wp_parse_args( $stored, $empty );
            foreach ( array( 'server', 'browser' ) as $part ) {
                $parsed[ $part ] = wp_parse_args( isset( $parsed[ $part ] ) && is_array( $parsed[ $part ] ) ? $parsed[ $part ] : array(), $empty[ $part ] );
            }
            return self::hide_internal_cookies( $parsed );
        }
        if ( ! $stored ) { return $empty; }
        $empty['server']['scanned_at'] = isset( $stored['scanned_at'] ) ? $stored['scanned_at'] : null;
        $empty['server']['pages'] = isset( $stored['pages'] ) && is_array( $stored['pages'] ) ? $stored['pages'] : array();
        $empty['browser']['scanned_at'] = isset( $stored['browser_checked_at'] ) ? $stored['browser_checked_at'] : null;
        $empty['browser']['storage'] = isset( $stored['storage'] ) && is_array( $stored['storage'] ) ? $stored['storage'] : array();
        foreach ( array( 'services', 'cookies' ) as $key ) {
            foreach ( isset( $stored[ $key ] ) ? (array) $stored[ $key ] : array() as $item ) {
                if ( ! is_array( $item ) ) { continue; }
                $source = isset( $item['source'] ) ? $item['source'] : '';
                $target = 0 === strpos( $source, 'Live browser' ) ? 'browser' : 'server';
                $empty[ $target ][ $key ][] = $item;
            }
        }
        return self::hide_internal_cookies( $empty );
    }

    /** Preserve stored scan evidence while hiding Demech Consent's own cookie from old reports. */
    private static function hide_internal_cookies( $report ) {
        foreach ( array( 'server', 'browser' ) as $method ) {
            if ( empty( $report[ $method ]['cookies'] ) || ! is_array( $report[ $method ]['cookies'] ) ) { continue; }
            $report[ $method ]['cookies'] = array_values( array_filter( $report[ $method ]['cookies'], static function ( $cookie ) {
                return is_array( $cookie ) && ! DMEC_Catalog::is_internal_cookie( isset( $cookie['name'] ) ? $cookie['name'] : '' );
            } ) );
        }
        return $report;
    }

    /** Scanner targets are always same-origin: no arbitrary URL fetching or remote sitemap traversal. */
    public static function targets() {
        $settings = DMEC_Settings::get();
        $max = min( 2000, max( 50, (int) $settings['scan_max_pages'] ) );
        $urls = array( home_url( '/' ) );
        $entries = preg_split( '/\r?\n/', (string) $settings['scan_extra_urls'] );
        foreach ( array_slice( (array) $entries, 0, 30 ) as $entry ) {
            $entry = trim( $entry );
            if ( '' === $entry ) { continue; }
            $url = 0 === strpos( $entry, '/' ) ? home_url( $entry ) : $entry;
            if ( self::same_site_url( $url ) ) { $urls[] = esc_url_raw( $url ); }
        }
        if ( ! empty( $settings['scan_sitemap'] ) ) {
            // WordPress commonly serves a sitemap index first. Follow at most three same-site sitemap documents.
            $queue = array( home_url( '/wp-sitemap.xml' ) );
            $sitemap_count = 0;
            while ( $queue && $sitemap_count < 12 && count( $urls ) < $max ) {
                $sitemap = array_shift( $queue );
                if ( ! self::same_site_url( $sitemap ) ) { continue; }
                ++$sitemap_count;
                $response = wp_safe_remote_get( $sitemap, array( 'timeout' => 3, 'redirection' => 0, 'limit_response_size' => 512 * 1024 ) );
                if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) { continue; }
                $xml = wp_remote_retrieve_body( $response );
                if ( ! preg_match_all( '~<loc>\s*([^<]{1,1000})\s*</loc>~i', $xml, $hits ) ) { continue; }
                foreach ( array_slice( $hits[1], 0, 2000 ) as $item ) {
                    $url = html_entity_decode( trim( $item ), ENT_QUOTES, 'UTF-8' );
                    if ( ! self::same_site_url( $url ) ) { continue; }
                    if ( false !== strpos( $xml, '<sitemapindex' ) ) {
                        if ( preg_match( '~\.xml(?:\?.*)?$~i', (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) { $queue[] = $url; }
                    } else { $urls[] = $url; }
                    if ( count( $urls ) >= $max ) { break; }
                }
            }
        }
        $posts = get_posts( array( 'post_type' => array( 'page', 'post', 'product' ), 'post_status' => 'publish', 'numberposts' => $max, 'orderby' => 'date' ) );
        foreach ( $posts as $post ) {
            $url = get_permalink( $post );
            if ( self::same_site_url( $url ) ) { $urls[] = $url; }
        }
        return array_slice( array_values( array_unique( array_map( static function ( $url ) { return strtok( $url, '?#' ); }, $urls ) ) ), 0, $max );
    }

    public static function same_site_url( $url ) {
        if ( ! is_string( $url ) || strlen( $url ) > 1000 ) { return false; }
        $site = wp_parse_url( home_url( '/' ) );
        $target = wp_parse_url( $url );
        if ( ! is_array( $target ) || ! is_array( $site ) || isset( $target['user'] ) || isset( $target['pass'] ) ) { return false; }
        foreach ( array( 'scheme', 'host' ) as $part ) {
            if ( ! isset( $site[ $part ], $target[ $part ] ) || strtolower( $site[ $part ] ) !== strtolower( $target[ $part ] ) ) { return false; }
        }
        return (int) ( isset( $site['port'] ) ? $site['port'] : ( 'https' === $site['scheme'] ? 443 : 80 ) ) ===
               (int) ( isset( $target['port'] ) ? $target['port'] : ( 'https' === $target['scheme'] ? 443 : 80 ) );
    }

    /** Runs from WP-Cron and from the admin Scan now button; no JavaScript executes. */
    public static function scan( $urls = null, $persist = true, $time_budget = 18 ) {
        $report = self::report();
        $server = array( 'scanned_at' => current_time( 'mysql', true ), 'pages' => array(), 'services' => array(), 'cookies' => array(), 'warnings' => array(), 'recommendations' => array() );
        $found_services = array();
        $found_cookies = array();
                $services = DMEC_Settings::get()['services'];
        $started_at = microtime( true );
        foreach ( is_array( $urls ) ? $urls : self::targets() as $url ) {
            if ( microtime( true ) - $started_at > $time_budget ) {
                $server['warnings'][] = __( 'Scan time budget reached. Increase server resources or lower the maximum page count.', 'demech-consent-cookie-scanner' );
                break;
            }
            if ( ! self::same_site_url( $url ) ) { continue; }
            $response = wp_safe_remote_get( $url, array(
                'timeout' => 3, 'redirection' => 0, 'limit_response_size' => 1024 * 1024,
                'user-agent' => 'DemechConsentScanner/' . DMEC_VERSION . '; ' . home_url( '/' ),
            ) );
            if ( is_wp_error( $response ) ) {
                $server['pages'][] = array( 'url' => $url, 'status' => $response->get_error_message() );
                continue;
            }
            $status = (int) wp_remote_retrieve_response_code( $response );
            $server['pages'][] = array( 'url' => $url, 'status' => (string) $status );
            if ( 200 !== $status ) { continue; }
            $html = wp_remote_retrieve_body( $response );
            foreach ( $services as $service ) {
                foreach ( $service['patterns'] as $pattern ) {
                    if ( '' !== $pattern && false !== stripos( $html, $pattern ) ) {
                        $found_services[ $service['id'] ] = isset( $found_services[ $service['id'] ] ) ? $found_services[ $service['id'] ] : array( 'id' => $service['id'], 'name' => $service['name'], 'category' => $service['category'], 'source' => 'HTML signature', 'locations' => array() );
                        if ( count( $found_services[ $service['id'] ]['locations'] ) < 5 ) { $found_services[ $service['id'] ]['locations'][] = strtok( $url, '?' ); }
                        $found_services[ $service['id'] ]['locations'] = array_values( array_unique( $found_services[ $service['id'] ]['locations'] ) );
                        break;
                    }
                }
            }
            foreach ( wp_remote_retrieve_cookies( $response ) as $cookie ) {
                if ( ! isset( $cookie->name ) ) { continue; }
                $name = substr( sanitize_text_field( $cookie->name ), 0, 100 );
                if ( '' === $name || DMEC_Catalog::is_internal_cookie( $name ) ) { continue; }
                $known = DMEC_Catalog::cookie_match( $name );
                $found_cookies[ $name ] = isset( $found_cookies[ $name ] ) ? $found_cookies[ $name ] : array( 'name' => $name, 'service' => $known ? $known['name'] : 'Unknown', 'source' => 'HTTP Set-Cookie', 'category' => $known ? $known['category'] : 'unknown', 'locations' => array() );
                // A response header is stronger evidence than an HTML string match.
                $found_cookies[ $name ]['source'] = 'HTTP Set-Cookie';
                if ( count( $found_cookies[ $name ]['locations'] ) < 5 ) { $found_cookies[ $name ]['locations'][] = strtok( $url, '?' ); }
                $found_cookies[ $name ]['locations'] = array_values( array_unique( $found_cookies[ $name ]['locations'] ) );
                if ( $known && 'necessary' !== $known['category'] ) {
                    /* translators: %s: detected cookie name. */
                    $server['warnings'][ 'cookie:' . $name ] = sprintf( __( 'Review optional cookie %s: it was present in a response without scanner consent.', 'demech-consent-cookie-scanner' ), $name );
                }
            }
            if ( preg_match_all( '/document\s*\.\s*cookie\s*=\s*[\'\"]([^=;\'\"]{1,100})=/i', $html, $matches ) ) {
                foreach ( $matches[1] as $name ) {
                    $name = substr( sanitize_text_field( $name ), 0, 100 );
                    if ( ! $name || DMEC_Catalog::is_internal_cookie( $name ) ) { continue; }
                    $known = DMEC_Catalog::cookie_match( $name );
                    if ( ! isset( $found_cookies[ $name ] ) ) { $found_cookies[ $name ] = array( 'name' => $name, 'service' => $known ? $known['name'] : 'Unknown', 'source' => 'Possible JS assignment', 'category' => $known ? $known['category'] : 'unknown', 'locations' => array() ); }
                    if ( count( $found_cookies[ $name ]['locations'] ) < 5 ) { $found_cookies[ $name ]['locations'][] = strtok( $url, '?' ); }
                    $found_cookies[ $name ]['locations'] = array_values( array_unique( $found_cookies[ $name ]['locations'] ) );
                }
            }
        }
        $server['services'] = array_values( $found_services );
        $server['cookies'] = array_values( $found_cookies );
        foreach ( $found_services as $detected ) {
            /* translators: %1$s: service name; %2$s: consent category. */
            $server['recommendations'][] = sprintf( __( 'Verify %1$s is blocked before %2$s consent.', 'demech-consent-cookie-scanner' ), $detected['name'], $detected['category'] );
        }
        $server['warnings'] = array_values( $server['warnings'] );
        $report['server'] = $server;
        if ( $persist ) { update_option( self::OPTION, $report, false ); }
        return $report;
    }

    /** An administrator explicitly opens the homepage to collect the current browser state. */
    public static function browser_report( WP_REST_Request $request ) {
        $cookies = $request->get_param( 'cookies' );
        $storage = $request->get_param( 'storage' );
        $resources = $request->get_param( 'resources' );
        $consent = $request->get_param( 'consent' );
        $origin_page = $request->get_param( 'page' );
        $origin_page = is_string( $origin_page ) && self::same_site_url( $origin_page ) ? strtok( $origin_page, '?' ) : home_url( '/' );
        $report = self::report();
        $browser = array( 'scanned_at' => current_time( 'mysql', true ), 'services' => array(), 'cookies' => array(), 'storage' => array(), 'consent' => array(), 'url' => $origin_page, 'warnings' => array() );
        $cookie_map = array();
        foreach ( array_slice( is_array( $cookies ) ? $cookies : array(), 0, 100 ) as $name ) {
            if ( ! is_string( $name ) ) { continue; }
            $name = substr( sanitize_text_field( $name ), 0, 100 );
            if ( '' === $name || DMEC_Catalog::is_internal_cookie( $name ) ) { continue; }
            $known = DMEC_Catalog::cookie_match( $name );
            $cookie_map[ $name ] = array( 'name' => $name, 'service' => $known ? $known['name'] : 'Unknown', 'source' => 'Browser cookie', 'category' => $known ? $known['category'] : 'unknown', 'locations' => array( $origin_page ) );
        }
        $browser['cookies'] = array_values( $cookie_map );
        foreach ( array_slice( is_array( $storage ) ? $storage : array(), 0, 100 ) as $key ) {
            if ( is_string( $key ) && '' !== $key ) { $browser['storage'][] = substr( sanitize_text_field( $key ), 0, 100 ); }
        }
        $service_map = array();
        foreach ( array_slice( is_array( $resources ) ? $resources : array(), 0, 150 ) as $resource ) {
            if ( ! is_string( $resource ) ) { continue; }
            $service = DMEC_Catalog::find( substr( esc_url_raw( $resource ), 0, 400 ), 'url', true );
            if ( $service ) {
                $service_map[ $service['id'] ] = isset( $service_map[ $service['id'] ] ) ? $service_map[ $service['id'] ] : array( 'id' => $service['id'], 'name' => $service['name'], 'category' => $service['category'], 'source' => 'Browser resource', 'locations' => array() );
                $safe_resource = strtok( substr( esc_url_raw( $resource ), 0, 400 ), '?' );
                if ( count( $service_map[ $service['id'] ]['locations'] ) < 5 ) { $service_map[ $service['id'] ]['locations'][] = $safe_resource; }
                $service_map[ $service['id'] ]['locations'] = array_values( array_unique( $service_map[ $service['id'] ]['locations'] ) );
            }
        }
        $browser['services'] = array_values( $service_map );
        if ( is_array( $consent ) ) {
            foreach ( array( 'preferences', 'analytics', 'marketing' ) as $key ) {
                if ( isset( $consent[ $key ] ) && is_bool( $consent[ $key ] ) ) { $browser['consent'][ $key ] = $consent[ $key ]; }
            }
        }
        foreach ( $browser['services'] as $service ) {
            if ( isset( $browser['consent'][ $service['category'] ] ) && false === $browser['consent'][ $service['category'] ] ) {
                /* translators: %1$s: service name; %2$s: consent category. */
                $browser['warnings'][] = sprintf( __( 'Investigate: %1$s loaded while %2$s consent was denied.', 'demech-consent-cookie-scanner' ), $service['name'], $service['category'] );
            }
        }
        foreach ( $browser['cookies'] as $cookie ) {
            if ( isset( $cookie['category'], $browser['consent'][ $cookie['category'] ] ) && false === $browser['consent'][ $cookie['category'] ] ) {
                /* translators: %s: detected service or cookie name. */
                $browser['warnings'][] = sprintf( __( 'Investigate: cookie %s was visible while consent was denied.', 'demech-consent-cookie-scanner' ), $cookie['name'] );
            }
        }
        $browser['warnings'] = array_values( array_unique( $browser['warnings'] ) );
        $report['browser'] = $browser;
        update_option( self::OPTION, $report, false );
        return rest_ensure_response( array( 'saved' => true, 'cookieCount' => count( $browser['cookies'] ), 'serviceCount' => count( $browser['services'] ) ) );
    }
}
