<?php
// WordPress may still load this basename immediately after updating 0.1.7.
// Only the canonical file has a plugin header, so the directory lists one entry.
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/read-with-care-content-warnings.php';

$rwc_old_file = plugin_basename( __FILE__ );
$rwc_new_file = plugin_basename( READ_WITH_CARE_FILE );
$rwc_active = get_option( 'active_plugins', array() );
if ( in_array( $rwc_old_file, $rwc_active, true ) ) {
    $rwc_active = array_diff( $rwc_active, array( $rwc_old_file ) );
    $rwc_active[] = $rwc_new_file;
    sort( $rwc_active );
    update_option( 'active_plugins', array_values( array_unique( $rwc_active ) ) );
}
if ( is_multisite() ) {
    $rwc_network = get_site_option( 'active_sitewide_plugins', array() );
    if ( isset( $rwc_network[ $rwc_old_file ] ) ) {
        $rwc_network[ $rwc_new_file ] = $rwc_network[ $rwc_old_file ];
        unset( $rwc_network[ $rwc_old_file ] );
        update_site_option( 'active_sitewide_plugins', $rwc_network );
    }
}
unset( $rwc_old_file, $rwc_new_file, $rwc_active, $rwc_network );
