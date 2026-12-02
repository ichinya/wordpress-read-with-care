<?php
/** Render the selected theme template in the same scope as the core template loader. */
defined( 'ABSPATH' ) || exit;

$template = Read_With_Care_Public::theme_template(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restore the core template loader's variable for the included theme.
if ( ! $template ) {
    return;
}

// Core starts this handler immediately before including the template, unless the site opts out.
if ( in_array( 'wp_finalize_template_enhancement_output_buffer', ob_list_handlers(), true ) ) {
    include $template;
    return;
}

// On older cores and streaming sites, filter only this template. The handler also protects early exits.
$read_with_care_buffer_level = ob_get_level() + 1;
ob_start( array( 'Read_With_Care_Public', 'strip_media_html' ), 0, PHP_OUTPUT_HANDLER_CLEANABLE | PHP_OUTPUT_HANDLER_REMOVABLE );
try {
    include $template;
} finally {
    // A theme can remove the buffer or leave its own above ours. Never flush a different component's buffer.
    if ( ob_get_level() === $read_with_care_buffer_level && 'Read_With_Care_Public::strip_media_html' === ob_get_status()['name'] ) {
        ob_end_flush();
    }
}
