<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class DMEC_Consent {
    const COOKIE = 'dmec_consent';
    const LEGACY_COOKIE = 'pg_consent';

    public static function init() {
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), -100 );
        add_action( 'wp', array( __CLASS__, 'google_defaults' ), -9000 );
        add_action( 'wp_footer', array( __CLASS__, 'render_banner' ), 100 );
        add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
        add_action( 'admin_init', array( __CLASS__, 'privacy_content' ) );
        add_action( 'dmec_purge_logs', array( __CLASS__, 'purge_logs' ) );
        add_filter( 'wp_get_consent_type', static function () { return 'optin'; }, 10 );
        add_shortcode( 'privacy_gate_settings', array( __CLASS__, 'shortcode' ) ); // Legacy shortcode; keep existing posts working.
        add_shortcode( 'demech_consent_settings', array( __CLASS__, 'shortcode' ) );
    }

    public static function install() {
        global $wpdb;
        $table = DMEC_Migration::consent_table();
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            visitor_id varchar(36) NOT NULL,
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            receipt_hash varchar(64) NOT NULL DEFAULT '',
            event_mac varchar(64) NOT NULL DEFAULT '',
            decision varchar(12) NOT NULL,
            categories longtext NOT NULL,
            policy_version varchar(40) NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY visitor_id (visitor_id),
            KEY user_id (user_id),
            KEY created_at (created_at)
        ) {$charset};" );
    }

    public static function assets() {
        if ( is_admin() ) { return; }
        $settings = DMEC_Settings::get();
        wp_enqueue_style( 'dmec-consent', DMEC_URL . 'assets/css/consent.css', array(), DMEC_VERSION );
        wp_enqueue_style( 'dmec-embeds', DMEC_URL . 'assets/css/embeds.css', array(), DMEC_VERSION );
        wp_enqueue_script( 'dmec-consent', DMEC_URL . 'assets/js/consent.js', array(), DMEC_VERSION, false );
        $config = array(
            'policyVersion' => (string) $settings['policy_version'],
            'consentEndpoint' => rest_url( 'demech-consent-cookie-scanner/v1/consent' ),
            'cookieName' => self::COOKIE,
            'legacyCookieName' => self::LEGACY_COOKIE,
            'shadowStyleUrl' => add_query_arg( 'ver', DMEC_VERSION, DMEC_URL . 'assets/css/consent.css' ),
            'embedStyleUrl' => add_query_arg( 'ver', DMEC_VERSION, DMEC_URL . 'assets/css/embeds.css' ),
            'receiptEnabled' => ! empty( $settings['consent_receipts'] ),
            'receiptExportEndpoint' => rest_url( 'demech-consent-cookie-scanner/v1/receipt/export' ),
            'receiptEraseEndpoint' => rest_url( 'demech-consent-cookie-scanner/v1/receipt/erase' ),
            'authNonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : null,
            'receiptMessages' => array(
                'exported' => DMEC_Language::text( 'Your consent history has been downloaded.' ),
                'erased' => DMEC_Language::text( 'Your consent history has been erased.' ),
                'error' => DMEC_Language::text( 'We could not complete that action. Please contact the site owner.' ),
                'confirm' => DMEC_Language::text( 'Erase the consent history saved by this browser? This cannot be undone.' ),
                'unavailable' => DMEC_Language::text( 'No consent history receipt is available in this browser.' ),
                'notFound' => DMEC_Language::text( 'No recorded history was found for this browser. Earlier decisions cannot be recovered if they were never saved.' ),
                'reset' => DMEC_Language::text( 'Your cookie choice has been reset. Please choose again.' ),
                'resetNoRecords' => DMEC_Language::text( 'No matching saved history was found. Your cookie choice has been reset; older records without a receipt cannot be erased here.' ),
                'saveFailed' => DMEC_Language::text( 'Your choice was saved in this browser, but the consent history could not be saved on the server.' ),
                'viewed' => DMEC_Language::text( 'Your recorded consent decisions are shown below.' ),
                'empty' => DMEC_Language::text( 'No consent decisions have been recorded.' ),
                'tooMany' => DMEC_Language::text( 'Too many requests. Please try again later.' ),
                'decisions' => array(
                    'accept' => DMEC_Language::text( 'Accepted all' ),
                    'reject' => DMEC_Language::text( 'Rejected optional cookies' ),
                    'custom' => DMEC_Language::text( 'Saved custom preferences' ),
                    'withdraw' => DMEC_Language::text( 'Withdrew consent' ),
                ),
                'categoryLabels' => array(
                    'necessary' => DMEC_Language::text( 'Necessary' ),
                    'preferences' => DMEC_Language::text( 'Preferences' ),
                    'analytics' => DMEC_Language::text( 'Analytics' ),
                    'marketing' => DMEC_Language::text( 'Marketing' ),
                ),
                'necessaryOnly' => DMEC_Language::text( 'Necessary only' ),
            ),
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page navigation/display only; no state mutation, and protected actions have separate nonce checks.
            'probeEndpoint' => current_user_can( 'manage_options' ) && isset( $_GET['dmec_probe'] ) ? rest_url( 'demech-consent-cookie-scanner/v1/browser-scan' ) : null,
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page navigation/display only; no state mutation, and protected actions have separate nonce checks.
            'probeNonce' => current_user_can( 'manage_options' ) && isset( $_GET['dmec_probe'] ) ? wp_create_nonce( 'wp_rest' ) : null,
            'categories' => DMEC_Settings::categories(),
            'scannerMessages' => array(
                'success' => __( 'Browser check saved.', 'demech-consent-cookie-scanner' ),
                'error' => __( 'Browser check could not be saved.', 'demech-consent-cookie-scanner' ),
                'review' => __( 'Review results in Demech Consent → Cookie scanner.', 'demech-consent-cookie-scanner' ),
            ),
            'services' => array_map( static function ( $service ) {
                return array( 'id' => $service['id'], 'category' => $service['category'], 'enabled' => $service['enabled'] );
            }, $settings['services'] ),
        );
        wp_add_inline_script( 'dmec-consent', 'window.DemechConsentConfig = window.PrivacyGateConfig = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
    }

    /** WordPress prints this inline code on the early, enqueued consent handle. */
    public static function google_defaults() {
        if ( is_admin() || ! wp_script_is( 'dmec-early-consent', 'registered' ) ) { return; }
        // Google Consent Mode BASIC defaults must run before optional tracking tags.
        wp_add_inline_script( 'dmec-early-consent',
            "window.dataLayer=window.dataLayer||[];window.gtag=window.gtag||function(){window.dataLayer.push(arguments);};" .
            "window.gtag('consent','default',{analytics_storage:'denied',ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',functionality_storage:'granted',security_storage:'granted',personalization_storage:'denied',wait_for_update:500});",
            'before'
        );
    }

    public static function render_banner() {
        $s = DMEC_Settings::get();
        // JS mounts the WordPress-enqueued consent stylesheet inside the ShadowRoot.
        // The isolated preview uses the same registered external stylesheet.
        ?>
        <div id="pg-interface-host" data-pg-ui-host data-pg-floating-position="<?php echo esc_attr( $s['theme_floating'] ); ?>" style="<?php echo esc_attr( DMEC_Theme::style( $s ) ); ?>" hidden>
        <div id="pg-root" class="pg-root" data-pg-root data-pg-theme-position="<?php echo esc_attr( $s['theme_position'] ); ?>" data-pg-floating-position="<?php echo esc_attr( $s['theme_floating'] ); ?>" style="<?php echo esc_attr( DMEC_Theme::style( $s ) ); ?>" hidden>
          <section class="pg-banner" data-pg-banner role="dialog" aria-modal="false" aria-labelledby="pg-title" aria-describedby="pg-description" hidden>
            <div class="pg-banner-brand" aria-hidden="true"><img src="<?php echo esc_url( DMEC_URL . 'assets/img/cookie-icon.svg' ); ?>" width="48" height="48" alt="" decoding="async"></div>
            <div class="pg-banner-copy"><h2 id="pg-title"><?php echo esc_html( DMEC_Settings::text( 'banner_title' ) ); ?></h2><p id="pg-description"><?php echo esc_html( DMEC_Settings::text( 'banner_description' ) ); ?></p>
            <?php if ( $s['privacy_link'] ) : ?><a href="<?php echo esc_url( $s['privacy_link'] ); ?>"><?php echo esc_html( DMEC_Language::text( 'Privacy policy' ) ); ?></a><?php endif; ?></div>
            <div class="pg-banner-actions">
              <button type="button" data-pg-reject class="pg-btn pg-btn-reject"><?php echo esc_html( DMEC_Settings::text( 'reject_label' ) ); ?></button>
              <button type="button" data-pg-accept class="pg-btn pg-btn-primary"><?php echo esc_html( DMEC_Settings::text( 'accept_label' ) ); ?></button>
              <button type="button" data-pg-customize class="pg-btn pg-btn-text"><?php echo esc_html( DMEC_Settings::text( 'customize_label' ) ); ?></button>
            </div>
          </section>
          <div class="pg-backdrop" data-pg-backdrop hidden></div>
          <section class="pg-panel" data-pg-panel role="dialog" aria-modal="true" aria-labelledby="pg-panel-title" hidden>
            <div class="pg-panel-head"><div><span class="pg-eyebrow"><?php echo esc_html( DMEC_Language::text( 'Cookie settings' ) ); ?></span><h2 id="pg-panel-title"><?php echo esc_html( DMEC_Language::text( 'Choose which cookies to allow' ) ); ?></h2></div><button type="button" class="pg-icon-button" data-pg-close aria-label="<?php echo esc_attr( DMEC_Language::text( 'Close preferences' ) ); ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M18 6 6 18M6 6l12 12"/></svg></button></div>
            <p class="pg-panel-intro"><?php echo esc_html( DMEC_Language::text( 'Only essential cookies are always on. Choose which other cookies you want to allow.' ) ); ?></p>
            <div class="pg-choice"><div><strong><?php echo esc_html( DMEC_Language::text( 'Necessary' ) ); ?></strong><small><?php echo esc_html( DMEC_Language::text( 'Required to keep the website working.' ) ); ?></small></div><span class="pg-required"><?php echo esc_html( DMEC_Language::text( 'Always active' ) ); ?></span></div>
            <?php
            $categories = array(
                'preferences' => array( DMEC_Language::text( 'Preferences' ), DMEC_Language::text( 'Remember your optional site settings.' ) ),
                'analytics' => array( DMEC_Language::text( 'Analytics' ), DMEC_Language::text( 'See how visitors use our website so we can improve it.' ) ),
                'marketing' => array( DMEC_Language::text( 'Marketing' ), DMEC_Language::text( 'Show relevant ads and measure ad results.' ) ),
            );
            foreach ( $categories as $key => $content ) : ?>
                <label class="pg-choice"><span><strong><?php echo esc_html( $content[0] ); ?></strong><small><?php echo esc_html( $content[1] ); ?></small></span><input type="checkbox" data-pg-category="<?php echo esc_attr( $key ); ?>" class="pg-toggle"><span class="pg-slider" aria-hidden="true"></span></label>
            <?php endforeach; ?>
            <?php if ( ! empty( $s['consent_receipts'] ) ) : ?>
            <details class="pg-receipt-tools" data-pg-receipt-tools hidden>
              <summary><?php echo esc_html( DMEC_Language::text( 'Your consent history' ) ); ?></summary>
              <p><?php echo esc_html( DMEC_Language::text( 'You can download or erase decisions saved by this browser. This does not affect records held by other providers.' ) ); ?></p>
              <div class="pg-receipt-actions">
                <button type="button" class="pg-btn pg-btn-text" data-pg-receipt-view><?php echo esc_html( DMEC_Language::text( 'View my history' ) ); ?></button>
                <button type="button" class="pg-btn pg-btn-text" data-pg-receipt-export><?php echo esc_html( DMEC_Language::text( 'Download my history' ) ); ?></button>
                <button type="button" class="pg-btn pg-btn-text pg-destructive" data-pg-receipt-erase><?php echo esc_html( DMEC_Language::text( 'Erase my history' ) ); ?></button>
              </div>
              <p class="pg-receipt-status" data-pg-receipt-status role="status" aria-live="polite"></p>
              <div class="pg-receipt-events" data-pg-receipt-events hidden></div>
            </details>
            <?php endif; ?>
            <div class="pg-panel-footer"><button type="button" class="pg-btn pg-btn-reject" data-pg-reject><?php echo esc_html( DMEC_Settings::text( 'reject_label' ) ); ?></button><button type="button" class="pg-btn pg-btn-primary" data-pg-save><?php echo esc_html( DMEC_Settings::text( 'save_label' ) ); ?></button></div>
          </section>
        </div>
        <?php if ( $s['show_floating_button'] ) : ?>
          <button type="button" class="pg-reopen" data-pg-open aria-label="<?php echo esc_attr( DMEC_Language::text( 'Open privacy settings' ) ); ?>" title="<?php echo esc_attr( DMEC_Language::text( 'Privacy settings' ) ); ?>"><img src="<?php echo esc_url( DMEC_URL . 'assets/img/cookie-icon.svg' ); ?>" width="28" height="28" alt="" aria-hidden="true"><span><?php echo esc_html( DMEC_Language::text( 'Privacy' ) ); ?></span></button>
        <?php endif; ?>
        </div>
        <?php
    }

    public static function shortcode() {
        return '<button class="pg-settings-link" type="button" data-pg-open>' . esc_html( DMEC_Language::text( 'Cookie settings' ) ) . '</button>';
    }

    public static function register_routes() {
        foreach ( array( 'demech-consent-cookie-scanner/v1', 'privacy-gate/v1' ) as $namespace ) {
            register_rest_route( $namespace, '/consent', array(
                'methods' => 'POST',
                'callback' => array( __CLASS__, 'record_consent' ),
                'permission_callback' => '__return_true',
            ) );
        }
    }

    public static function record_consent( WP_REST_Request $request ) {
        $origin = $request->get_header( 'origin' );
        if ( $origin && ! self::same_origin( $origin ) ) {
            return new WP_Error( 'dmec_bad_origin', 'Invalid origin', array( 'status' => 403 ) );
        }
        $data = $request->get_json_params();
        if ( ! is_array( $data ) ) { return new WP_Error( 'dmec_bad_payload', 'Expected JSON', array( 'status' => 400 ) ); }
        $id = isset( $data['visitorId'] ) ? sanitize_text_field( $data['visitorId'] ) : '';
        $decision = isset( $data['decision'] ) ? sanitize_key( $data['decision'] ) : '';
        $version = isset( $data['policyVersion'] ) ? sanitize_text_field( $data['policyVersion'] ) : '';
        $categories = isset( $data['categories'] ) && is_array( $data['categories'] ) ? $data['categories'] : array();
        if ( ! DMEC_Privacy::valid_id( $id ) || ! in_array( $decision, array( 'accept', 'reject', 'custom', 'withdraw' ), true ) || $version !== DMEC_Settings::get()['policy_version'] ) {
            return new WP_Error( 'dmec_invalid_decision', 'Invalid consent decision', array( 'status' => 400 ) );
        }
        foreach ( DMEC_Settings::categories() as $category ) {
            if ( ! array_key_exists( $category, $categories ) || ! is_bool( $categories[ $category ] ) || ( 'necessary' === $category && true !== $categories[ $category ] ) ) {
                return new WP_Error( 'dmec_invalid_categories', 'Invalid consent categories', array( 'status' => 400 ) );
            }
        }
        $receipt = isset( $data['receipt'] ) ? $data['receipt'] : '';
        $receipt_hash = '';
        if ( DMEC_Settings::get()['consent_receipts'] ) {
            if ( ! DMEC_Privacy::valid_token( $receipt ) ) { return new WP_Error( 'dmec_missing_receipt', 'Missing receipt proof.', array( 'status' => 400 ) ); }
            $receipt_hash = DMEC_Privacy::token_hash( $receipt );
            if ( get_transient( DMEC_Privacy::erasure_key( $id, $receipt_hash ) ) ) {
                return new WP_Error( 'dmec_receipt_erased', 'This history receipt was erased. Please make a new choice.', array( 'status' => 409 ) );
            }
            global $wpdb;
            $table = DMEC_Migration::consent_table();
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin operates on its own private, time-sensitive consent-history table; these reads/writes should not be cached.
            $prior = $wpdb->get_var( $wpdb->prepare( "SELECT receipt_hash FROM %i WHERE visitor_id = %s AND receipt_hash <> '' ORDER BY id DESC LIMIT 1", $table, $id ) );
            if ( $prior && ! hash_equals( $prior, $receipt_hash ) ) {
                return new WP_Error( 'dmec_receipt_mismatch', 'Receipt does not match this visitor.', array( 'status' => 403 ) );
            }
        }
        // No visitor IP or cookie contents are persisted. Hashed network key is retained temporarily only for abuse limits.
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
        $rate_key = 'dmec_limit_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 30 );
        $count = (int) get_transient( $rate_key );
        $visitor_key = 'dmec_vlimit_' . substr( hash_hmac( 'sha256', $id, wp_salt( 'auth' ) ), 0, 30 );
        $visitor_count = (int) get_transient( $visitor_key );
        if ( $count >= 1000 || $visitor_count >= 20 ) { return new WP_Error( 'dmec_rate_limited', 'Too many requests', array( 'status' => 429 ) ); }
        set_transient( $rate_key, $count + 1, HOUR_IN_SECONDS );
        set_transient( $visitor_key, $visitor_count + 1, HOUR_IN_SECONDS );

        global $wpdb;
        $created_at = current_time( 'mysql', true );
        $category_json = wp_json_encode( array_intersect_key( $categories, array_flip( DMEC_Settings::categories() ) ) );
        $event_mac = self::event_mac( $id, $decision, $category_json, $version, $created_at );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- This plugin operates on its own private, time-sensitive consent-history table; these reads/writes should not be cached.
        $ok = $wpdb->insert( DMEC_Migration::consent_table(), array(
            'user_id' => get_current_user_id(),
            'receipt_hash' => $receipt_hash,
            'event_mac' => $event_mac,
            'visitor_id' => $id,
            'decision' => $decision,
            'categories' => $category_json,
            'policy_version' => $version,
            'created_at' => $created_at,
        ), array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ) );
        if ( false === $ok ) { return new WP_Error( 'dmec_log_failed', 'Could not save consent event', array( 'status' => 500 ) ); }
        return rest_ensure_response( array( 'saved' => true ) );
    }

    public static function same_origin( $origin ) {
        $source = wp_parse_url( $origin );
        $site = wp_parse_url( home_url( '/' ) );
        if ( ! is_array( $source ) || ! is_array( $site ) ) { return false; }
        foreach ( array( 'scheme', 'host' ) as $part ) {
            if ( ! isset( $source[ $part ], $site[ $part ] ) || strtolower( $source[ $part ] ) !== strtolower( $site[ $part ] ) ) { return false; }
        }
        return (int) ( isset( $source['port'] ) ? $source['port'] : ( 'https' === $source['scheme'] ? 443 : 80 ) ) === (int) ( isset( $site['port'] ) ? $site['port'] : ( 'https' === $site['scheme'] ? 443 : 80 ) );
    }

    public static function event_mac( $visitor, $decision, $categories, $version, $created ) {
        return hash_hmac( 'sha256', implode( '|', array( $visitor, $decision, $categories, $version, $created ) ), wp_salt( 'secure_auth' ) );
    }

    public static function verify_event( $visitor, $row ) {
        return ! empty( $row['event_mac'] ) && hash_equals( self::event_mac( $visitor, $row['decision'], $row['categories'], $row['policy_version'], $row['created_at'] ), $row['event_mac'] );
    }

    public static function purge_logs() {
        global $wpdb;
        $days = (int) DMEC_Settings::get()['retention_days'];
        $before = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
        // Consent records are intentionally deleted without caching.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin operates on its own private, time-sensitive consent-history table; these reads/writes should not be cached.
        $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', DMEC_Migration::consent_table(), $before ) );
    }

    public static function privacy_content() {
        if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
            wp_add_privacy_policy_content( 'Demech Consent', '<p>' . esc_html__( 'This site may store a necessary consent-preference cookie. If enabled, Demech Consent logs a pseudonymous visitor identifier, consent categories, consent action, policy version and timestamp, retained for the configured period. It does not store the visitor IP address in consent history. For logged-in accounts, a WordPress user ID is also stored to enable verified data export and erasure. Optional third-party services may process data separately when consent is granted. Review the enabled services and your legal obligations before publishing.', 'demech-consent-cookie-scanner' ) . '</p>' );
        }
    }
}
