<?php
defined( 'ABSPATH' ) || exit;

final class Read_With_Care_Indexing {
    public static function allow_public_read( $allowed ) {
        if ( $allowed || ! in_array( Read_With_Care_Access::request_method(), array( 'GET', 'HEAD' ), true ) ) {
            return $allowed;
        }
        $settings = Read_With_Care::settings();
        if ( $settings['public_sitemaps'] && self::is_sitemap() ) {
            return true;
        }
        return $settings['search_bots'] && ! is_preview() && ! is_trackback() && self::verified_bot();
    }

    private static function is_sitemap() {
        // Require a resolved sitemap route as well as its public URL. An extra query
        // parameter on an article must never turn the article into an exemption.
        if ( ! get_query_var( 'sitemap' ) && ! get_query_var( 'sitemap-stylesheet' ) && ! get_query_var( 'xsl' ) ) {
            return false;
        }
        $root = trailingslashit( wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/' );
        $uri = filter_var( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), FILTER_VALIDATE_REGEXP,
            array( 'options' => array( 'regexp' => '~^/(?!/)[^\x00-\x20\x7f\x5c\x23]*$~D' ) ) );
        $path = false === $uri ? null : wp_parse_url( $uri, PHP_URL_PATH );
        if ( ! is_string( $path ) || 0 !== strpos( $path, $root ) ) {
            return false;
        }
        $relative = substr( $path, strlen( $root ) );
        $keys = array_keys( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only sitemap, only allowlisted parameter names are inspected.
        if ( '' === $relative || 'index.php' === $relative ) {
            return ! array_diff( $keys, array( 'sitemap', 'sitemap-subtype', 'sitemap-stylesheet', 'paged', 'sitemap_n', 'xsl' ) );
        }
        foreach ( $keys as $key ) {
            if ( ! preg_match( '~^(?:ver|v|utm_[a-z_]+)$~D', $key ) ) {
                return false;
            }
        }
        return (bool) preg_match(
            '~^(?:sitemap(?:_index)?\.xml|wp-sitemap(?:-[a-z0-9_-]+)*\.(?:xml|xsl)|[a-z0-9_-]+-sitemap[0-9]*\.xml|[a-z0-9_-]+-sitemap\.xsl)$~D',
            $relative
        );
    }

    private static function verified_bot() {
        $agent = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) );
        $ip = filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ), FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
        if ( false === $ip ) {
            return false;
        }
        if ( preg_match( '~\b(?:Yandex(?:Bot|Images|Video|MobileBot|AccessibilityBot|RenderResourcesBot|Webmaster|Pagechecker|Direct(?:Dyn)?|Partner|Metrika)|YaDirectFetcher)\b~i', $agent ) ) {
            $domains = array( 'yandex.ru', 'yandex.net', 'yandex.com' );
        } elseif ( preg_match( '~\bGooglebot\b~i', $agent ) ) {
            $domains = array( 'googlebot.com' );
        } elseif ( preg_match( '~\bbingbot\b~i', $agent ) ) {
            $domains = array( 'search.msn.com' );
        } else {
            return false;
        }
        $key = 'read_with_care_crawler_' . md5( $domains[0] . '/' . $ip );
        if ( get_transient( $key ) ) {
            return true;
        }
        // Verify the actual TCP peer in both directions. Forwarded headers can
        // only be interpreted by the web server with a trusted-proxy policy.
        $host = strtolower( rtrim( (string) gethostbyaddr( $ip ), '.' ) );
        foreach ( $domains as $domain ) {
            $suffix = '.' . $domain;
            if ( substr( $host, -strlen( $suffix ) ) !== $suffix ) {
                continue;
            }
            $ipv6 = false !== strpos( $ip, ':' );
            $records = dns_get_record( $host, $ipv6 ? DNS_AAAA : DNS_A );
            foreach ( $records ?: array() as $record ) {
                $address = $record[ $ipv6 ? 'ipv6' : 'ip' ] ?? '';
                if ( $address && inet_pton( $address ) === inet_pton( $ip ) ) {
                    set_transient( $key, 1, min( HOUR_IN_SECONDS, max( 1, (int) $record['ttl'] ) ) );
                    return true;
                }
            }
        }
        return false;
    }
}
