<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Explain likely cookie purposes while clearly separating observed evidence from catalog predictions. */
final class DMEC_Declaration {
    public static function init() {
        add_shortcode( 'privacy_gate_cookie_declaration', array( __CLASS__, 'render' ) ); // Legacy alias.
        add_shortcode( 'demech_consent_cookie_declaration', array( __CLASS__, 'render' ) );
        add_shortcode( 'privacy_gate_privacy_summary', array( __CLASS__, 'privacy_summary' ) ); // Legacy alias.
        add_shortcode( 'demech_consent_privacy_summary', array( __CLASS__, 'privacy_summary' ) );
    }

    /** Only cookies observed in an HTTP response or browser scan are published. */
    public static function inventory() {
        $settings = DMEC_Settings::get();
        $scan = DMEC_Scanner::report();
        $items = array();
        foreach ( array( 'server', 'browser' ) as $method ) {
            foreach ( (array) $scan[ $method ]['cookies'] as $cookie ) {
                if ( ! is_array( $cookie ) || empty( $cookie['name'] ) ) { continue; }
                // Source-code patterns are only possible assignments, not detected cookies.
                $source = isset( $cookie['source'] ) ? (string) $cookie['source'] : '';
                if ( ! in_array( $source, array( 'HTTP Set-Cookie', 'Browser cookie', 'Live browser cookie' ), true ) ) { continue; }
                $name = substr( (string) $cookie['name'], 0, 100 );
                if ( DMEC_Catalog::is_internal_cookie( $name ) ) { continue; }
                $id = strtolower( $name );
                if ( '' === $id ) { continue; }
                $match = DMEC_Catalog::cookie_match( $name );
                $evidence = sprintf( '%s: %s', 'server' === $method ? __( 'Page scan', 'demech-consent-cookie-scanner' ) : __( 'Browser check', 'demech-consent-cookie-scanner' ), DMEC_Explain::source_label( $source ) );
                $item = isset( $items[ $id ] ) ? $items[ $id ] : array(
                    'cookie' => $name,
                    'service' => $match ? $match['name'] : __( 'Unknown — review required', 'demech-consent-cookie-scanner' ),
                    'category' => $match ? $match['category'] : 'unknown',
                    'purpose' => DMEC_Explain::cookie_purpose( $name, $match ),
                    'observed' => true,
                    'evidence' => array(),
                    'locations' => array(),
                );
                $item['evidence'] = array_values( array_unique( array_merge( $item['evidence'], array( $evidence ) ) ) );
                $locations = isset( $cookie['locations'] ) && is_array( $cookie['locations'] ) ? $cookie['locations'] : array();
                if ( ! $locations && 'browser' === $method && ! empty( $scan['browser']['url'] ) ) { $locations[] = $scan['browser']['url']; }
                $item['locations'] = array_slice( array_values( array_unique( array_merge( $item['locations'], array_filter( $locations, 'is_string' ) ) ) ), 0, 6 );
                $items[ $id ] = $item;
            }
        }
        // Classifications are documentation metadata, NOT script blocking rules.
        $overrides = isset( $settings['cookie_categories'] ) && is_array( $settings['cookie_categories'] ) ? $settings['cookie_categories'] : array();
        foreach ( $items as &$item ) {
            $key = self::cookie_key( $item['cookie'] );
            if ( isset( $overrides[ $key ] ) && in_array( $overrides[ $key ], array_merge( DMEC_Settings::categories(), array( 'unknown' ) ), true ) ) {
                $item['category'] = $overrides[ $key ];
            }
        }
        unset( $item );
        uasort( $items, static function ( $a, $b ) {
            return strcmp( $a['category'] . ':' . strtolower( $a['cookie'] ), $b['category'] . ':' . strtolower( $b['cookie'] ) );
        } );
        return array_values( $items );
    }

    /** A fixed-size safe form key, even for cookie names containing brackets. */
    public static function cookie_key( $name ) {
        return hash( 'sha256', strtolower( (string) $name ) );
    }

