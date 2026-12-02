<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class DMEC_Catalog {
    public static function services() {
        return array(
            array( 'id' => 'google-analytics', 'name' => 'Google Analytics', 'category' => 'analytics', 'patterns' => array( 'google-analytics.com', 'analytics.google.com/g/collect', 'googletagmanager.com/gtag/js' ), 'handles' => array( 'google-analytics', 'ga-google-analytics', 'woocommerce-google-analytics', 'google-analytics-for-woocommerce', 'gtag-js' ), 'cookies' => array( '_ga', '_gid', '_gat', '_ga_' ), 'enabled' => true ),
            array( 'id' => 'google-tag-manager', 'name' => 'Google Tag Manager', 'category' => 'marketing', 'patterns' => array( 'googletagmanager.com/gtm.js', 'googletagmanager.com/ns.html' ), 'handles' => array(), 'cookies' => array( '_gcl_', '_dc_gtm_' ), 'enabled' => true ),
            array( 'id' => 'google-ads', 'name' => 'Google Ads', 'category' => 'marketing', 'patterns' => array( 'googleadservices.com', 'doubleclick.net', 'googlesyndication.com', 'googleads.g.doubleclick.net' ), 'handles' => array(), 'cookies' => array( '_gcl_au', 'IDE', 'test_cookie' ), 'enabled' => true ),
            array( 'id' => 'meta-pixel', 'name' => 'Meta Pixel', 'category' => 'marketing', 'patterns' => array( 'connect.facebook.net/en_US/fbevents.js', 'facebook.com/tr', 'connect.facebook.net/signals' ), 'handles' => array( 'facebook-pixel', 'facebook-for-woocommerce' ), 'cookies' => array( '_fbp', '_fbc', 'fr' ), 'enabled' => true ),
            array( 'id' => 'hotjar', 'name' => 'Hotjar', 'category' => 'analytics', 'patterns' => array( 'static.hotjar.com', 'script.hotjar.com', 'insights.hotjar.com' ), 'handles' => array(), 'cookies' => array( '_hj', 'hjSession' ), 'enabled' => true ),
            array( 'id' => 'microsoft-clarity', 'name' => 'Microsoft Clarity', 'category' => 'analytics', 'patterns' => array( 'clarity.ms/tag', 'clarity.ms/collect' ), 'handles' => array(), 'cookies' => array( '_clck', '_clsk', 'CLID' ), 'enabled' => true ),
            array( 'id' => 'youtube', 'name' => 'YouTube embeds', 'category' => 'marketing', 'patterns' => array( 'youtube.com/embed/', 'youtube-nocookie.com/embed/' ), 'handles' => array(), 'cookies' => array( 'YSC', 'VISITOR_INFO1_LIVE' ), 'enabled' => true ),
            array( 'id' => 'vimeo', 'name' => 'Vimeo embeds', 'category' => 'preferences', 'patterns' => array( 'player.vimeo.com/video/' ), 'handles' => array(), 'cookies' => array( 'vuid' ), 'enabled' => true ),
            array( 'id' => 'google-maps', 'name' => 'Google Maps embeds', 'category' => 'preferences', 'patterns' => array( 'google.com/maps/embed', 'maps.google.com/maps', 'maps.googleapis.com/maps/api/js' ), 'handles' => array(), 'cookies' => array( 'NID' ), 'enabled' => true ),
            array( 'id' => 'tiktok-pixel', 'name' => 'TikTok Pixel', 'category' => 'marketing', 'patterns' => array( 'analytics.tiktok.com/i18n/pixel', 'analytics.tiktok.com/api/v2/pixel' ), 'handles' => array(), 'cookies' => array( '_ttp', 'ttclid' ), 'enabled' => true ),
            array( 'id' => 'linkedin-insight', 'name' => 'LinkedIn Insight', 'category' => 'marketing', 'patterns' => array( 'snap.licdn.com/li.lms-analytics', 'px.ads.linkedin.com' ), 'handles' => array(), 'cookies' => array( 'li_fat_id', 'bcookie' ), 'enabled' => true ),
            array( 'id' => 'matomo', 'name' => 'Matomo Analytics', 'category' => 'analytics', 'patterns' => array( 'matomo.js', 'matomo.php', 'piwik.js', 'piwik.php' ), 'handles' => array( 'matomo-tracker' ), 'cookies' => array( '_pk_' ), 'enabled' => true ),
            array( 'id' => 'plausible', 'name' => 'Plausible Analytics', 'category' => 'analytics', 'patterns' => array( 'plausible.io/js/', 'plausible.io/api/event' ), 'handles' => array(), 'cookies' => array(), 'enabled' => true ),
            array( 'id' => 'umami', 'name' => 'Umami Analytics', 'category' => 'analytics', 'patterns' => array( 'cloud.umami.is/script.js', 'api-gateway.umami.dev/api/send' ), 'handles' => array(), 'cookies' => array(), 'enabled' => true ),
            array( 'id' => 'pinterest-tag', 'name' => 'Pinterest Tag', 'category' => 'marketing', 'patterns' => array( 's.pinimg.com/ct/core.js', 'ct.pinterest.com/v3' ), 'handles' => array(), 'cookies' => array( '_pin_unauth', '_pinterest_' ), 'enabled' => true ),
            array( 'id' => 'snapchat-pixel', 'name' => 'Snap Pixel', 'category' => 'marketing', 'patterns' => array( 'sc-static.net/scevent.min.js', 'tr.snapchat.com' ), 'handles' => array(), 'cookies' => array( '_scid', '_sctr' ), 'enabled' => true ),
            array( 'id' => 'x-pixel', 'name' => 'X / Twitter Pixel', 'category' => 'marketing', 'patterns' => array( 'static.ads-twitter.com/uwt.js', 'analytics.twitter.com/i/adsct' ), 'handles' => array(), 'cookies' => array( 'personalization_id', 'muc_ads' ), 'enabled' => true ),
        );
    }

    public static function find( $value, $type = 'url', $include_disabled = false ) {
        $needle = strtolower( (string) $value );
        if ( '' === $needle ) { return null; }
        $settings = DMEC_Settings::get();
        foreach ( $settings['services'] as $service ) {
            if ( ! $include_disabled && empty( $service['enabled'] ) ) { continue; }
            if ( 'id' === $type && $needle === strtolower( (string) $service['id'] ) ) { return $service; }
            $checks = 'handle' === $type ? (array) $service['handles'] : (array) $service['patterns'];
            foreach ( $checks as $pattern ) {
                $pattern = strtolower( trim( (string) $pattern ) );
                if ( '' !== $pattern && ( 'handle' === $type ? $needle === $pattern : false !== strpos( $needle, $pattern ) ) ) {
                    return $service;
                }
            }
        }
        return null;
    }

    /** Only our own browser cookie is hidden. Never hide an entire `dmec_` namespace. */
    public static function is_internal_cookie( $name ) {
        return is_string( $name ) && in_array( strtolower( trim( $name ) ), array( DMEC_Consent::COOKIE, DMEC_Consent::LEGACY_COOKIE ), true );
    }

    /**
     * Conservative, name-based identification for observed cookies. Each rule
     * describes a likely origin; it does not claim the named plugin is installed.
     * These are inventory hints, independent of executable script-blocking rules.
     *
     * Exact matches avoid incorrectly treating e.g. `frontend` as Meta's `fr`.
     */
    private static function known_cookie_rules() {
        return array(
            // Consent managers. Their cookies remember choices; they aren't ad trackers.
            array( 'prefix', 'cmplz_', 'complianz', 'Complianz', 'necessary', __( 'Remembers your cookie choices in Complianz.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', 'wp_consent_', 'wp-consent-api', 'WP Consent API', 'necessary', __( 'Shares saved consent choices with compatible WordPress plugins.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'cookieyes-consent', 'cookieyes', 'CookieYes', 'necessary', __( 'Remembers which cookies you allowed or rejected.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'viewed_cookie_policy', 'cookieyes-legacy', 'CookieYes / Cookie Law Info', 'necessary', __( 'Remembers that the cookie notice was acknowledged.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'cookielawinfo-checkbox-necessary', 'cookieyes-legacy', 'CookieYes / Cookie Law Info', 'necessary', __( 'Remembers consent for a cookie category.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', 'cookielawinfo-checkbox-', 'cookieyes-legacy', 'CookieYes / Cookie Law Info', 'necessary', __( 'Remembers consent for a cookie category.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'optanonconsent', 'onetrust', 'OneTrust', 'necessary', __( 'Remembers your consent preferences.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'optanonalertboxclosed', 'onetrust', 'OneTrust', 'necessary', __( 'Remembers that the privacy notice was dismissed.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'borlabs-cookie', 'borlabs', 'Borlabs Cookie', 'necessary', __( 'Remembers your cookie choices.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', 'real_cookie_banner', 'real-cookie-banner', 'Real Cookie Banner', 'necessary', __( 'Remembers your cookie choices.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'moove_gdpr_popup', 'gdpr-cookie-compliance', 'GDPR Cookie Compliance', 'necessary', __( 'Remembers your cookie choices.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', 'euconsent-v2', 'iab-tcf', 'IAB consent framework', 'necessary', __( 'Stores advertising consent preferences for compatible vendors.', 'demech-consent-cookie-scanner' ) ),
            // WordPress and common WordPress integrations.
            array( 'prefix', 'wordpress_logged_in_', 'wordpress', 'WordPress', 'necessary', __( 'Keeps you signed in to WordPress.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', 'wordpress_sec_', 'wordpress', 'WordPress', 'necessary', __( 'Secures your WordPress login session.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', 'wordpress_test_cookie', 'wordpress', 'WordPress', 'necessary', __( 'Checks whether your browser accepts cookies.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', 'wp-settings-time-', 'wordpress', 'WordPress', 'necessary', __( 'Remembers when your WordPress settings were saved.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', 'wp-settings-', 'wordpress', 'WordPress', 'preferences', __( 'Remembers your WordPress interface preferences.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', 'wp-postpass_', 'wordpress', 'WordPress', 'necessary', __( 'Remembers access to a password-protected WordPress post.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', 'comment_author_', 'wordpress', 'WordPress', 'preferences', __( 'Remembers the details you entered when commenting.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'wp_lang', 'wordpress', 'WordPress', 'preferences', __( 'Remembers your selected WordPress language.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'woocommerce_cart_hash', 'woocommerce', 'WooCommerce', 'necessary', __( 'Detects changes to your shopping cart.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'woocommerce_items_in_cart', 'woocommerce', 'WooCommerce', 'necessary', __( 'Remembers whether you have products in the cart.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', 'wp_woocommerce_session_', 'woocommerce', 'WooCommerce', 'necessary', __( 'Links your shopping cart to this browser session.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'wc_cart_created', 'woocommerce', 'WooCommerce', 'necessary', __( 'Keeps track of a WooCommerce cart session.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'woocommerce_recently_viewed', 'woocommerce', 'WooCommerce', 'preferences', __( 'Remembers products recently viewed.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'store_notice', 'woocommerce', 'WooCommerce', 'preferences', __( 'Remembers a dismissed store notice.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'pll_language', 'polylang', 'Polylang', 'preferences', __( 'Remembers the language used to display the website.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'wp-wpml_current_language', 'wpml', 'WPML', 'preferences', __( 'Remembers the language used to display the website.', 'demech-consent-cookie-scanner' ) ),
            // Automattic tracks are also used by WooCommerce without Jetpack installed.
            array( 'exact', 'tk_ai', 'automattic-tracks', 'Jetpack / WooCommerce (Automattic)', 'analytics', __( 'Stores a browser identifier used for Automattic product and usage analytics.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'tk_qs', 'automattic-tracks', 'Jetpack / WooCommerce (Automattic)', 'analytics', __( 'Helps Automattic measure product and usage events.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'tk_ni', 'automattic-tracks', 'Jetpack / WooCommerce (Automattic)', 'analytics', __( 'Helps Automattic measure product and usage events.', 'demech-consent-cookie-scanner' ) ),
            // Security and payment functionality, not automatically optional analytics.
            array( 'exact', '__cf_bm', 'cloudflare', 'Cloudflare', 'necessary', __( 'Helps protect the website against automated traffic.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'cf_clearance', 'cloudflare', 'Cloudflare', 'necessary', __( 'Remembers a successful security challenge.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', '_cfuvid', 'cloudflare', 'Cloudflare', 'necessary', __( 'Supports Cloudflare security and traffic controls.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', 'wfwaf-authcookie-', 'wordfence', 'Wordfence', 'necessary', __( 'Protects authenticated WordPress sessions.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', '__stripe_mid', 'stripe', 'Stripe', 'necessary', __( 'Helps Stripe detect payment fraud.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', '__stripe_sid', 'stripe', 'Stripe', 'necessary', __( 'Helps Stripe protect payment sessions from fraud.', 'demech-consent-cookie-scanner' ) ),
            // Analytics, advertising and third-party content.
            array( 'prefix', '_gcl_', 'google-ads', 'Google Ads', 'marketing', __( 'Helps attribute visits or conversions to Google ads.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', '_gac_', 'google-ads', 'Google Ads', 'marketing', __( 'Helps attribute visits or conversions to Google ads.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', '_ga_', 'google-analytics', 'Google Analytics', 'analytics', __( 'Helps Google Analytics maintain measurement state.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', '_ga', 'google-analytics', 'Google Analytics', 'analytics', __( 'Helps Google Analytics distinguish browsers.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', '_gid', 'google-analytics', 'Google Analytics', 'analytics', __( 'Helps Google Analytics distinguish visitors for a short period.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', '_gat', 'google-analytics', 'Google Analytics', 'analytics', __( 'Helps limit Google Analytics request frequency.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', '_fbp', 'meta-pixel', 'Meta Pixel', 'marketing', __( 'Helps measure advertising results on Meta platforms.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', '_fbc', 'meta-pixel', 'Meta Pixel', 'marketing', __( 'May remember a Facebook ad click for attribution.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'fr', 'meta-pixel', 'Meta', 'marketing', __( 'Supports advertising delivery and measurement on Meta platforms.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', '_hj', 'hotjar', 'Hotjar', 'analytics', __( 'Supports website behavior analytics.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', '_clck', 'microsoft-clarity', 'Microsoft Clarity', 'analytics', __( 'Recognizes a returning browser for analytics.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', '_clsk', 'microsoft-clarity', 'Microsoft Clarity', 'analytics', __( 'Groups page views into a session for analytics.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', '_pk_', 'matomo', 'Matomo', 'analytics', __( 'Measures how visitors use the website.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', '_ttp', 'tiktok-pixel', 'TikTok Pixel', 'marketing', __( 'Supports TikTok advertising attribution.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', 'li_fat_id', 'linkedin-insight', 'LinkedIn Insight Tag', 'marketing', __( 'Supports LinkedIn advertising conversion measurement.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'bcookie', 'linkedin-insight', 'LinkedIn', 'marketing', __( 'Supports LinkedIn advertising and platform services.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'ysc', 'youtube', 'YouTube', 'marketing', __( 'Supports embedded video playback and measurement.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'visitor_info1_live', 'youtube', 'YouTube', 'marketing', __( 'Supports video playback and service delivery.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'vuid', 'vimeo', 'Vimeo', 'preferences', __( 'Supports embedded Vimeo video playback and viewing information.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', '_pin_unauth', 'pinterest-tag', 'Pinterest', 'marketing', __( 'Supports Pinterest advertising conversion measurement.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', '_scid', 'snapchat-pixel', 'Snapchat Pixel', 'marketing', __( 'Supports Snapchat advertising measurement.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', '_sctr', 'snapchat-pixel', 'Snapchat Pixel', 'marketing', __( 'Supports Snapchat advertising measurement.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'personalization_id', 'x-pixel', 'X / Twitter', 'marketing', __( 'Supports advertising personalization.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', 'hubspotutk', 'hubspot', 'HubSpot', 'analytics', __( 'Identifies a browser for HubSpot analytics.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', '__hstc', 'hubspot', 'HubSpot', 'analytics', __( 'Helps track website visits in HubSpot.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', '__hssc', 'hubspot', 'HubSpot', 'analytics', __( 'Tracks sessions for HubSpot analytics.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', '__hssrc', 'hubspot', 'HubSpot', 'analytics', __( 'Checks session changes for HubSpot analytics.', 'demech-consent-cookie-scanner' ) ),
            array( 'exact', '__kla_id', 'klaviyo', 'Klaviyo', 'marketing', __( 'Supports Klaviyo marketing attribution and customer recognition.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', 'intercom-id-', 'intercom', 'Intercom', 'preferences', __( 'Recognizes a browser using Intercom support chat.', 'demech-consent-cookie-scanner' ) ),
            array( 'prefix', 'intercom-session-', 'intercom', 'Intercom', 'preferences', __( 'Remembers an Intercom support chat session.', 'demech-consent-cookie-scanner' ) ),
        );
    }

    public static function cookie_match( $name ) {
        if ( ! is_string( $name ) || '' === trim( $name ) || self::is_internal_cookie( $name ) ) { return null; }
        $lower = strtolower( $name );
        foreach ( self::known_cookie_rules() as $rule ) {
            list( $mode, $pattern, $id, $provider, $category, $purpose ) = $rule;
            $found = 'exact' === $mode ? $lower === $pattern : 0 === strpos( $lower, $pattern );
            if ( $found ) {
                return array( 'id' => $id, 'name' => $provider, 'category' => $category,
                    'cookie_purpose' => $purpose, 'inferred' => true );
            }
        }
        // Site-specific service rules may identify additional cookies. Short tokens
        // such as `fr`, `IDE` and `NID` must be exact to avoid accidental matches.
        foreach ( DMEC_Settings::get()['services'] as $service ) {
            foreach ( (array) $service['cookies'] as $pattern ) {
                $pattern = strtolower( trim( (string) $pattern ) );
                if ( '' === $pattern ) { continue; }
                if ( ( strlen( $pattern ) <= 3 && $lower === $pattern ) ||
                    ( strlen( $pattern ) > 3 && 0 === strpos( $lower, $pattern ) ) ) {
                    return $service;
                }
            }
        }
        return null;
    }

    /**
     * One-time upgrade: old `Needs review` selections were saved for all rows,
     * including cookies the old catalog did not know. Clear only those stale
     * unknown values when the new catalog can now suggest a category.
     * Explicit Necessary/Preferences/Analytics/Marketing selections are kept.
     */
    public static function migrate_unknown_classifications() {
        $settings = get_option( DMEC_Settings::OPTION, array() );
        if ( ! is_array( $settings ) || empty( $settings['cookie_categories'] ) || ! is_array( $settings['cookie_categories'] ) ) { return; }
        $report = get_option( DMEC_Scanner::OPTION, array() );
        if ( ! is_array( $report ) ) { return; }
        $changed = false;
        $methods = isset( $report['schema'] ) && 2 === (int) $report['schema'] ?
            array( 'server', 'browser' ) : array( 'legacy' );
        foreach ( $methods as $method ) {
            $cookies = 'legacy' === $method ? ( isset( $report['cookies'] ) ? $report['cookies'] : array() ) :
                ( isset( $report[ $method ]['cookies'] ) ? $report[ $method ]['cookies'] : array() );
            foreach ( (array) $cookies as $cookie ) {
                if ( ! is_array( $cookie ) || empty( $cookie['name'] ) || ! is_string( $cookie['name'] ) ||
                    self::is_internal_cookie( $cookie['name'] ) || ! self::cookie_match( $cookie['name'] ) ) { continue; }
                $key = hash( 'sha256', strtolower( $cookie['name'] ) );
                if ( isset( $settings['cookie_categories'][ $key ] ) && 'unknown' === $settings['cookie_categories'][ $key ] ) {
                    unset( $settings['cookie_categories'][ $key ] );
                    $changed = true;
                }
            }
        }
        if ( $changed ) { update_option( DMEC_Settings::OPTION, $settings, false ); }
    }

    public static function sanitize_service( $data ) {
        $category = isset( $data['category'] ) ? sanitize_key( $data['category'] ) : 'analytics';
        if ( 'necessary' === $category || ! DMEC_Settings::valid_category( $category ) ) { $category = 'analytics'; }
        $list = static function ( $value ) {
            $values = is_array( $value ) ? $value : preg_split( '/[\r\n,]+/', (string) $value );
            return array_values( array_unique( array_filter( array_map( static function ( $part ) {
                return substr( strtolower( trim( sanitize_text_field( wp_unslash( $part ) ) ) ), 0, 160 );
            }, $values ) ) ) );
        };
        return array(
            'id' => sanitize_key( isset( $data['id'] ) ? $data['id'] : '' ),
            'name' => substr( sanitize_text_field( wp_unslash( isset( $data['name'] ) ? $data['name'] : '' ) ), 0, 100 ),
            'category' => $category,
            'patterns' => $list( isset( $data['patterns'] ) ? $data['patterns'] : array() ),
            'handles' => $list( isset( $data['handles'] ) ? $data['handles'] : array() ),
            'cookies' => $list( isset( $data['cookies'] ) ? $data['cookies'] : array() ),
            'enabled' => ! empty( $data['enabled'] ),
            'purpose' => isset( $data['purpose'] ) ? substr( sanitize_textarea_field( wp_unslash( $data['purpose'] ) ), 0, 500 ) : '',
        );
    }
}
