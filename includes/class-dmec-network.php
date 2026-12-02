<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Read-only, capability-checked WordPress multisite overview. Per-site settings remain separate. */
final class DMEC_Network {
    public static function init() {
        if ( is_multisite() ) { add_action( 'network_admin_menu', array( __CLASS__, 'menu' ) ); }
    }
    public static function menu() {
        add_submenu_page( 'settings.php', 'Demech Consent', 'Demech Consent', 'manage_network_options', 'demech-consent-cookie-scanner-network', array( __CLASS__, 'page' ) );
    }
    public static function page() {
        if ( ! is_multisite() || ! current_user_can( 'manage_network_options' ) ) { wp_die( esc_html__( 'Permission denied', 'demech-consent-cookie-scanner' ) ); }
        $number = 50;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page navigation/display only; no state mutation, and protected actions have separate nonce checks.
        $page = isset( $_GET['dmec_page'] ) && is_scalar( $_GET['dmec_page'] ) ? max( 1, absint( $_GET['dmec_page'] ) ) : 1;
        $sites = get_sites( array( 'number' => $number, 'offset' => ( $page - 1 ) * $number ) );
        echo '<div class="wrap"><h1>' . esc_html__( 'Demech Consent network overview', 'demech-consent-cookie-scanner' ) . '</h1>';
        echo '<p>' . esc_html__( 'Each site keeps its own consent decisions and cookie findings. This is a read-only network summary.', 'demech-consent-cookie-scanner' ) . '</p>';
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Site', 'demech-consent-cookie-scanner' ) . '</th><th>' . esc_html__( 'Plugin status', 'demech-consent-cookie-scanner' ) . '</th><th>' . esc_html__( 'Last page scan (UTC)', 'demech-consent-cookie-scanner' ) . '</th><th>' . esc_html__( 'Cookie names', 'demech-consent-cookie-scanner' ) . '</th></tr></thead><tbody>';
        foreach ( $sites as $site ) {
            switch_to_blog( $site->blog_id );
            $url = home_url( '/' );
            $slug = plugin_basename( DMEC_FILE );
            $network_active = array_key_exists( $slug, (array) get_site_option( 'active_sitewide_plugins', array() ) );
            $active = $network_active || in_array( $slug, (array) get_option( 'active_plugins', array() ), true );
            $report = get_option( DMEC_Scanner::OPTION, array() );
            $server = isset( $report['server'] ) && is_array( $report['server'] ) ? $report['server'] : array();
            $last = isset( $server['scanned_at'] ) ? $server['scanned_at'] : '';
            $count = isset( $server['cookies'] ) && is_array( $server['cookies'] ) ? count( $server['cookies'] ) : 0;
            $admin = admin_url( 'admin.php?page=demech-consent-cookie-scanner&tab=scanner' );
            restore_current_blog();
            echo '<tr><td><a href="' . esc_url( $admin ) . '">' . esc_html( $url ) . '</a></td><td>' . esc_html( $active ? __( 'Active', 'demech-consent-cookie-scanner' ) : __( 'Inactive', 'demech-consent-cookie-scanner' ) ) . '</td><td>' . esc_html( $last ?: '—' ) . '</td><td>' . esc_html( $count ) . '</td></tr>';
        }
        echo '</tbody></table>';
        if ( count( $sites ) === $number ) {
            echo '<p><a class="button" href="' . esc_url( add_query_arg( array( 'page' => 'demech-consent-cookie-scanner-network', 'dmec_page' => $page + 1 ), network_admin_url( 'settings.php' ) ) ) . '">' . esc_html__( 'Next sites', 'demech-consent-cookie-scanner' ) . '</a></p>';
        }
        echo '</div>';
    }
}
