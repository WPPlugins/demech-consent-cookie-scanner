<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Regional disclosure copy only; unknown regions always receive the strict opt-in experience. */
final class DMEC_Region {
    public static function profile() {
        // Integrators must explicitly validate a signal from their trusted edge provider.
        // Never trust arbitrary user-supplied geo headers or IP geolocation guesses here.
        $country = strtoupper( (string) apply_filters( 'dmec_trusted_country_code', '' ) );
        if ( ! preg_match( '/^[A-Z]{2}$/', $country ) ) { return 'unknown'; }
        $strict = array( 'AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU','IE','IT','LV','LT','LU','MT','NL','PL','PT','RO','SK','SI','ES','SE','IS','LI','NO','GB','CH' );
        return in_array( $country, $strict, true ) ? 'eu' : 'other';
    }
}
