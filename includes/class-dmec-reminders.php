<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Simple non-email admin reminder for periodic, administrator-initiated scans. */
final class DMEC_Reminders {
    public static function interval() {
        $days = isset( DMEC_Settings::get()['scan_reminder_days'] ) ? (int) DMEC_Settings::get()['scan_reminder_days'] : 30;
        return in_array( $days, array( 0, 7, 14, 30, 60, 90 ), true ) ? $days : 30;
    }
    public static function due( $now = null ) {
        $days = self::interval();
        if ( 0 === $days ) { return false; }
        $last = (int) get_option( 'dmec_last_manual_scan', 0 );
        return ! $last || ( null === $now ? time() : (int) $now ) >= $last + $days * DAY_IN_SECONDS;
    }
    public static function notice() {
        if ( ! current_user_can( 'manage_options' ) || ! self::due() ) { return; }
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        $id = $screen ? (string) $screen->id : '';
        if ( 'dashboard' !== $id && 0 !== strpos( $id, 'toplevel_page_demech-consent-cookie-scanner' ) &&
             false === strpos( $id, 'demech-consent-cookie-scanner_page_demech-consent-cookie-scanner-' ) ) { return; }
        $url = admin_url( 'admin.php?page=demech-consent-cookie-scanner-scanner' );
        echo '<div class="notice notice-info"><p>' . esc_html__( 'Demech Consent: It is time to scan your website again.', 'demech-consent-cookie-scanner' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Scan website', 'demech-consent-cookie-scanner' ) . '</a></p></div>';
    }
}
