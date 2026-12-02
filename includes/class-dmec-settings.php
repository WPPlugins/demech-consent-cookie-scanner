<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( ! class_exists( 'DMEC_Language' ) ) { require_once __DIR__ . '/class-dmec-language.php'; }

final class DMEC_Settings {
    const OPTION = 'dmec_settings';

    public static function defaults() {
        // A site owner can use a different admin language from the site's public
        // language. Keep the main copy in the *site* language in both contexts.
        $words = self::defaults_for_locale( self::base_locale() );
        return array(
            'policy_version' => '1',
            'banner_title' => $words['banner_title'],
            'banner_description' => $words['banner_description'],
            'accept_label' => $words['accept_label'],
            'reject_label' => $words['reject_label'],
            'customize_label' => $words['customize_label'],
            'save_label' => $words['save_label'],
            'privacy_link' => get_privacy_policy_url(),
            'retention_days' => 180,
            'scan_enabled' => 1,
            'show_floating_button' => 1,
            'scan_max_pages' => 1000,
            'scan_sitemap' => 1,
            'scan_extra_urls' => '',
            'dynamic_guard' => 1,
            'consent_receipts' => 1,
            'regional_copy_enabled' => 0,
            'regional_other_title' => '',
            'regional_other_description' => '',
            'localized_copy' => array(),
            'enabled_languages' => array(), // Legacy setting. The visitor locale is now automatic.
            'services' => DMEC_Catalog::services(),
            'cookie_notes' => array(), // Legacy saved text, kept for backward-compatible settings.
            'cookie_categories' => array(),
            'scan_reminder_days' => 30,
            'theme_preset' => 'minimal',
            'theme_accent' => '#263A5B',
            'theme_surface' => '#FFFFFF',
            'theme_text' => '#162643',
            'theme_position' => 'bottom',
            'theme_floating' => 'left',
            'theme_radius' => 14,
            'theme_scale' => 100,
        );
    }

    public static function get() {
        $defaults = self::defaults();
        $stored = get_option( self::OPTION, array() );
        if ( ! is_array( $stored ) ) { $stored = array(); }
        $settings = wp_parse_args( $stored, $defaults );
        if ( isset( $stored['scan_max_pages'] ) && (int) $stored['scan_max_pages'] <= 20 ) { $settings['scan_max_pages'] = 1000; }
        // Migrate unchanged 0.1.0 English defaults to the current locale without changing custom copy.
        $original_defaults = array(
            'banner_title' => 'Your privacy matters',
            'banner_description' => 'We use essential cookies to run this site. With your permission, we also use preferences, analytics and marketing services.',
            'accept_label' => 'Accept all',
            'reject_label' => 'Reject all',
            'customize_label' => 'Customize',
            'save_label' => 'Save preferences',
        );
        foreach ( $original_defaults as $key => $original ) {
            if ( isset( $stored[ $key ] ) && $stored[ $key ] === $original ) {
                $settings[ $key ] = $defaults[ $key ];
            }
        }
        if ( ! isset( $stored['services'] ) || ! is_array( $stored['services'] ) ) {
            $settings['services'] = $defaults['services'];
        }
        // Keep old installations compatible with newer built-in services without rewriting their custom rules.
        $stored_ids = array_column( $settings['services'], 'id' );
        foreach ( $defaults['services'] as $service ) {
            if ( ! in_array( $service['id'], $stored_ids, true ) ) { $settings['services'][] = $service; }
        }
        // Older versions stored English/Greek fields even when they were empty.
        // Only migrate languages with actual custom text; never add a duplicate
        // section for the site's main language.
        if ( ! array_key_exists( 'enabled_languages', $stored ) ) {
            $settings['enabled_languages'] = $defaults['enabled_languages'];
            foreach ( $settings['localized_copy'] as $locale => $fields ) {
                if ( ! is_array( $fields ) ) { continue; }
                if ( $locale === self::base_locale() ) {
                    foreach ( self::copy_keys() as $key ) {
                        if ( ! empty( $fields[ $key ] ) ) { $settings[ $key ] = $fields[ $key ]; }
                    }
                } elseif ( count( array_filter( $fields, static function ( $text ) { return is_string( $text ) && '' !== trim( $text ); } ) ) ) {
                    $settings['enabled_languages'][] = $locale;
                }
            }
        }
        $settings['enabled_languages'] = array_values( array_filter(
            array_unique( array_map( 'sanitize_text_field', (array) $settings['enabled_languages'] ) ),
            static function ( $locale ) { return preg_match( '/^[a-z]{2,3}(?:_[A-Z]{2})?$/', $locale ) && $locale !== self::base_locale(); }
        ) );
        return $settings;
    }

