<?php
defined( 'ABSPATH' ) || exit;

final class Read_With_Care {
    public static function translations() {
        load_plugin_textdomain( 'read-with-care-content-warnings', false, dirname( plugin_basename( READ_WITH_CARE_FILE ) ) . '/languages' );
    }

    private static function presets() {
        return array(
            'adult' => array(
                'title' => __( 'Standard 18+', 'read-with-care-content-warnings' ),
                'heading' => __( 'For adult readers', 'read-with-care-content-warnings' ),
                'body' => __( 'The following material is intended for adults. Confirm that you are at least 18 years old to continue.', 'read-with-care-content-warnings' ),
            ),
            'language' => array(
                'title' => __( 'Strong language', 'read-with-care-content-warnings' ),
                'heading' => __( 'This material contains strong language', 'read-with-care-content-warnings' ),
                'body' => __( 'This material contains strong language and is intended for adult readers.', 'read-with-care-content-warnings' ),
            ),
            'sensitive' => array(
                'title' => __( 'Sensitive content', 'read-with-care-content-warnings' ),
                'heading' => __( 'This material may be distressing', 'read-with-care-content-warnings' ),
                'body' => __( 'The text and images may be distressing. Continue only if you are prepared to see this content and are at least 18 years old.', 'read-with-care-content-warnings' ),
            ),
        );
    }

    public static function preset_text( $id, $field, $saved ) {
        $preset = get_post_meta( $id, '_read_with_care_preset', true );
        if ( ! isset( $preset['key'], $preset['original'][ $field ] ) || $saved !== $preset['original'][ $field ] ) {
            return $saved;
        }
        return self::presets()[ $preset['key'] ][ $field ] ?? $saved;
    }

    public static function settings() {
        $stored = (array) get_option( Read_With_Care_Storage::OPTION_SETTINGS, array() );
        $default_list = Read_With_Care_Indexing::default_bot_list();
        $mode = $stored['bot_list_mode'] ?? 'default';
        if ( ! isset( $stored['bot_list_mode'] ) && isset( $stored['bot_list'] ) ) {
            // Older versions saved the bundled list on every settings save. Recognize
            // that snapshot even if a site skips releases and the defaults change.
            $legacy_list = is_string( $stored['bot_list'] ) ? trim( str_replace( array( "\r\n", "\r" ), "\n", $stored['bot_list'] ) ) : '';
            $mode = Read_With_Care_Indexing::LEGACY_BOT_LIST === $legacy_list ? 'default' : 'custom';
        }
        unset( $stored['legacy_grant_bot_list'] );
        $stored['bot_list_mode'] = $mode;
        $stored['bot_list'] = 'default' === $mode ? $default_list : ( $stored['bot_list'] ?? '' );
        return wp_parse_args( $stored, array(
            'scope' => 'post', 'hours' => 0, 'repeat' => 1, 'reset' => 1, 'images' => 1,
            'public_sitemaps' => 1, 'search_bots' => 1, 'social_bots' => 1,
        ) );
    }

    public static function register() {
        register_post_type( Read_With_Care_Storage::POST_TYPE, array(
            'labels' => array( 'name' => __( 'Warnings', 'read-with-care-content-warnings' ), 'singular_name' => __( 'Warning', 'read-with-care-content-warnings' ),
                'add_new_item' => __( 'Add warning', 'read-with-care-content-warnings' ), 'edit_item' => __( 'Edit warning', 'read-with-care-content-warnings' ) ),
            'public' => false, 'show_ui' => true, 'show_in_rest' => false,
            'menu_icon' => 'dashicons-shield', 'supports' => array( 'title', 'editor' ),
            'capability_type' => 'post', 'capabilities' => array( 'create_posts' => 'manage_options',
                'edit_posts' => 'manage_options', 'edit_others_posts' => 'manage_options',
                'publish_posts' => 'manage_options', 'read_private_posts' => 'manage_options',
                'delete_posts' => 'manage_options', 'delete_others_posts' => 'manage_options',
                'delete_published_posts' => 'manage_options', 'edit_published_posts' => 'manage_options' ),
            'map_meta_cap' => true,
        ) );
    }

    public static function activate() {
        self::translations();
        self::register();
        if ( ! get_option( Read_With_Care_Storage::OPTION_INSTALLED ) ) {
            foreach ( self::presets() as $key => $row ) {
                $id = wp_insert_post( array( 'post_type' => Read_With_Care_Storage::POST_TYPE, 'post_status' => 'publish',
                    'post_title' => $row['title'], 'post_content' => $row['body'] ) );
                if ( $id ) {
                    update_post_meta( $id, Read_With_Care_Storage::META_HEADING, $row['heading'] );
                    update_post_meta( $id, '_read_with_care_preset', array( 'key' => $key, 'original' => $row ) );
                }
            }
            update_option( Read_With_Care_Storage::OPTION_INSTALLED, 1, false );
        }
        Read_With_Care_Media::rebuild();
        update_option( Read_With_Care_Storage::OPTION_SCHEMA_VERSION, 2, false );
        self::purge();
    }

    public static function upgrade() {
        if ( 2 !== (int) get_option( Read_With_Care_Storage::OPTION_SCHEMA_VERSION, 0 ) ) {
            Read_With_Care_Media::rebuild();
            delete_option( Read_With_Care_Storage::OPTION_MEDIA_INDEX );
            update_option( Read_With_Care_Storage::OPTION_SCHEMA_VERSION, 2, false );
            self::purge();
        }
    }

    public static function purge() {
        // Purge shared HTML caches when a previously public post becomes restricted.
        foreach ( array( 'wp_cache_clear_cache', 'w3tc_flush_all', 'rocket_clean_domain' ) as $fn ) {
            if ( function_exists( $fn ) ) {
                call_user_func( $fn );
            }
        }
        do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's public purge action.
        do_action( 'breeze_clear_all_cache' );
        do_action( 'read_with_care_purge_cache' );
    }
}
