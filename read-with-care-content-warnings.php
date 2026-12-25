<?php
/**
 * Plugin Name: Read With Care — Content Warnings
 * Description: Show a site entry notice with a data policy and independent content warnings for selected posts and pages.
 * Version: 0.2.3-dev.1
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Ichi-nya
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: read-with-care-content-warnings
 * Domain Path: /languages
 */
defined( 'ABSPATH' ) || exit;
define( 'READ_WITH_CARE_VERSION', '0.2.3-dev.1' );
define( 'READ_WITH_CARE_DIR', plugin_dir_path( __FILE__ ) );
define( 'READ_WITH_CARE_FILE', __FILE__ );
require_once READ_WITH_CARE_DIR . 'includes/class-read-with-care-storage.php';
require_once READ_WITH_CARE_DIR . 'includes/class-read-with-care.php';
foreach ( array( 'access', 'media', 'public', 'indexing', 'admin' ) as $read_with_care_component ) {
    require_once READ_WITH_CARE_DIR . 'includes/class-read-with-care-' . $read_with_care_component . '.php';
}
unset( $read_with_care_component );
require_once READ_WITH_CARE_DIR . 'includes/class-read-with-care-site.php';
require_once READ_WITH_CARE_DIR . 'includes/site-access.php';

add_action( 'init', array( 'Read_With_Care', 'translations' ), 0 );
// Language packs on WordPress.org may lag behind unreleased strings on main.
add_filter( 'gettext_read-with-care-content-warnings', static function ( $translation, $text ) {
    if ( $translation !== $text || 'ru_RU' !== determine_locale() ) { return $translation; }
    static $catalog;
    if ( null === $catalog ) {
        $mo = READ_WITH_CARE_DIR . 'languages/read-with-care-content-warnings-ru_RU.mo';
        $catalog = class_exists( 'MO' ) ? new MO() : false;
        if ( ! $catalog || ! is_readable( $mo ) || ! $catalog->import_from_file( $mo ) ) { $catalog = false; }
    }
    return $catalog ? $catalog->translate( $text ) : $translation;
}, 5, 2 );
add_action( 'init', array( 'Read_With_Care', 'register' ) );
add_action( 'init', array( 'Read_With_Care', 'upgrade' ), 20 );
register_activation_hook( READ_WITH_CARE_FILE, array( 'Read_With_Care', 'activate' ) );
Read_With_Care_Access::hooks();
Read_With_Care_Media::hooks();
Read_With_Care_Public::hooks();
add_filter( 'liliadna_fox_public_read_request', array( 'Read_With_Care_Indexing', 'allow_public_read' ) );
Read_With_Care_Admin::hooks();