    public static function base_locale() {
        // Use the site's saved language, not the admin's preferred user language.
        $locale = get_option( 'WPLANG', '' );
        return is_string( $locale ) && preg_match( '/^[a-z]{2,3}(?:_[A-Z]{2})?$/', $locale ) ? $locale : 'en_US';
    }

    public static function copy_keys() {
        return array( 'banner_title', 'banner_description', 'accept_label', 'reject_label', 'customize_label', 'save_label' );
    }

    public static function language_options() {
        // Include site-installed languages as well as useful common choices.
        $options = array(
            'en_US' => 'English (United States)', 'en_GB' => 'English (UK)',
            'el' => 'Ελληνικά', 'fr_FR' => 'Français', 'de_DE' => 'Deutsch',
            'es_ES' => 'Español', 'it_IT' => 'Italiano', 'pt_PT' => 'Português',
            'pt_BR' => 'Português (Brasil)', 'nl_NL' => 'Nederlands',
            'pl_PL' => 'Polski', 'ro_RO' => 'Română', 'bg_BG' => 'Български',
            'tr_TR' => 'Türkçe', 'sv_SE' => 'Svenska', 'da_DK' => 'Dansk',
            'fi' => 'Suomi', 'cs_CZ' => 'Čeština', 'hu_HU' => 'Magyar',
            'hr' => 'Hrvatski', 'sk_SK' => 'Slovenčina', 'sl_SI' => 'Slovenščina',
            'et' => 'Eesti', 'lv' => 'Latviešu', 'lt_LT' => 'Lietuvių',
        );
        if ( function_exists( 'get_available_languages' ) ) {
            foreach ( get_available_languages() as $locale ) {
                if ( ! isset( $options[ $locale ] ) && preg_match( '/^[a-z]{2,3}(?:_[A-Z]{2})?$/', $locale ) ) { $options[ $locale ] = $locale; }
            }
        }
        $stored = get_option( self::OPTION, array() );
        if ( is_array( $stored ) && isset( $stored['enabled_languages'] ) ) {
            foreach ( (array) $stored['enabled_languages'] as $locale ) {
                if ( is_string( $locale ) && preg_match( '/^[a-z]{2,3}(?:_[A-Z]{2})?$/', $locale ) && ! isset( $options[ $locale ] ) ) { $options[ $locale ] = $locale; }
            }
        }
        unset( $options[ self::base_locale() ] );
        asort( $options, SORT_NATURAL | SORT_FLAG_CASE );
        return $options;
    }

    public static function defaults_for_locale( $locale ) {
        return DMEC_Language::copy( $locale );
    }

