<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Conservative known-service blocking. Always produces consent-neutral HTML for safe page caching.
 * Does NOT guarantee blocking of PHP-set cookies, arbitrary JS, XHR, server-side tracking or CDNs rewriting output.
 */
final class DMEC_Blocker {
    public static function init() {
        add_action( 'wp', array( __CLASS__, 'register_early_assets' ), -10000 );
        add_action( 'wp_head', array( __CLASS__, 'print_early_assets' ), -10000 );
        add_filter( 'script_loader_tag', array( __CLASS__, 'registered_script' ), 7, 3 );
        add_filter( 'wp_inline_script_attributes', array( __CLASS__, 'registered_inline' ), 7, 2 );
        // Only capture the actual selected frontend template, not redirects or
        // unrelated output. The wrapper closes this buffer within the include.
        add_filter( 'template_include', array( __CLASS__, 'buffer_template' ), PHP_INT_MAX );
    }


    /**
     * Register before wp_head. Printing through wp_print_scripts() at the earliest
     * head priority preserves the existing pre-tracker execution order without
     * outputting an unmanaged inline JavaScript tag from PHP.
     */
    public static function register_early_assets() {
        if ( ! self::eligible() ) { return; }
        wp_register_script( 'dmec-early-consent', false, array(), DMEC_VERSION, false );
        wp_enqueue_script( 'dmec-early-consent' );
        $settings = DMEC_Settings::get();
        if ( empty( $settings['dynamic_guard'] ) ) { return; }
        wp_register_script( 'dmec-early-guard', DMEC_URL . 'assets/js/guard.js', array( 'dmec-early-consent' ), DMEC_VERSION, false );
        wp_enqueue_script( 'dmec-early-guard' );
        $services = array();
        foreach ( $settings['services'] as $service ) {
            if ( empty( $service['enabled'] ) ) { continue; }
            $services[] = array( 'id' => $service['id'], 'category' => $service['category'], 'patterns' => array_values( $service['patterns'] ), 'enabled' => true );
        }
        $config = array( 'services' => $services, 'policyVersion' => (string) $settings['policy_version'], 'cookieName' => DMEC_Consent::COOKIE, 'legacyCookieName' => DMEC_Consent::LEGACY_COOKIE );
        wp_add_inline_script( 'dmec-early-guard', 'window.DemechConsentGuardConfig=window.PrivacyGateGuardConfig=' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
    }

    /** Print early through WordPress' registered script loader, not raw tags. */
    public static function print_early_assets() {
        if ( ! self::eligible() ) { return; }
        wp_print_scripts( array( 'dmec-early-consent', 'dmec-early-guard' ) );
    }

    private static function eligible() {
        return ! is_admin() && ! wp_doing_ajax() && ! is_feed() && ! is_robots() && ! is_trackback() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
    }

    /** Selected template saved for the scoped buffering wrapper. */
    private static $selected_template = '';

    /**
     * Wrap the final theme template so its HTML is rewritten before delivery.
     * Unlike a template_redirect buffer, our buffer is closed explicitly inside
     * the same template include. No buffer is started for non-template requests.
     *
     * @param string $template Original path chosen by WordPress and other filters.
     * @return string Path to the plugin's scoped wrapper, or the original path.
     */
    public static function buffer_template( $template ) {
        if ( ! self::eligible() || ! is_string( $template ) || '' === $template || ! is_readable( $template ) ) {
            return $template;
        }
        $wrapper = DMEC_PATH . 'includes/dmec-buffered-template.php';
        if ( $template === $wrapper || ! is_readable( $wrapper ) ) {
            return $template;
        }
        self::$selected_template = $template;
        return $wrapper;
    }

    /** Retrieve the exact template chosen by WordPress (including Elementor overrides). */
    public static function selected_template() {
        return self::$selected_template;
    }

    public static function registered_script( $tag, $handle, $src ) {
        if ( ! self::eligible() || 0 === strpos( $handle, 'dmec-' ) || 0 === strpos( $handle, 'pg-' ) ) { return $tag; }
        $service = DMEC_Catalog::find( $handle, 'handle' );
        if ( ! $service ) { $service = DMEC_Catalog::find( $src ); }
        return $service ? self::defer_script( $tag, $service['category'] ) : $tag;
    }

    public static function registered_inline( $attributes, $data ) {
        if ( ! self::eligible() ) { return $attributes; }
        $id = isset( $attributes['id'] ) ? (string) $attributes['id'] : '';
        if ( 0 === strpos( $id, 'dmec-' ) || 0 === strpos( $id, 'pg-' ) || isset( $attributes['data-pg-essential'] ) ) { return $attributes; }
        $handle = preg_replace( '/-js-(before|after|extra)$/', '', $id );
        $service = $handle && $handle !== $id ? DMEC_Catalog::find( $handle, 'handle' ) : null;
        if ( ! $service ) { $service = self::inline_service( $data ); }
        if ( $service ) {
            $attributes['data-pg-category'] = $service['category'];
            if ( ! empty( $attributes['type'] ) ) { $attributes['data-pg-orig-type'] = $attributes['type']; }
            $attributes['type'] = 'text/plain';
        }
        return $attributes;
    }

    private static function inline_service( $code ) {
        // Restrict to recognizable tracking bootstraps; do not try to classify every inline script.
        $signatures = array(
            'google-tag-manager' => array( 'gtm.start', "'gtm.js'", '"gtm.js"', 'googletagmanager.com/gtm.js' ),
            'meta-pixel' => array( "fbq('init'", 'fbq("init"', 'fbevents.js' ),
            'hotjar' => array( 'static.hotjar.com/c/hotjar-', 'hj.q=hj.q||[]' ),
            'microsoft-clarity' => array( 'clarity.ms/tag/', 'clarity.q=clarity.q||[]' ),
            'tiktok-pixel' => array( 'analytics.tiktok.com/i18n/pixel' ),
        );
        $services = DMEC_Settings::get()['services'];
        foreach ( $services as $service ) {
            if ( empty( $service['enabled'] ) || ! isset( $signatures[ $service['id'] ] ) ) { continue; }
            foreach ( $signatures[ $service['id'] ] as $needle ) {
                if ( false !== stripos( $code, $needle ) ) { return $service; }
            }
        }
        return null;
    }

    private static function defer_script( $html, $category ) {
        if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) { return $html; }
        $tag = new WP_HTML_Tag_Processor( $html );
        if ( ! $tag->next_tag( 'script' ) || $tag->get_attribute( 'data-pg-category' ) || $tag->get_attribute( 'data-pg-essential' ) ) { return $html; }
        $source = $tag->get_attribute( 'src' );
        $original_type = $tag->get_attribute( 'type' );
        if ( $original_type && in_array( strtolower( $original_type ), array( 'application/ld+json', 'application/json', 'importmap', 'speculationrules' ), true ) ) { return $html; }
        if ( $source ) { $tag->set_attribute( 'data-pg-src', $source ); $tag->remove_attribute( 'src' ); }
        if ( $original_type ) { $tag->set_attribute( 'data-pg-orig-type', $original_type ); }
        $tag->set_attribute( 'type', 'text/plain' );
        $tag->set_attribute( 'data-pg-category', $category );
        return $tag->get_updated_html();
    }

