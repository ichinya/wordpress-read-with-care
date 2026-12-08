<?php
defined( 'ABSPATH' ) || exit;

final class Read_With_Care_Feeds {
    const PARAM = 'rwc_feed';
    private const REVOKED = 'rwc_feed_revoked_';

    public static function with_identity( $record ) {
        if ( ! isset( $record['feed_id'] ) ) {
            // Older signed receipts can coincide to the second. Include the browser's
            // private form cookie so two existing readers never share a subscription.
            $record['feed_id'] = substr( hash_hmac( 'sha256', rwc_site_pack( $record ), rwc_site_csrf_secret() ), 0, 32 );
        }
        return $record;
    }

    private static function signature( $body ) {
        return hash_hmac( 'sha256', 'rwc-feed|' . get_current_blog_id() . '|' . rwc_site_revision() . '|' . $body, wp_salt( 'secure_auth' ) );
    }

    public static function token( $record ) {
        $body = $record['expires'] . '.' . $record['feed_id'];
        return $body . '.' . self::signature( $body );
    }

    private static function revoked_key( $expires, $id ) {
        return self::REVOKED . $expires . '_' . $id;
    }

    public static function valid( $token ) {
        if ( ! is_string( $token ) || ! preg_match( '/\A([0-9]{10})\.([a-f0-9]{32})\.([a-f0-9]{64})\z/', $token, $parts ) || (int) $parts[1] <= time() ) {
            return false;
        }
        return hash_equals( self::signature( $parts[1] . '.' . $parts[2] ), $parts[3] )
            && ! get_option( self::revoked_key( $parts[1], $parts[2] ) );
    }

    public static function revoke( $record ) {
        $record = self::with_identity( $record );
        $key = self::revoked_key( $record['expires'], $record['feed_id'] );
        return add_option( $key, '1', '', false ) || get_option( $key );
    }

    public static function clean_expired() {
        global $wpdb;
        // Expiration is checked on every read. WordPress's daily cleanup only reclaims storage.
        $keys = $wpdb->get_col( $wpdb->prepare(
            "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s AND option_name < %s ORDER BY option_name LIMIT 1000",
            $wpdb->esc_like( self::REVOKED ) . '%', self::REVOKED . ( time() + 1 ) . '_'
        ) );
        foreach ( $keys as $key ) { delete_option( $key ); }
    }

    public static function personalize_links( $record ) {
        $token = self::token( $record );
        $personalize = static function ( $url ) use ( $token ) {
            return rwc_site_same_origin( $url ) ? add_query_arg( self::PARAM, $token, $url ) : $url;
        };
        foreach ( array( 'feed_link', 'post_comments_feed_link', 'author_feed_link', 'category_feed_link',
            'tag_feed_link', 'taxonomy_feed_link', 'search_feed_link', 'post_type_archive_feed_link' ) as $hook ) {
            add_filter( $hook, $personalize, PHP_INT_MAX );
        }
    }
}

add_action( 'wp_scheduled_delete', array( 'Read_With_Care_Feeds', 'clean_expired' ) );
