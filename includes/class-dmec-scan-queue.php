<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Resumable, bounded page scanning. One page batch per request or cron tick. */
final class DMEC_Scan_Queue {
    const OPTION = 'dmec_active_scan';
    const BATCH_SIZE = 4;

    public static function init() {
        add_action( 'dmec_continue_scan', array( __CLASS__, 'advance' ) );
    }

    public static function begin( $source = 'manual', $browser_requested = false ) {
        $current = get_option( self::OPTION, array() );
        if ( is_array( $current ) && ! empty( $current['id'] ) && time() - (int) $current['created'] < 72 * 3600 ) {
            if ( 'manual' === $source ) {
                // A retry must honor this administrator's current opt-in choice.
                $current['browser_requested'] = (bool) $browser_requested;
                update_option( self::OPTION, $current, false );
            }
            return self::status( $current );
        }
        $urls = DMEC_Scanner::targets();
        $settings = DMEC_Settings::get();
        $limit = min( 2000, max( 50, (int) $settings['scan_max_pages'] ) );
        $job = array(
            'id' => wp_generate_uuid4(), 'created' => time(), 'source' => $source, 'browser_requested' => (bool) $browser_requested,
            'urls' => $urls, 'cursor' => 0, 'limit_reached' => count( $urls ) >= $limit,
            'server' => array( 'scanned_at' => null, 'pages' => array(), 'services' => array(), 'cookies' => array(), 'warnings' => array(), 'recommendations' => array() ),
        );
        update_option( self::OPTION, $job, false );
        return self::status( $job );
    }

    public static function status( $job = null ) {
        $job = is_array( $job ) ? $job : get_option( self::OPTION, array() );
        if ( empty( $job['id'] ) ) { return array( 'active' => false ); }
        return array( 'active' => true, 'id' => $job['id'], 'checked' => (int) $job['cursor'], 'total' => count( $job['urls'] ) );
    }

    public static function browser_sample( $urls, $max = 8 ) {
        $urls = array_values( array_filter( (array) $urls, array( 'DMEC_Scanner', 'same_site_url' ) ) );
        if ( count( $urls ) <= $max ) { return $urls; }
        // Give the homepage and common high-value template paths priority.
        $selected = array( $urls[0] );
        foreach ( $urls as $url ) {
            $path = strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) );
            if ( preg_match( '~/(contact|contacts|epikoinonia|shop|product|checkout|cart|about|blog)(/|-|$)~', $path ) && ! in_array( $url, $selected, true ) ) {
                $selected[] = $url;
            }
            if ( count( $selected ) >= (int) ceil( $max / 2 ) ) { break; }
        }
        $stride = max( 1, (int) floor( count( $urls ) / $max ) );
        for ( $i = 0; $i < count( $urls ) && count( $selected ) < $max; $i += $stride ) {
            if ( ! in_array( $urls[ $i ], $selected, true ) ) { $selected[] = $urls[ $i ]; }
        }
        return array_slice( $selected, 0, $max );
    }

    public static function advance( $id = '' ) {
        $job = get_option( self::OPTION, array() );
        if ( ! is_array( $job ) || empty( $job['id'] ) ) { return array( 'error' => 'no-active-scan' ); }
        if ( $id && ! hash_equals( (string) $job['id'], (string) $id ) ) { return array( 'error' => 'scan-replaced' ); }
        $url_slice = array_slice( $job['urls'], (int) $job['cursor'], self::BATCH_SIZE );
        if ( $url_slice ) {
            $part = DMEC_Scanner::scan( $url_slice, false, 25 );
            $fresh = $part['server'];
            foreach ( (array) $fresh['pages'] as $page ) { $job['server']['pages'][] = $page; }
            foreach ( array( 'services', 'cookies' ) as $kind ) {
                $key = 'services' === $kind ? 'id' : 'name';
                $existing = array();
                foreach ( $job['server'][ $kind ] as $item ) { if ( isset( $item[ $key ] ) ) { $existing[ $item[ $key ] ] = $item; } }
                foreach ( $fresh[ $kind ] as $item ) {
                    $identity = isset( $item[ $key ] ) ? $item[ $key ] : '';
                    if ( ! $identity ) { continue; }
                    if ( ! isset( $existing[ $identity ] ) ) { $existing[ $identity ] = $item; }
                    else {
                        $previous = isset( $existing[ $identity ]['locations'] ) ? $existing[ $identity ]['locations'] : array();
                        $new = isset( $item['locations'] ) ? $item['locations'] : array();
                        $existing[ $identity ]['locations'] = array_slice( array_values( array_unique( array_merge( $previous, $new ) ) ), 0, 5 );
                        if ( 'cookies' === $kind && 'HTTP Set-Cookie' === $item['source'] ) { $existing[ $identity ]['source'] = $item['source']; }
                    }
                }
                $job['server'][ $kind ] = array_values( $existing );
            }
            foreach ( array( 'warnings', 'recommendations' ) as $key ) {
                $job['server'][ $key ] = array_slice( array_values( array_unique( array_merge( $job['server'][ $key ], (array) $fresh[ $key ] ) ) ), 0, 100 );
            }
            $processed = count( $fresh['pages'] );
            $job['cursor'] += $processed;
            if ( $processed < count( $url_slice ) ) {
                $job['server']['warnings'][] = __( 'Some pages could not be checked within the time limit. The scan will continue.', 'demech-consent-cookie-scanner' );
                if ( 0 === $processed ) { $job['cursor']++; }
            }
        }
        $total = count( $job['urls'] );
        if ( $job['cursor'] < $total ) {
            update_option( self::OPTION, $job, false );
            if ( ! wp_next_scheduled( 'dmec_continue_scan' ) ) {
                wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'dmec_continue_scan' );
            }
            return self::status( $job );
        }
        $report = DMEC_Scanner::report();
        $job['server']['scanned_at'] = current_time( 'mysql', true );
        $job['server']['planned_pages'] = $total;
        $job['server']['scan_source'] = $job['source'];
        $job['server']['run_id'] = $job['id'];
        $job['server']['browser_requested'] = ! empty( $job['browser_requested'] );
        if ( $job['limit_reached'] ) {
            $job['server']['warnings'][] = __( 'The scan reached its safety limit. Raise it in advanced scan settings to cover more pages.', 'demech-consent-cookie-scanner' );
        }
        $report['server'] = $job['server'];
        // An old browser report should never look like part of the new scan.
        $report['browser'] = array( 'scanned_at' => null, 'pages' => array(), 'services' => array(), 'cookies' => array(), 'storage' => array(), 'consent' => array(), 'url' => '', 'warnings' => array() );
        update_option( DMEC_Scanner::OPTION, $report, false );
        if ( 'manual' === $job['source'] ) { update_option( 'dmec_last_manual_scan', time(), false ); }
        delete_option( self::OPTION );
        wp_clear_scheduled_hook( 'dmec_continue_scan' );
        $success_urls = array_column( array_filter( $job['server']['pages'], static function ( $page ) {
            return isset( $page['status'] ) && '200' === (string) $page['status'];
        } ), 'url' );
        $sample = self::browser_sample( $success_urls );
        return array( 'active' => false, 'complete' => true, 'id' => $job['id'], 'checked' => count( $job['server']['pages'] ), 'total' => $total,
            'sample' => $sample );
    }
}