    public static function rewrite_html( $html ) {
        if ( ! is_string( $html ) || false === stripos( $html, '<html' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) { return $html; }
        // Covers raw tags emitted by themes/plugins in addition to wp_enqueue_script() handles.
        $html = preg_replace_callback( '~<script\b[^>]*>.*?</script\s*>~is', static function ( $matches ) {
            $tag = new WP_HTML_Tag_Processor( $matches[0] );
            if ( ! $tag->next_tag( 'script' ) || $tag->get_attribute( 'data-pg-essential' ) || $tag->get_attribute( 'data-pg-category' ) ) { return $matches[0]; }
            $script_id = (string) $tag->get_attribute( 'id' );
            if ( 0 === strpos( $script_id, 'dmec-' ) || 0 === strpos( $script_id, 'pg-' ) ) { return $matches[0]; }
            $source = (string) $tag->get_attribute( 'src' );
            $service = $source ? DMEC_Catalog::find( $source ) : null;
            if ( ! $service ) {
                $service = self::inline_service( $matches[0] );
            }
            return $service ? self::defer_script( $matches[0], $service['category'] ) : $matches[0];
        }, $html );

        // Tracking pixels can transmit data even without JavaScript (for example, in a <noscript> tag).
        $html = preg_replace_callback( '~<img\b[^>]*>~is', static function ( $matches ) {
            $tag = new WP_HTML_Tag_Processor( $matches[0] );
            if ( ! $tag->next_tag( 'img' ) || $tag->get_attribute( 'data-pg-category' ) ) { return $matches[0]; }
            $src = (string) $tag->get_attribute( 'src' );
            $srcset = (string) $tag->get_attribute( 'srcset' );
            $service = DMEC_Catalog::find( $src );
            if ( ! $service && $srcset ) { $service = DMEC_Catalog::find( $srcset ); }
            if ( ! $service ) { return $matches[0]; }
            $tag->set_attribute( 'data-pg-src', $src );
            $tag->set_attribute( 'data-pg-category', $service['category'] );
            $tag->set_attribute( 'src', 'data:image/gif;base64,R0lGODlhAQABAAD/ACwAAAAAAQABAAACADs=' );
            if ( $tag->get_attribute( 'srcset' ) ) {
                $tag->set_attribute( 'data-pg-srcset', $tag->get_attribute( 'srcset' ) );
                $tag->remove_attribute( 'srcset' );
            }
            return $tag->get_updated_html();
        }, $html );
        // Remove preload / preconnect hints that could otherwise make network requests before consent.
        $html = preg_replace_callback( '~<link\b[^>]*>~is', static function ( $matches ) {
            $tag = new WP_HTML_Tag_Processor( $matches[0] );
            if ( ! $tag->next_tag( 'link' ) ) { return $matches[0]; }
            $href = (string) $tag->get_attribute( 'href' );
            $rel = strtolower( (string) $tag->get_attribute( 'rel' ) );
            $service = DMEC_Catalog::find( $href );
            if ( ! $service ) { return $matches[0]; }
            if ( preg_match( '/(?:preload|modulepreload|prefetch|preconnect|dns-prefetch)/', $rel ) ) { return ''; }
            if ( false !== strpos( $rel, 'stylesheet' ) ) {
                $tag->set_attribute( 'data-pg-href', $href );
                $tag->set_attribute( 'data-pg-category', $service['category'] );
                $tag->set_attribute( 'data-pg-original-rel', $rel );
                $tag->remove_attribute( 'href' );
                $tag->set_attribute( 'rel', 'alternate' );
                return $tag->get_updated_html();
            }
            return $matches[0];
        }, $html );
        return preg_replace_callback( '~<iframe\b[^>]*>(?:.*?)</iframe\s*>~is', static function ( $matches ) {
            $tag = new WP_HTML_Tag_Processor( $matches[0] );
            if ( ! $tag->next_tag( 'iframe' ) ) { return $matches[0]; }
            $source = (string) $tag->get_attribute( 'src' );
            $service = DMEC_Catalog::find( $source );
            if ( ! $service ) { return $matches[0]; }
            $title = (string) $tag->get_attribute( 'title' );
            $width = preg_match( '/^\d{1,4}$/', (string) $tag->get_attribute( 'width' ) ) ? (int) $tag->get_attribute( 'width' ) : 560;
            $height = preg_match( '/^\d{1,4}$/', (string) $tag->get_attribute( 'height' ) ) ? (int) $tag->get_attribute( 'height' ) : 315;
            // Render embed controls inside their own shadow tree. The main banner
            // already has one, but external content placeholders live in theme
            // markup (Elementor, etc.) and need the same isolation.
            $is_map = 'google-maps' === $service['id'];
            $is_video = in_array( $service['id'], array( 'youtube', 'vimeo' ), true );
            $heading = $is_map ? DMEC_Language::text( 'Google Maps' ) : ( $is_video ? DMEC_Language::text( 'Video' ) : DMEC_Language::text( 'External content' ) );
            $message = DMEC_Language::text( 'This content is provided by another website. Loading it may share your IP address and store cookies.' );
            $load_label = $is_map ? DMEC_Language::text( 'Load map once' ) : DMEC_Language::text( 'Load content once' );
            // The embed stylesheet is enqueued through WordPress and added to
            // each declarative ShadowRoot by consent.js; no inline style tag.
            return '<div class="pg-embed" data-pg-embed-src="' . esc_url( $source ) . '" data-pg-category="' . esc_attr( $service['category'] ) . '" data-pg-embed-title="' . esc_attr( $title ) . '" style="aspect-ratio:' . absint( $width ) . '/' . absint( $height ) . ';min-height:240px;width:100%;max-width:100%;display:block;position:relative">'
                . '<template shadowrootmode="open" data-pg-embed-template>'
                . '<div class="pg-embed-notice" role="group" aria-label="' . esc_attr( $heading ) . '"><div class="pg-embed-art" aria-hidden="true">' . ( $is_map ? '⌖' : '▶' ) . '</div><strong class="pg-embed-title">' . esc_html( $heading ) . '</strong><p class="pg-embed-description">' . esc_html( $message ) . '</p><div class="pg-embed-buttons"><button class="pg-embed-button" type="button" data-pg-load-embed>' . esc_html( $load_label ) . '</button><button class="pg-embed-button pg-embed-button-secondary" type="button" data-pg-open>' . esc_html__( 'Privacy settings', 'demech-consent-cookie-scanner' ) . '</button></div></div>'
                . '<slot name="pg-embed-content"></slot></template></div>';
        }, $html );
    }
}
