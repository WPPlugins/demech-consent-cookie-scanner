<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Human-readable scan follow-up. Observations are NOT proof of compliance or of a tracking violation. */
final class DMEC_Insights {
    public static function detected_services( $report = null ) {
        $report = is_array( $report ) ? $report : DMEC_Scanner::report();
        $found = array();
        $configured = array();
        foreach ( DMEC_Settings::get()['services'] as $rule ) { $configured[ $rule['id'] ] = $rule; }
        foreach ( array( 'server', 'browser' ) as $method ) {
            $items = isset( $report[ $method ]['services'] ) && is_array( $report[ $method ]['services'] ) ? $report[ $method ]['services'] : array();
            foreach ( $items as $item ) {
                if ( ! is_array( $item ) || empty( $item['id'] ) ) { continue; }
                $id = sanitize_key( $item['id'] );
                if ( ! $id ) { continue; }
                if ( ! isset( $found[ $id ] ) ) {
                    $rule = isset( $configured[ $id ] ) ? $configured[ $id ] : null;
                    $found[ $id ] = array(
                        'id' => $id,
                        'name' => $rule ? $rule['name'] : ( isset( $item['name'] ) ? sanitize_text_field( $item['name'] ) : $id ),
                        'category' => $rule ? $rule['category'] : ( isset( $item['category'] ) ? $item['category'] : 'unknown' ),
                        'status' => $rule ? ( ! empty( $rule['enabled'] ) ? 'configured' : 'disabled' ) : 'unknown',
                        'methods' => array(),
                    );
                }
                $found[ $id ]['methods'][] = $method;
            }
        }
        foreach ( $found as &$item ) { $item['methods'] = array_values( array_unique( $item['methods'] ) ); }
        unset( $item );
        return array_values( $found );
    }

    public static function summary( $report = null ) {
        $report = is_array( $report ) ? $report : DMEC_Scanner::report();
        $services = self::detected_services( $report );
        $cookies = DMEC_Declaration::inventory();
        $unknown = 0;
        foreach ( $cookies as $cookie ) { if ( 'unknown' === $cookie['category'] ) { ++$unknown; } }
        $disabled = array_values( array_filter( $services, static function ( $item ) { return 'configured' !== $item['status']; } ) );
        $browser_warnings = (array) $report['browser']['warnings'];
        $browser_pages = count( array_filter( (array) ( isset( $report['browser']['pages'] ) ? $report['browser']['pages'] : array() ), static function ( $page ) {
            return is_array( $page ) && isset( $page['status'] ) && 'Inspected' === $page['status'];
        } ) );
        $pages_failed = 0;
        foreach ( (array) $report['server']['pages'] as $page ) { if ( (string) $page['status'] !== '200' ) { ++$pages_failed; } }
        $last = isset( $report['server']['scanned_at'] ) ? $report['server']['scanned_at'] : null;
        $actions = array();
        if ( ! $last ) {
            $actions[] = array( 'type' => 'scan', 'title' => __( 'Run your first scan', 'demech-consent-cookie-scanner' ), 'description' => __( 'Check your public pages to see which cookies and services are present.', 'demech-consent-cookie-scanner' ), 'tab' => 'scanner' );
        }
        if ( $last && ! empty( $report['server']['browser_requested'] ) && 0 === $browser_pages ) {
            $actions[] = array( 'type' => 'browser-missing', 'title' => __( 'Browser check was not completed', 'demech-consent-cookie-scanner' ),
                'description' => __( 'The page scan finished, but no JavaScript-enabled browser pages were checked. Run the scan again to retry.', 'demech-consent-cookie-scanner' ), 'tab' => 'scanner' );
        }
        if ( $disabled ) {
            /* translators: %d: number of detected services needing protection. */
            $actions[] = array( 'type' => 'service', 'title' => sprintf( _n( '%d detected service needs protection', '%d detected services need protection', count( $disabled ), 'demech-consent-cookie-scanner' ), count( $disabled ) ), 'description' => __( 'These services were found, but their blocking rule is inactive or missing. Review before enabling.', 'demech-consent-cookie-scanner' ), 'tab' => 'scanner' );
        }
        if ( $browser_warnings ) {
            /* translators: %d: number of browser findings. */
            $actions[] = array( 'type' => 'browser', 'title' => sprintf( _n( '%d browser finding needs checking', '%d browser findings need checking', count( $browser_warnings ), 'demech-consent-cookie-scanner' ), count( $browser_warnings ) ), 'description' => __( 'Some optional services or cookies appeared during a browser check. Verify with a fresh, consent-free session.', 'demech-consent-cookie-scanner' ), 'tab' => 'scanner' );
        }
        if ( $unknown ) {
            /* translators: %d: number of detected cookies without a category. */
            $actions[] = array( 'type' => 'cookies', 'title' => sprintf( _n( '%d cookie needs a type', '%d cookies need a type', $unknown, 'demech-consent-cookie-scanner' ), $unknown ), 'description' => __( 'Choose a type for cookies we could not identify confidently.', 'demech-consent-cookie-scanner' ), 'tab' => 'declaration' );
        }
        if ( $pages_failed ) {
            /* translators: %d: number of public pages the scanner could not check. */
            $actions[] = array( 'type' => 'pages', 'title' => sprintf( _n( '%d page could not be scanned', '%d pages could not be scanned', $pages_failed, 'demech-consent-cookie-scanner' ), $pages_failed ), 'description' => __( 'Review scan details for inaccessible pages.', 'demech-consent-cookie-scanner' ), 'tab' => 'scanner' );
        }
        return array(
            'services' => $services, 'cookies' => count( $cookies ), 'unknown' => $unknown,
            'attention' => $actions, 'last_scan' => $last, 'page_count' => count( (array) $report['server']['pages'] ),
            'browser_checked' => $browser_pages > 0, 'browser_pages' => $browser_pages,
        );
    }
}
