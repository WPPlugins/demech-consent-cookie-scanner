<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Theme settings are scoped inside Demech Consent's Shadow DOM, never the site theme. */
final class DMEC_Theme {
    public static function contrast_ratio( $first, $second ) {
        $luminance = static function ( $color ) {
            if ( ! preg_match( '/^#[a-f0-9]{6}$/i', (string) $color ) ) { return 0; }
            $rgb = array( hexdec( substr( $color, 1, 2 ) ), hexdec( substr( $color, 3, 2 ) ), hexdec( substr( $color, 5, 2 ) ) );
            $linear = array_map( static function ( $n ) {
                $n /= 255;
                return $n <= 0.04045 ? $n / 12.92 : pow( ( $n + 0.055 ) / 1.055, 2.4 );
            }, $rgb );
            return $linear[0] * 0.2126 + $linear[1] * 0.7152 + $linear[2] * 0.0722;
        };
        $a = $luminance( $first ); $b = $luminance( $second );
        return ( max( $a, $b ) + 0.05 ) / ( min( $a, $b ) + 0.05 );
    }
    public static function accessible( $s ) {
        return self::contrast_ratio( $s['theme_accent'], '#FFFFFF' ) >= 4.5 &&
            self::contrast_ratio( $s['theme_text'], $s['theme_surface'] ) >= 4.5;
    }

    public static function variables( $s ) {
        $defaults = DMEC_Settings::defaults();
        $accent = sanitize_hex_color( isset( $s['theme_accent'] ) ? $s['theme_accent'] : $defaults['theme_accent'] );
        $surface = sanitize_hex_color( isset( $s['theme_surface'] ) ? $s['theme_surface'] : $defaults['theme_surface'] );
        $text = sanitize_hex_color( isset( $s['theme_text'] ) ? $s['theme_text'] : $defaults['theme_text'] );
        $radius = min( 28, max( 0, (int) $s['theme_radius'] ) );
        $scale = min( 120, max( 90, (int) $s['theme_scale'] ) );
        return array(
            '--pg-accent' => $accent ?: '#263A5B',
            '--pg-surface' => $surface ?: '#FFFFFF',
            '--pg-text-color' => $text ?: '#162643',
            '--pg-radius' => $radius . 'px',
            '--pg-text-scale' => ( $scale / 100 ),
        );
    }
    public static function style( $settings ) {
        $parts = array();
        foreach ( self::variables( $settings ) as $key => $value ) { $parts[] = $key . ':' . $value; }
        return implode( ';', $parts );
    }
}
