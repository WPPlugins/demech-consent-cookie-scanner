<?php
/**
 * Scoped frontend HTML capture for the Demech Consent tracking blocker.
 *
 * This file is selected through `template_include` and executes in the same
 * scope as WordPress's original template include. The buffer runs the existing
 * rewrite callback on flush, protecting even an early exit from the template.
 * On a normal request, `finally` explicitly closes the buffer here rather than
 * leaving its lifetime to PHP or WordPress shutdown.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

$dmec_selected_template = DMEC_Blocker::selected_template();
if ( ! is_string( $dmec_selected_template ) || ! is_readable( $dmec_selected_template ) ) {
    return;
}

$dmec_initial_buffer_level = ob_get_level();
// Like WP 6.9's template enhancement buffer, disallow partial flushes: the
// rewriter needs a complete HTML document to avoid emitting partial scripts.
$dmec_buffer_started = ob_start(
    array( 'DMEC_Blocker', 'rewrite_html' ),
    0,
    PHP_OUTPUT_HANDLER_STDFLAGS & ~PHP_OUTPUT_HANDLER_FLUSHABLE
);

try {
    // Preserve WordPress template selection and its normal PHP include scope.
    include $dmec_selected_template;
} finally {
    if ( $dmec_buffer_started ) {
        $dmec_target_level = $dmec_initial_buffer_level + 1;
        $dmec_buffers = ob_get_status( true );

        // Other components normally close their buffers inside the template.
        // If they forgot, unwind only removable buffers above ours, in the
        // same order WordPress's shutdown buffer flushing would use.
        if ( isset( $dmec_buffers[ $dmec_initial_buffer_level ] )
            && 'DMEC_Blocker::rewrite_html' === $dmec_buffers[ $dmec_initial_buffer_level ]['name'] ) {
            while ( ob_get_level() > $dmec_target_level ) {
                $dmec_top = ob_get_status();
                if ( ! ( $dmec_top['flags'] & PHP_OUTPUT_HANDLER_REMOVABLE ) ) {
                    break; // Do not forcibly close a protected buffer owned by another plugin.
                }
                ob_end_flush();
            }
            if ( $dmec_target_level === ob_get_level() ) {
                ob_end_flush(); // Explicitly invoke the HTML rewrite and close our own buffer.
            }
        }
        // If another component removed our buffer, never close its replacement.
        // If a non-removable foreign buffer remains above us, PHP will safely
        // flush ours with the same rewrite callback at request shutdown.
    }
}