    public static function render() {
        $items = self::inventory();
        ob_start();
        ?>
        <section class="pg-cookie-declaration" aria-label="<?php esc_attr_e( 'Cookie declaration', 'demech-consent-cookie-scanner' ); ?>">
          <h2><?php esc_html_e( 'Cookie & service declaration', 'demech-consent-cookie-scanner' ); ?></h2>
          <p><?php esc_html_e( 'Only observed cookies are listed. Providers and types are suggested from cookie names; verify them before publishing.', 'demech-consent-cookie-scanner' ); ?></p>
          <div class="pg-declaration-scroll"><table class="pg-cookie-table"><thead><tr>
            <th scope="col"><?php esc_html_e( 'Cookie', 'demech-consent-cookie-scanner' ); ?></th>
            <th scope="col"><?php esc_html_e( 'What it does', 'demech-consent-cookie-scanner' ); ?></th>
            <th scope="col"><?php esc_html_e( 'Likely service / type', 'demech-consent-cookie-scanner' ); ?></th>
            <th scope="col"><?php esc_html_e( 'How detected', 'demech-consent-cookie-scanner' ); ?></th>
            <th scope="col"><?php esc_html_e( 'Where found', 'demech-consent-cookie-scanner' ); ?></th>
          </tr></thead><tbody>
          <?php foreach ( array_slice( $items, 0, 200 ) as $item ) : ?>
            <tr>
                <th scope="row"><code><?php echo esc_html( $item['cookie'] ); ?></code></th>
                <td><?php echo esc_html( $item['purpose'] ); ?></td>
                <td><?php echo esc_html( $item['service'] ); ?><small class="pg-muted"><?php echo esc_html( DMEC_Settings::category_label( $item['category'] ) ); ?></small></td>
                <td><span class="<?php echo $item['observed'] ? 'pg-evidence-observed' : 'pg-evidence-predicted'; ?>"><?php echo esc_html( $item['observed'] ? __( 'Seen by scanner', 'demech-consent-cookie-scanner' ) : __( 'Not observed', 'demech-consent-cookie-scanner' ) ); ?></span><?php foreach ( $item['evidence'] as $evidence ) : ?><small><?php echo esc_html( $evidence ); ?></small><?php endforeach; ?></td>
                <td><?php if ( $item['locations'] ) : foreach ( $item['locations'] as $location ) : ?><small class="pg-evidence-location"><?php echo esc_html( $location ); ?></small><?php endforeach; else : ?><span class="pg-muted"><?php esc_html_e( 'No page recorded', 'demech-consent-cookie-scanner' ); ?></span><?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if ( ! $items ) : ?><tr><td colspan="5"><?php esc_html_e( 'No cookies have been detected yet. Run a scan first.', 'demech-consent-cookie-scanner' ); ?></td></tr><?php endif; ?>
          </tbody></table></div>
          <p><button type="button" class="pg-settings-link" data-pg-open><?php esc_html_e( 'Manage privacy preferences', 'demech-consent-cookie-scanner' ); ?></button></p>
        </section>
        <?php
        return ob_get_clean();
    }

    /** Reviewable, non-legal-advice starting point, not a ready-to-publish policy. */
    public static function privacy_summary() {
        $settings = DMEC_Settings::get();
        ob_start(); ?>
        <section class="pg-privacy-summary">
            <h2><?php esc_html_e( 'How this website uses cookies', 'demech-consent-cookie-scanner' ); ?></h2>
            <p><?php esc_html_e( 'Essential storage is used to operate the site and remember privacy choices. Optional services are grouped into preferences, analytics and marketing. You may accept, reject or revisit these options at any time.', 'demech-consent-cookie-scanner' ); ?></p>
            <?php echo self::render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render() ?>
            <p><?php
                /* translators: %d: consent history retention period in days. */
                echo esc_html( sprintf( __( 'Consent history is normally retained for up to %d days, subject to the site owner’s configured policies.', 'demech-consent-cookie-scanner' ), (int) $settings['retention_days'] ) );
            ?></p>
            <?php if ( ! empty( $settings['privacy_link'] ) ) : ?><p><a href="<?php echo esc_url( $settings['privacy_link'] ); ?>"><?php esc_html_e( 'Read the full privacy policy', 'demech-consent-cookie-scanner' ); ?></a></p><?php endif; ?>
        </section>
        <?php return ob_get_clean();
    }
}