    public static function text( $key, $locale = null ) {
        $settings = self::get();
        if ( ! in_array( $key, self::copy_keys(), true ) ) { return ''; }
        $locale = null === $locale ? DMEC_Language::locale() : $locale;
        $built_in = DMEC_Language::copy( $locale );
        $site_defaults = DMEC_Language::copy( self::base_locale() );
        $original = DMEC_Language::copy( 'en_US' );
        $saved = isset( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
        // Preserve site-owner edits in the main language; other locales always
        // receive tested built-in copy (not obsolete custom translation fields).
        if ( DMEC_Language::code( $locale ) === DMEC_Language::code( self::base_locale() ) &&
            '' !== $saved && $saved !== $site_defaults[ $key ] && $saved !== $original[ $key ] ) {
            $value = $saved;
        } else {
            $value = $built_in[ $key ];
        }
        if ( ! empty( $settings['regional_copy_enabled'] ) && class_exists( 'DMEC_Region' ) && 'other' === DMEC_Region::profile() ) {
            if ( 'banner_title' === $key && ! empty( $settings['regional_other_title'] ) ) { return $settings['regional_other_title']; }
            if ( 'banner_description' === $key && ! empty( $settings['regional_other_description'] ) ) { return $settings['regional_other_description']; }
        }
        return $value;
    }

    public static function save( $input ) {
        $current = self::get();
        foreach ( array( 'banner_title', 'banner_description', 'accept_label', 'reject_label', 'customize_label', 'save_label' ) as $key ) {
            if ( isset( $input[ $key ] ) ) {
                $current[ $key ] = sanitize_text_field( wp_unslash( $input[ $key ] ) );
            }
        }
        if ( isset( $input['policy_version'] ) ) {
            $current['policy_version'] = substr( sanitize_text_field( wp_unslash( $input['policy_version'] ) ), 0, 40 );
        }
        if ( isset( $input['privacy_link'] ) ) {
            $current['privacy_link'] = esc_url_raw( wp_unslash( $input['privacy_link'] ) );
        }
        if ( isset( $input['retention_days'] ) ) {
            $current['retention_days'] = min( 730, max( 30, absint( $input['retention_days'] ) ) );
        }
        if ( isset( $input['scan_max_pages'] ) ) { $current['scan_max_pages'] = min( 2000, max( 50, absint( $input['scan_max_pages'] ) ) ); }
        if ( isset( $input['scan_extra_urls'] ) ) { $current['scan_extra_urls'] = substr( sanitize_textarea_field( wp_unslash( $input['scan_extra_urls'] ) ), 0, 3000 ); }
        // Old per-language editor entries remain stored for backwards compatibility,
        // but are no longer written or used by the automatic locale system.
        $previous_palette = array_intersect_key( $current, array_flip( array( 'theme_accent', 'theme_surface', 'theme_text' ) ) );
        foreach ( array( 'theme_accent', 'theme_surface', 'theme_text' ) as $key ) {
            if ( isset( $input[ $key ] ) ) {
                $color = sanitize_hex_color( wp_unslash( $input[ $key ] ) );
                if ( $color ) { $current[ $key ] = $color; }
            }
        }
        // Never save a theme that makes button labels or ordinary text unreadable.
        if ( ! DMEC_Theme::accessible( $current ) ) {
            foreach ( array( 'theme_accent', 'theme_surface', 'theme_text' ) as $key ) {
                $current[ $key ] = isset( $previous_palette[ $key ] ) ? $previous_palette[ $key ] : self::defaults()[ $key ];
            }
        }
        foreach ( array( 'theme_preset' => array( 'minimal', 'soft', 'dark' ),
            'theme_position' => array( 'bottom', 'top', 'center' ),
            'theme_floating' => array( 'left', 'right' ) ) as $key => $allowed ) {
            if ( isset( $input[ $key ] ) && in_array( $input[ $key ], $allowed, true ) ) { $current[ $key ] = $input[ $key ]; }
        }
        if ( isset( $input['theme_radius'] ) ) { $current['theme_radius'] = min( 28, max( 0, absint( $input['theme_radius'] ) ) ); }
        if ( isset( $input['theme_scale'] ) ) { $current['theme_scale'] = min( 120, max( 90, absint( $input['theme_scale'] ) ) ); }
        if ( isset( $input['scan_sitemap'] ) ) { $current['scan_sitemap'] = $input['scan_sitemap'] ? 1 : 0; }
        $current['dynamic_guard'] = empty( $input['dynamic_guard'] ) ? 0 : 1;
        $current['consent_receipts'] = empty( $input['consent_receipts'] ) ? 0 : 1;
        // Scanning is managed on the Cookie scan page. Banner saves must not change it.
        if ( array_key_exists( 'scan_enabled', $input ) ) {
            $current['scan_enabled'] = empty( $input['scan_enabled'] ) ? 0 : 1;
        }
        $current['show_floating_button'] = empty( $input['show_floating_button'] ) ? 0 : 1;
        $current['regional_copy_enabled'] = empty( $input['regional_copy_enabled'] ) ? 0 : 1;
        foreach ( array( 'regional_other_title', 'regional_other_description' ) as $key ) {
            if ( isset( $input[ $key ] ) ) { $current[ $key ] = substr( sanitize_textarea_field( wp_unslash( $input[ $key ] ) ), 0, 1200 ); }
        }
        update_option( self::OPTION, $current, false );
    }

    public static function categories() {
        return array( 'necessary', 'preferences', 'analytics', 'marketing' );
    }

    /** Fixed text-domain strings so category names can be extracted and translated. */
    public static function category_label( $category ) {
        switch ( $category ) {
            case 'necessary': return __( 'Necessary', 'demech-consent-cookie-scanner' );
            case 'preferences': return __( 'Preferences', 'demech-consent-cookie-scanner' );
            case 'analytics': return __( 'Analytics', 'demech-consent-cookie-scanner' );
            case 'marketing': return __( 'Marketing', 'demech-consent-cookie-scanner' );
            default: return __( 'Needs review', 'demech-consent-cookie-scanner' );
        }
    }

    public static function valid_category( $category ) {
        return in_array( $category, self::categories(), true );
    }
}
