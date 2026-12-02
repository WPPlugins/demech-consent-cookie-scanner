<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Human-readable, cautiously worded explanations. These are hints, not verified legal declarations. */
final class DMEC_Explain {
    public static function service_purpose( $service_id, $category = 'unknown' ) {
        foreach ( DMEC_Settings::get()['services'] as $service ) {
            if ( $service['id'] === $service_id && ! empty( $service['purpose'] ) ) { return $service['purpose']; }
        }
        $purposes = array(
            'google-analytics' => __( 'Helps measure visits, page views and how people use the site.', 'demech-consent-cookie-scanner' ),
            'google-tag-manager' => __( 'Loads and manages third-party tags. Its actual purpose depends on the tags configured inside the container.', 'demech-consent-cookie-scanner' ),
            'google-ads' => __( 'Measures advertising performance and may support ad personalization.', 'demech-consent-cookie-scanner' ),
            'meta-pixel' => __( 'Measures advertising results and helps build audiences on Meta platforms.', 'demech-consent-cookie-scanner' ),
            'hotjar' => __( 'Helps understand website usage through session and behavior analytics.', 'demech-consent-cookie-scanner' ),
            'microsoft-clarity' => __( 'Collects usage information to help improve website experience.', 'demech-consent-cookie-scanner' ),
            'youtube' => __( 'Plays embedded videos and may connect the browser to YouTube services.', 'demech-consent-cookie-scanner' ),
            'vimeo' => __( 'Plays embedded videos and may remember video player preferences.', 'demech-consent-cookie-scanner' ),
            'google-maps' => __( 'Displays interactive maps using Google services.', 'demech-consent-cookie-scanner' ),
            'tiktok-pixel' => __( 'Measures TikTok advertising interactions and conversions.', 'demech-consent-cookie-scanner' ),
            'linkedin-insight' => __( 'Measures LinkedIn advertising and website conversions.', 'demech-consent-cookie-scanner' ),
            'matomo' => __( 'Collects website usage statistics. Setup determines which cookies are used.', 'demech-consent-cookie-scanner' ),
            'plausible' => __( 'Collects website usage statistics; typical installations do not need cookies.', 'demech-consent-cookie-scanner' ),
            'umami' => __( 'Collects website usage statistics; configuration affects tracking behavior.', 'demech-consent-cookie-scanner' ),
            'pinterest-tag' => __( 'Measures Pinterest advertising performance and conversions.', 'demech-consent-cookie-scanner' ),
            'snapchat-pixel' => __( 'Measures Snapchat advertising performance and conversions.', 'demech-consent-cookie-scanner' ),
            'x-pixel' => __( 'Measures X advertising performance and conversions.', 'demech-consent-cookie-scanner' ),
            'necessary' => __( 'Required for the website to work or to remember privacy choices.', 'demech-consent-cookie-scanner' ),
        );
        if ( isset( $purposes[ $service_id ] ) ) { return $purposes[ $service_id ]; }
        if ( 'necessary' === $category ) { return $purposes['necessary']; }
        return __( 'The exact purpose is not yet verified. Ask the site owner to classify this item.', 'demech-consent-cookie-scanner' );
    }

    public static function cookie_purpose( $name, $service = null ) {
        if ( is_array( $service ) && ! empty( $service['cookie_purpose'] ) ) {
            return $service['cookie_purpose'];
        }
        $key = strtolower( (string) $name );
        // Keep the longest/more specific prefixes first.
        $prefixes = array(
            'dmec_consent' => __( 'Stores your consent choices so the banner remembers them.', 'demech-consent-cookie-scanner' ),
            'woocommerce_items_in_cart' => __( 'Keeps track of items in your shopping cart.', 'demech-consent-cookie-scanner' ),
            'woocommerce_cart_hash' => __( 'Detects changes to your shopping cart.', 'demech-consent-cookie-scanner' ),
            'wp_woocommerce_session_' => __( 'Links your shopping cart to your browser session.', 'demech-consent-cookie-scanner' ),
            'wordpress_logged_in_' => __( 'Keeps you signed in to WordPress.', 'demech-consent-cookie-scanner' ),
            'wordpress_sec_' => __( 'Protects your WordPress authentication session.', 'demech-consent-cookie-scanner' ),
            'wordpress_test_cookie' => __( 'Checks whether your browser accepts cookies.', 'demech-consent-cookie-scanner' ),
            'wp-settings-' => __( 'Remembers WordPress interface preferences.', 'demech-consent-cookie-scanner' ),
            '_ga_' => __( 'Helps Google Analytics keep a session state.', 'demech-consent-cookie-scanner' ),
            '_ga' => __( 'Helps Google Analytics distinguish visits and browsers.', 'demech-consent-cookie-scanner' ),
            '_gid' => __( 'Helps Google Analytics distinguish visitors over a short period.', 'demech-consent-cookie-scanner' ),
            '_gat' => __( 'Helps limit the rate of Google Analytics requests.', 'demech-consent-cookie-scanner' ),
            '_gcl_' => __( 'Helps attribute visits or conversions to Google ads.', 'demech-consent-cookie-scanner' ),
            '_fbp' => __( 'Helps Meta identify browser activity for ad measurement.', 'demech-consent-cookie-scanner' ),
            '_fbc' => __( 'May store a Facebook ad click identifier for attribution.', 'demech-consent-cookie-scanner' ),
            '_hj' => __( 'Supports Hotjar usage analytics and session identification.', 'demech-consent-cookie-scanner' ),
            '_clck' => __( 'Helps Microsoft Clarity recognize a returning browser.', 'demech-consent-cookie-scanner' ),
            '_clsk' => __( 'Helps group Microsoft Clarity page views into a session.', 'demech-consent-cookie-scanner' ),
            '_pk_' => __( 'Supports Matomo analytics depending on its configuration.', 'demech-consent-cookie-scanner' ),
            'ySC' => __( 'Supports playback and viewing measurement in embedded YouTube videos.', 'demech-consent-cookie-scanner' ),
            'visitor_info1_live' => __( 'Supports YouTube video delivery and playback behavior.', 'demech-consent-cookie-scanner' ),
            '_ttp' => __( 'Supports TikTok ad measurement and attribution.', 'demech-consent-cookie-scanner' ),
        );
        // Lowercase keys without relying on PHP's case-sensitive array lookups.
        foreach ( $prefixes as $prefix => $purpose ) {
            if ( 0 === strpos( $key, strtolower( $prefix ) ) ) { return $purpose; }
        }
        if ( $service && isset( $service['id'] ) ) {
            return self::service_purpose( $service['id'], isset( $service['category'] ) ? $service['category'] : 'unknown' );
        }
        return __( 'Unknown cookie: purpose and owner need manual verification.', 'demech-consent-cookie-scanner' );
    }

    public static function source_label( $source ) {
        switch ( $source ) {
            case 'HTTP Set-Cookie': return __( 'Confirmed in an HTTP response header', 'demech-consent-cookie-scanner' );
            case 'Browser cookie': return __( 'Visible in this browser during the check', 'demech-consent-cookie-scanner' );
            case 'Possible JS assignment': return __( 'Possible cookie assignment in page source (not confirmed)', 'demech-consent-cookie-scanner' );
            case 'HTML signature': return __( 'Service signature in public HTML (not proof of cookie use)', 'demech-consent-cookie-scanner' );
            case 'Browser resource': return __( 'Network resource loaded during the browser check', 'demech-consent-cookie-scanner' );
            default: return (string) $source;
        }
    }
}
