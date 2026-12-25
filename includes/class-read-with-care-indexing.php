<?php
defined( 'ABSPATH' ) || exit;

final class Read_With_Care_Indexing {
    // Frozen for recognizing saved 0.2.2 defaults and existing reader confirmations.
    public const LEGACY_BOT_LIST = "Googlebot*\nGoogle-InspectionTool\nYandexBot\nYandexImages\nYandexVideo\nYandexMobileBot\nYandexAccessibilityBot\nYandexRenderResourcesBot\nYandexWebmaster\nYandexPagechecker\nYandexDirect\nYandexDirectDyn\nYandexPartner\nYandexMetrika\nYaDirectFetcher\nbingbot";
    private const PROVIDERS = array(
        'google' => array( 'domains' => array( 'googlebot.com' ), 'bots' => array( 'Googlebot*', 'Google-InspectionTool' ) ),
        'yandex' => array( 'domains' => array( 'yandex.ru', 'yandex.net', 'yandex.com' ), 'bots' => array(
            'YandexBot', 'YandexImages', 'YandexVideo', 'YandexMobileBot', 'YandexAccessibilityBot',
            'YandexRenderResourcesBot', 'YandexWebmaster', 'YandexPagechecker', 'YandexDirect',
            'YandexDirectDyn', 'YandexPartner', 'YandexMetrika', 'YaDirectFetcher' ) ),
        'bing' => array( 'domains' => array( 'search.msn.com' ), 'bots' => array( 'bingbot' ) ),
    );
    private const SOCIAL_BOTS = array(
        'TelegramBot',
        'vkShare',
        'VKRobot',
        'WhatsApp',
        'Discordbot',
        'Twitterbot',
        'facebookexternalhit',
        'Facebot',
        'Slackbot',
        'Slack-ImgProxy',
        'LinkedInBot',
        'Pinterestbot',
        'Viber',
        'Odnoklassniki',
        'OKBot',
        'SkypeUriPreview',
        'Applebot',
        'Mastodon',
    );

    public static function default_bot_list() {
        return implode( "\n", array_merge( ...array_column( self::PROVIDERS, 'bots' ) ) );
    }

    // Built-in names need no DNS suffix in the editor. Other rules must supply
    // the crawler operator's domain; a User-Agent alone does not grant access.
    public static function parse_bot_list( $text ) {
        $rules = array();
        $lines = is_string( $text ) ? preg_split( '/\r\n|\n|\r/', $text ) : array( '|' );
        foreach ( $lines as $number => $line ) {
            if ( '' === trim( $line ) ) { continue; }
            $parts = array_map( 'trim', explode( '|', $line, 2 ) );
            $mask = strtolower( $parts[0] );
            $domains = array();
            if ( isset( $parts[1] ) ) {
                $domains = array_map( 'trim', explode( ',', strtolower( $parts[1] ) ) );
            } else {
                foreach ( self::PROVIDERS as $prefix => $provider ) {
                    if ( 0 === strpos( $mask, $prefix ) || in_array( $mask, array_map( 'strtolower', $provider['bots'] ), true ) ) {
                        $domains = $provider['domains'];
                        break;
                    }
                }
            }
            $valid = (bool) preg_match( '/\A[a-z0-9.*_-]{1,128}\z/', $mask ) && preg_match( '/[a-z0-9]/', $mask ) && $domains;
            foreach ( $domains as $domain ) {
                if ( ! filter_var( $domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) || ! preg_match( '/\.[a-z][a-z0-9-]*\z/', $domain ) ) {
                    $valid = false;
                }
            }
            if ( ! $valid ) {
                /* translators: %d is the line number in the crawler list. */
                return new WP_Error( 'read_with_care_bot_rule', sprintf( __( 'Check crawler rule on line %d. Use a built-in name, or a name mask followed by | and the operator’s DNS domain.', 'read-with-care-content-warnings' ), $number + 1 ) );
            }
            $rules[ $mask ] = array_unique( array_merge( $rules[ $mask ] ?? array(), $domains ) );
        }
        return $rules;
    }

    public static function allow_public_read( $allowed ) {
        if ( $allowed || ! in_array( Read_With_Care_Access::request_method(), array( 'GET', 'HEAD' ), true ) ) {
            return $allowed;
        }
        $settings = Read_With_Care::settings();
        if ( $settings['public_sitemaps'] && self::is_sitemap() ) {
            return true;
        }
        if ( is_preview() || is_trackback() ) {
            return false;
        }
        if ( ! empty( $settings['social_bots'] ) && self::social_bot() ) {
            return true;
        }
        return $settings['search_bots'] && self::verified_bot( $settings['bot_list'] );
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

    public static function crawler_domains( $agent, $list ) {
        $rules = self::parse_bot_list( $list );
        if ( is_wp_error( $rules ) || ! $rules ) { return array(); }
        $tokens = preg_split( '/[^a-z0-9._-]+/', strtolower( $agent ), -1, PREG_SPLIT_NO_EMPTY );
        $domains = array();
        foreach ( $rules as $mask => $suffixes ) {
            foreach ( $tokens as $token ) {
                if ( fnmatch( $mask, $token ) ) {
                    $domains = array_merge( $domains, $suffixes );
                    break;
                }
            }
        }
        $domains = array_unique( $domains );
        sort( $domains );
        return $domains;
    }

    public static function social_bot( $agent = null ) {
        $agent = null === $agent ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) : (string) $agent;
        if ( '' === $agent ) { return false; }
        $tokens = preg_split( '/[^a-z0-9._-]+/', strtolower( $agent ), -1, PREG_SPLIT_NO_EMPTY );
        $masks = array_map( 'strtolower', self::SOCIAL_BOTS );
        foreach ( $tokens as $token ) {
            if ( in_array( $token, $masks, true ) ) {
                return true;
            }
        }
        return false;
    }

    private static function public_ip( $value ) {
        return filter_var( trim( (string) $value ), FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
    }

    public static function client_ip() {
        $remote = trim( (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
        if ( ! filter_var( $remote, FILTER_VALIDATE_IP ) ) {
            return false;
        }
        $public = self::public_ip( $remote );
        if ( false !== $public ) {
            return $public;
        }
        // Only trust proxy headers when TCP peer is a local/private reverse proxy (e.g. Varnish/Nginx),
        // reading the rightmost external address added by the proxy so clients cannot spoof earlier hops.
        $forwarded = wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '' );
        if ( is_string( $forwarded ) && '' !== trim( $forwarded ) ) {
            foreach ( array_reverse( explode( ',', $forwarded ) ) as $candidate ) {
                $ip = self::public_ip( $candidate );
                if ( false !== $ip ) {
                    return $ip;
                }
            }
            return false;
        }
        return self::public_ip( wp_unslash( $_SERVER['HTTP_X_REAL_IP'] ?? '' ) );
    }

    private static function verified_bot( $list ) {
        $ip = self::client_ip();
        if ( false === $ip ) { return false; }
        $agent = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) );
        $domains = self::crawler_domains( $agent, $list );
        if ( ! $domains ) { return false; }
        $key = 'read_with_care_bot_dns_' . md5( implode( ',', $domains ) . '/' . $ip );
        if ( get_transient( $key ) ) {
            return true;
        }
        // Verify the actual TCP peer in both directions. Forwarded headers can
        // only be interpreted by the web server with a trusted-proxy policy.
        $host = strtolower( rtrim( (string) gethostbyaddr( $ip ), '.' ) );
        foreach ( $domains as $domain ) {
            $suffix = '.' . $domain;
            if ( $host !== $domain && substr( $host, -strlen( $suffix ) ) !== $suffix ) {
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
