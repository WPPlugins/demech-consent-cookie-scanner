<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Site-wide setup state. Never reset an established site merely because the plugin was updated. */
final class DMEC_Onboarding {
    const OPTION = 'dmec_onboarding_status';

    public static function initialize_on_activation() {
        if ( false !== get_option( self::OPTION, false ) ) { return; }
        // A fresh installation needs setup. An upgrade/re-activation with existing
        // settings must not unexpectedly interrupt administrators with a wizard.
        $status = false === get_option( DMEC_Settings::OPTION, false ) || get_option( 'dmec_last_reset_time', false ) ? 'pending' : 'completed';
        update_option( self::OPTION, $status, false );
    }

    public static function migrate_existing_installation() {
        if ( false !== get_option( self::OPTION, false ) ) { return; }
        // v1.4.1 recorded resets but had no setup UI. Respect those already
        // requested resets after upgrading, without interrupting other sites.
        $status = get_option( 'dmec_last_reset_time', false ) ? 'pending' : 'completed';
        update_option( self::OPTION, $status, false );
    }

    public static function reset() {
        update_option( self::OPTION, 'pending', false );
    }

    public static function set_status( $status ) {
        if ( in_array( $status, array( 'completed', 'dismissed' ), true ) ) {
            update_option( self::OPTION, $status, false );
        }
    }

    public static function should_show( $tab ) {
        if ( 'overview' !== $tab ) { return false; }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page navigation/display only; no state mutation, and protected actions have separate nonce checks.
        $requested = isset( $_GET['dmec_setup'] ) && is_scalar( $_GET['dmec_setup'] ) && '1' === sanitize_key( wp_unslash( $_GET['dmec_setup'] ) );
        return $requested || 'pending' === get_option( self::OPTION, 'completed' );
    }
}
