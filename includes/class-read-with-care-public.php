<?php
defined( 'ABSPATH' ) || exit;

final class Read_With_Care_Public {
    private static $theme_template;

    public static function hooks() {
        // Also covers archives personalized by a consent cookie. Earlier/CDN caches need deployment configuration.
        if ( ! is_admin() && ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- External page-cache API.
        }
        add_action( 'init', array( __CLASS__, 'prepare_request' ), -10000 );
        add_filter( 'wp_headers', array( __CLASS__, 'headers' ), PHP_INT_MAX );
        add_action( 'send_headers', array( __CLASS__, 'no_cache' ) );
        add_filter( 'rest_post_dispatch', array( __CLASS__, 'rest_headers' ), PHP_INT_MAX, 3 );
        add_filter( 'the_posts', array( __CLASS__, 'posts' ), PHP_INT_MAX, 2 );
        add_filter( 'the_content', array( __CLASS__, 'content' ), -999 );
        add_filter( 'the_content', array( __CLASS__, 'content' ), PHP_INT_MAX );
        add_filter( 'get_the_excerpt', array( __CLASS__, 'excerpt' ), -999, 2 );
        add_filter( 'get_the_excerpt', array( __CLASS__, 'excerpt' ), PHP_INT_MAX, 2 );
        add_filter( 'the_content_feed', array( __CLASS__, 'feed' ), PHP_INT_MAX );
        add_filter( 'the_excerpt_rss', array( __CLASS__, 'feed' ), PHP_INT_MAX );
        add_filter( 'get_post_metadata', array( __CLASS__, 'metadata' ), 10, 4 );
        add_filter( 'post_thumbnail_html', array( __CLASS__, 'thumbnail' ), PHP_INT_MAX, 2 );
        add_filter( 'wp_get_attachment_image', array( __CLASS__, 'image' ), PHP_INT_MAX, 2 );
        add_filter( 'wp_get_attachment_image_src', array( __CLASS__, 'image_src' ), PHP_INT_MAX, 2 );
        add_filter( 'wp_prepare_attachment_for_js', array( __CLASS__, 'media_js' ), PHP_INT_MAX, 2 );
        add_filter( 'pre_get_posts', array( __CLASS__, 'query' ) );
        add_filter( 'posts_where', array( __CLASS__, 'media_where' ), PHP_INT_MAX, 2 );
        add_filter( 'posts_search', array( __CLASS__, 'search' ), PHP_INT_MIN, 2 );
        add_filter( 'comments_clauses', array( __CLASS__, 'comments_sql' ), PHP_INT_MAX, 2 );
        add_filter( 'comment_feed_where', array( __CLASS__, 'comment_feed_sql' ) );
        add_filter( 'comments_array', array( __CLASS__, 'comments' ), PHP_INT_MAX, 2 );
        add_filter( 'comments_open', array( __CLASS__, 'comments_open' ), PHP_INT_MAX, 2 );
        add_filter( 'get_comments_number', array( __CLASS__, 'comments_number' ), PHP_INT_MAX, 2 );
        add_filter( 'comment_text', array( __CLASS__, 'comment_text' ), PHP_INT_MAX, 2 );
        add_filter( 'preprocess_comment', array( __CLASS__, 'new_comment' ) );
        add_action( 'template_redirect', array( __CLASS__, 'redirect' ), -100 );
        add_filter( 'template_include', array( __CLASS__, 'media_template' ), PHP_INT_MAX );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
        add_action( 'wp_head', array( __CLASS__, 'head' ), 1 );
        add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
        add_filter( 'rest_pre_dispatch', array( __CLASS__, 'rest_guard' ), 10, 3 );
        add_filter( 'rest_prepare_post', array( __CLASS__, 'rest_post' ), PHP_INT_MAX, 3 );
        add_filter( 'rest_prepare_page', array( __CLASS__, 'rest_post' ), PHP_INT_MAX, 3 );
        add_filter( 'rest_prepare_attachment', array( __CLASS__, 'rest_attachment' ), PHP_INT_MAX, 3 );
        add_filter( 'rest_prepare_comment', array( __CLASS__, 'rest_comment' ), PHP_INT_MAX, 3 );
        add_filter( 'oembed_response_data', array( __CLASS__, 'oembed' ), PHP_INT_MAX, 2 );
        add_filter( 'embed_thumbnail_id', array( __CLASS__, 'embed_thumbnail' ) );
        foreach ( array( 'wpseo_metadesc', 'wpseo_opengraph_desc', 'wpseo_twitter_description', 'rank_math/frontend/description', 'rank_math/opengraph/facebook/description', 'rank_math/opengraph/twitter/description' ) as $hook ) {
            add_filter( $hook, array( __CLASS__, 'description' ), PHP_INT_MAX );
        }
        foreach ( array( 'wpseo_opengraph_image', 'wpseo_twitter_image', 'rank_math/opengraph/facebook/image', 'rank_math/opengraph/twitter/image' ) as $hook ) {
            add_filter( $hook, array( __CLASS__, 'seo_image' ), PHP_INT_MAX );
        }
        add_filter( 'wpseo_schema_graph', array( __CLASS__, 'schema' ), PHP_INT_MAX );
        add_filter( 'rank_math/json_ld', array( __CLASS__, 'schema' ), PHP_INT_MAX );
        add_filter( 'wpseo_sitemap_urlimages', array( __CLASS__, 'sitemap_images' ), PHP_INT_MAX, 2 );
        add_filter( 'rank_math/sitemap/urlimages', array( __CLASS__, 'sitemap_images' ), PHP_INT_MAX, 2 );
    }

    public static function prepare_request() {
        if ( ! is_admin() ) {
            // WP can exit with 304 before send_headers/template_redirect, reusing an old public body.
            unset( $_SERVER['HTTP_IF_NONE_MATCH'], $_SERVER['HTTP_IF_MODIFIED_SINCE'] );
        }
    }

    public static function headers( $headers ) {
        if ( ! is_admin() ) {
            $headers = array_merge( $headers, wp_get_nocache_headers() );
            $headers['Cache-Control'] = 'private, no-store, no-cache, must-revalidate, max-age=0';
            $headers['Vary'] = isset( $headers['Vary'] ) ? $headers['Vary'] . ', Cookie' : 'Cookie';
            unset( $headers['ETag'] );
        }
        return $headers;
    }

    public static function no_cache() {
        if ( ! is_admin() ) {
            self::private_headers();
        }
    }

    public static function private_headers() {
        if ( ! headers_sent() ) {
            nocache_headers();
            header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
            header( 'Vary: Cookie', false );
            header_remove( 'ETag' );
        }
    }

    public static function rest_headers( $response, $server, $request ) {
        $response->header( 'Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0' );
        $response->header( 'Vary', 'Cookie' );
        return $response;
    }

    public static function locked( $id ) {
        return Read_With_Care_Access::restricted( $id ) && ! Read_With_Care_Access::editing( $id ) && ! Read_With_Care_Access::allowed( $id );
    }

    public static function posts( $posts, $query ) {
        if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return $posts;
        }
        foreach ( $posts as &$post ) {
            if ( self::locked( $post->ID ) ) {
                // Clone: never poison the persistent object cache or the editor's raw post.
                $post = clone $post;
                $post->post_content = Read_With_Care_Access::teaser( $post->ID );
                $post->post_excerpt = Read_With_Care_Access::teaser( $post->ID );
                $post->post_content_filtered = '';
            }
        }
        return $posts;
    }

    public static function form( $id, $action, $label ) {
        return '<form class="read-with-care-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
            . '<input type="hidden" name="action" value="read_with_care_' . esc_attr( $action ) . '">'
            . '<input type="hidden" name="post_id" value="' . absint( $id ) . '">'
            . '<input type="hidden" name="read_with_care_nonce" value="' . esc_attr( wp_create_nonce( 'read_with_care_reader_' . $action . '_' . $id ) ) . '">'
            . '<input type="hidden" name="read_with_care_token" value="' . esc_attr( Read_With_Care_Access::token( $id, $action ) ) . '">'
            . '<button type="submit" class="read-with-care-button">' . esc_html( $label ) . '</button></form>';
    }

    public static function gate( $id ) {
        $w = Read_With_Care_Access::warning( $id );
        return '<section class="read-with-care-gate" aria-labelledby="read-with-care-heading-' . absint( $id ) . '">'
            . '<span class="read-with-care-badge">' . esc_html__( '18+ · Adults only', 'read-with-care-content-warnings' ) . '</span>'
            . '<h2 id="read-with-care-heading-' . absint( $id ) . '">' . esc_html( $w['heading'] ) . '</h2>'
            . '<div class="read-with-care-message">' . wpautop( wp_kses( $w['body'], Read_With_Care_Admin::allowed_html() ) ) . '</div>'
            . '<div class="read-with-care-actions"><a class="read-with-care-exit" rel="nofollow" href="' . esc_url( $w['exit_url'] ) . '">' . esc_html( $w['exit_label'] ) . '</a>'
            . self::form( $id, 'confirm', $w['confirm'] ) . '</div>'
            . '<p class="read-with-care-note">' . esc_html__( 'Confirming records your age declaration. Cookies are required to open this material.', 'read-with-care-content-warnings' ) . '</p></section>';
    }

    public static function public_html( $id, $gate = true ) {
        $teaser = wpautop( esc_html( Read_With_Care_Access::teaser( $id ) ) );
        if ( $gate ) {
            return $teaser . self::gate( $id );
        }
        return $teaser . '<p><span class="read-with-care-badge">18+</span> <a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html__( 'Read the article with a content warning', 'read-with-care-content-warnings' ) . '</a></p>';
    }

    public static function content( $content ) {
        $id = get_the_ID();
        if ( ! $id || ! Read_With_Care_Access::restricted( $id ) || Read_With_Care_Access::editing( $id ) ) {
            return $content;
        }
        if ( self::locked( $id ) ) {
            // Do not execute even public teaser/template shortcodes in intermediate filters.
            return PHP_INT_MAX === read_with_care_current_filter_priority()
                ? self::public_html( $id, is_singular() && ! is_feed() && ! is_embed() ) : '';
        }
        if ( PHP_INT_MAX === read_with_care_current_filter_priority() && is_singular() && ! is_feed() && ! is_embed()
            && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return $content . ( Read_With_Care::settings()['reset'] ? self::form( $id, 'reset', __( 'Hide this material', 'read-with-care-content-warnings' ) ) : '' );
        }
        return $content;
    }

    public static function excerpt( $excerpt, $post ) {
        if ( $post && Read_With_Care_Access::restricted( $post->ID ) && ! Read_With_Care_Access::editing( $post->ID ) ) {
            return esc_html( Read_With_Care_Access::teaser( $post->ID ) ) . ' · 18+';
        }
        return $excerpt;
    }

    public static function feed( $content ) {
        return Read_With_Care_Access::restricted( get_the_ID() ) ? self::public_html( get_the_ID(), false ) : $content;
    }

    public static function metadata( $value, $id, $key, $single ) {
        if ( ! Read_With_Care_Media::building() && '_thumbnail_id' === $key && self::locked( $id ) ) {
            return $single ? 0 : array();
        }
        return $value;
    }

    public static function thumbnail( $html, $id ) {
        return self::locked( $id ) ? '' : $html;
    }

    public static function image( $html, $id ) {
        return ! Read_With_Care_Media::building() && Read_With_Care_Media::hidden( $id ) ? '' : $html;
    }

    public static function image_src( $src, $id ) {
        return ! Read_With_Care_Media::building() && Read_With_Care_Media::hidden( $id ) ? false : $src;
    }

    public static function media_js( $data, $attachment ) {
        return Read_With_Care_Media::hidden( $attachment->ID ) ? null : $data;
    }

    public static function query( $query ) {
        if ( Read_With_Care_Media::building() ) {
            return;
        }
        if ( 'attachment' === $query->get( 'post_type' ) && Read_With_Care_Media::unresolved() ) {
            $query->set( 'post__in', array( 0 ) );
            return;
        }
        $blocked = Read_With_Care_Media::blocked_ids();
        if ( $blocked ) {
            $include = $query->get( 'post__in' );
            if ( $include ) {
                $include = array_values( array_diff( wp_parse_id_list( $include ), $blocked ) );
                $query->set( 'post__in', $include ?: array( 0 ) );
            }
            $query->set( 'post__not_in', array_unique( array_merge( (array) $query->get( 'post__not_in' ), $blocked ) ) );
        }
    }

    public static function hidden_post_ids() {
        $ids = array();
        foreach ( array_keys( Read_With_Care_Media::index() ) as $id ) {
            if ( self::locked( $id ) ) {
                $ids[] = absint( $id );
            }
        }
        return $ids;
    }

    public static function media_where( $where, $query ) {
        global $wpdb;
        if ( Read_With_Care_Media::building() ) {
            return $where;
        }
        if ( Read_With_Care_Media::unresolved() ) {
            return $where . " AND {$wpdb->posts}.post_type <> 'attachment'";
        }
        $blocked = Read_With_Care_Media::blocked_ids();
        // Unlike post__not_in, this still applies when WP_Query also has post__in.
        return $blocked ? $where . " AND {$wpdb->posts}.ID NOT IN (" . implode( ',', array_map( 'absint', $blocked ) ) . ')' : $where;
    }

    public static function search( $search, $query ) {
        global $wpdb;
        if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_posts' ) ) || empty( $query->query_vars['search_terms'] ) ) {
            return $search;
        }
        // Core has applied search_columns, exclusion prefixes, exact matching and password rules.
        // Only the excerpt and body of a gated post need to refer to its public teaser.
        $gated = "EXISTS (SELECT 1 FROM {$wpdb->postmeta} g WHERE g.post_id = {$wpdb->posts}.ID AND g.meta_key = '" . Read_With_Care_Storage::META_WARNING . "' AND g.meta_value <> '' AND g.meta_value <> '0')";
        $teaser = "(SELECT t.meta_value FROM {$wpdb->postmeta} t WHERE t.post_id = {$wpdb->posts}.ID AND t.meta_key = '" . Read_With_Care_Storage::META_TEASER . "' ORDER BY t.meta_id LIMIT 1)";

        // Core quotes LIKE values with single quotes. Skip each whole literal, including escaped and doubled quotes.
        $literal = "'(?:[^'\\\\]++|\\\\.|'')*+'";
        $column = '(?<![\w.])' . preg_quote( $wpdb->posts, '~' ) . '\.(?:post_content|post_excerpt)\b';
        $projected = preg_replace_callback( "~$literal(*SKIP)(*F)|$column~s", static function ( $match ) use ( $gated, $teaser ) {
            return "(CASE WHEN $gated THEN COALESCE($teaser, '') ELSE {$match[0]} END)";
        }, $search );
        return null === $projected ? ' AND 1=0 ' : $projected;
    }

    public static function comments_sql( $clauses, $query ) {
        global $wpdb;
        $ids = self::hidden_post_ids();
        if ( $ids ) {
            $clauses['where'] .= ' AND ' . $wpdb->comments . '.comment_post_ID NOT IN (' . implode( ',', $ids ) . ')';
        }
        return $clauses;
    }

    public static function comment_feed_sql( $where ) {
        global $wpdb;
        $ids = array_map( 'absint', array_keys( Read_With_Care_Media::index() ) );
        return $ids ? $where . ' AND ' . $wpdb->comments . '.comment_post_ID NOT IN (' . implode( ',', $ids ) . ')' : $where;
    }

    public static function comments( $comments, $id ) {
        return self::locked( $id ) ? array() : $comments;
    }

    public static function comments_open( $open, $id ) {
        return self::locked( $id ) ? false : $open;
    }

    public static function comments_number( $number, $id ) {
        return self::locked( $id ) ? 0 : $number;
    }

    public static function comment_text( $text, $comment ) {
        return $comment && self::locked( $comment->comment_post_ID ) ? '' : $text;
    }

    public static function new_comment( $data ) {
        if ( self::locked( absint( $data['comment_post_ID'] ?? 0 ) ) ) {
            wp_die( __( 'Confirm the warning on the article first.', 'read-with-care-content-warnings' ), 'Read With Care', array( 'response' => 403 ) );
        }
        return $data;
    }

    public static function redirect() {
        self::no_cache();
        if ( is_attachment() && Read_With_Care_Media::hidden( get_queried_object_id() ) ) {
            status_header( 404 );
            nocache_headers();
            wp_die( __( 'This material requires confirmation.', 'read-with-care-content-warnings' ), 'Read With Care', array( 'response' => 404 ) );
        }
    }

    public static function assets() {
        wp_enqueue_style( 'read_with_care', plugins_url( 'assets/read-with-care.css', READ_WITH_CARE_FILE ), array(), READ_WITH_CARE_VERSION );
    }

    public static function media_template( $template ) {
        if ( ! is_string( $template ) || '' === $template || is_feed() || is_robots() || is_trackback() || ! Read_With_Care_Media::index() ) {
            return $template;
        }
        $path = realpath( $template );
        if ( ! $path || ! is_file( $path ) || ! is_readable( $path ) || ! in_array( pathinfo( $path, PATHINFO_EXTENSION ), array( 'php', 'html' ), true ) ) {
            return $template;
        }
        if ( function_exists( 'wp_start_template_enhancement_output_buffer' ) ) {
            add_filter( 'wp_template_enhancement_output_buffer', array( __CLASS__, 'strip_media_html' ), PHP_INT_MAX );
        }
        self::$theme_template = $path;
        return __DIR__ . '/media-template.php';
    }

    public static function theme_template() {
        return self::$theme_template;
    }

    public static function strip_media_html( $html ) {
        // Themes can use raw first-image fallbacks instead of WordPress thumbnail APIs.
        // Remove known closed media from those tags too, before the response is sent.
        $unresolved = Read_With_Care_Media::unresolved();
        if ( ! Read_With_Care_Media::index() ) {
            return $html;
        }
        $filtered = preg_replace_callback( '~<(?:img|source|link|meta|video|audio|iframe|embed|object)\b(?:"[^"]*"|\x27[^\x27]*\x27|[^\x27">])*>~i', function ( $match ) use ( $unresolved ) {
            $processor = new WP_HTML_Tag_Processor( $match[0] );
            $processor->next_tag();
            $tag = $processor->get_tag();
            $metadata = 'META' === $tag;
            if ( $metadata && ! preg_match( '/(?:^|:)image(?:$|:)/i', (string) ( $processor->get_attribute( 'property' ) ?: $processor->get_attribute( 'name' ) ) ) ) {
                return $match[0];
            }
            if ( $unresolved && in_array( $tag, array( 'IMG', 'SOURCE', 'VIDEO', 'AUDIO', 'IFRAME', 'EMBED', 'OBJECT' ), true ) ) {
                return '';
            }
            foreach ( array( 'src', 'href', 'poster', 'data', 'data-src', 'content' ) as $attr ) {
                $url = $processor->get_attribute( $attr );
                if ( is_string( $url ) && Read_With_Care_Media::restricted_url( $url, $metadata ) ) {
                    return '';
                }
            }
            foreach ( array( 'srcset', 'imagesrcset', 'data-srcset' ) as $attr ) {
                $srcset = $processor->get_attribute( $attr );
                if ( is_string( $srcset ) ) {
                    foreach ( explode( ',', $srcset ) as $candidate ) {
                        if ( Read_With_Care_Media::restricted_url( preg_split( '/\s+/', trim( $candidate ) )[0], $metadata ) ) {
                            return '';
                        }
                    }
                }
            }
            return $match[0];
        }, $html );
        // PCRE failure must not return unfiltered HTML or an empty successful page.
        if ( null === $filtered ) {
            if ( ! headers_sent() ) {
                status_header( 503 );
            }
            return '<p>' . esc_html__( 'The page could not be prepared safely. Please refresh it later.', 'read-with-care-content-warnings' ) . '</p>';
        }
        return $filtered;
    }

    public static function head() {
        $id = get_queried_object_id();
        if ( ! is_singular() || ! Read_With_Care_Access::restricted( $id ) ) {
            return;
        }
        if ( ! defined( 'WPSEO_VERSION' ) && ! defined( 'RANK_MATH_VERSION' ) ) {
            echo '<meta name="description" content="' . esc_attr( Read_With_Care_Access::teaser( $id ) ) . '">' . "\n";
        }
        if ( get_post_meta( $id, Read_With_Care_Storage::META_ADULT, true ) ) {
            echo '<meta name="rating" content="adult">' . "\n";
        }
    }

    public static function robots( $robots ) {
        if ( is_singular() && Read_With_Care_Access::restricted( get_queried_object_id() ) && Read_With_Care::settings()['images'] ) {
            $robots['noimageindex'] = true;
            $robots['max-image-preview'] = 'none';
        }
        return $robots;
    }

    public static function rest_guard( $result, $server, $request ) {
        $route = $request->get_route();
        if ( preg_match( '~^/wp/v2/media/(\d+)(?:/|$)~i', $route, $m ) && Read_With_Care_Media::hidden( (int) $m[1] ) ) {
            return new WP_Error( 'read_with_care_media_locked', __( 'This media requires confirmation.', 'read-with-care-content-warnings' ), array( 'status' => 403 ) );
        }
        if ( preg_match( '~^/wp/v2/comments/(\d+)(?:/|$)~i', $route, $m ) ) {
            $comment = get_comment( (int) $m[1] );
            if ( $comment && self::locked( $comment->comment_post_ID ) ) {
                return new WP_Error( 'read_with_care_comment_locked', __( 'These comments require confirmation.', 'read-with-care-content-warnings' ), array( 'status' => 403 ) );
            }
        }
        return $result;
    }

    public static function rest_post( $response, $post, $request ) {
        if ( ! self::locked( $post->ID ) ) {
            if ( ! Read_With_Care_Access::editing( $post->ID ) ) {
                $data = $response->get_data();
                foreach ( array( 'content', 'excerpt' ) as $key ) {
                    if ( isset( $data[ $key ]['rendered'] ) ) {
                        $data[ $key ]['rendered'] = self::strip_media_html( $data[ $key ]['rendered'] );
                    }
                }
                if ( ! empty( $data['featured_media'] ) && Read_With_Care_Media::hidden( $data['featured_media'] ) ) {
                    $data['featured_media'] = 0;
                    $response->remove_link( 'wp:featuredmedia' );
                }
                $response->set_data( $data );
            }
            return $response;
        }
        $data = $response->get_data();
        // Whitelist: registered custom REST fields can otherwise expose original body/media.
        $data = array_intersect_key( $data, array_flip( array( 'id', 'date', 'date_gmt', 'modified', 'modified_gmt', 'slug', 'status', 'type', 'link', 'title', 'author', 'categories', 'tags' ) ) );
        $data['content'] = array( 'rendered' => self::public_html( $post->ID, false ), 'protected' => true );
        $data['excerpt'] = array( 'rendered' => wpautop( esc_html( Read_With_Care_Access::teaser( $post->ID ) ) ), 'protected' => true );
        $data['featured_media'] = 0;
        $data['comment_status'] = 'closed';
        $data['read_with_care'] = array( 'restricted' => true, 'age' => '18+', 'teaser' => Read_With_Care_Access::teaser( $post->ID ) );
        $response->set_data( $data );
        foreach ( array( 'wp:featuredmedia', 'wp:attachment', 'replies', 'version-history', 'predecessor-version' ) as $rel ) {
            $response->remove_link( $rel );
        }
        return $response;
    }

    public static function rest_attachment( $response, $post, $request ) {
        return Read_With_Care_Media::hidden( $post->ID ) ? new WP_Error( 'read_with_care_media_locked', __( 'This media requires confirmation.', 'read-with-care-content-warnings' ), array( 'status' => 403 ) ) : $response;
    }

    public static function rest_comment( $response, $comment, $request ) {
        return self::locked( $comment->comment_post_ID ) ? new WP_Error( 'read_with_care_comment_locked', __( 'These comments require confirmation.', 'read-with-care-content-warnings' ), array( 'status' => 403 ) ) : $response;
    }

    public static function oembed( $data, $post ) {
        if ( Read_With_Care_Access::restricted( $post->ID ) ) {
            unset( $data['thumbnail_url'], $data['thumbnail_width'], $data['thumbnail_height'] );
        }
        return $data;
    }

    public static function embed_thumbnail( $id ) {
        return Read_With_Care_Access::restricted( get_the_ID() ) ? 0 : $id;
    }

    public static function description( $description ) {
        $id = get_queried_object_id();
        return is_singular() && Read_With_Care_Access::restricted( $id ) ? Read_With_Care_Access::teaser( $id ) : $description;
    }

    public static function seo_image( $image ) {
        return ( is_singular() && Read_With_Care_Access::restricted( get_queried_object_id() ) ) || Read_With_Care_Media::restricted_url( $image, true ) ? '' : $image;
    }

    public static function schema( $data ) {
        if ( is_singular() && Read_With_Care_Access::restricted( get_queried_object_id() ) ) {
            return array();
        }
        return self::safe_schema( $data );
    }

    private static function safe_schema( $data ) {
        if ( ! is_array( $data ) ) {
            return is_string( $data ) && Read_With_Care_Media::restricted_url( $data, true ) ? null : $data;
        }
        foreach ( $data as $key => $value ) {
            $clean = self::safe_schema( $value );
            if ( null === $clean ) {
                unset( $data[ $key ] );
            } else {
                $data[ $key ] = $clean;
            }
        }
        return $data;
    }

    public static function sitemap_images( $images, $id ) {
        if ( Read_With_Care_Access::restricted( is_object( $id ) ? $id->ID : $id ) ) {
            return array();
        }
        return array_values( array_filter( $images, function ( $image ) {
            $url = is_array( $image ) ? ( $image['src'] ?? $image['loc'] ?? '' ) : $image;
            return ! Read_With_Care_Media::restricted_url( $url, true );
        } ) );
    }
}

/** WP_Hook exposes the current priority but there is no core global convenience function. */
function read_with_care_current_filter_priority() {
    global $wp_filter;
    return isset( $wp_filter[ current_filter() ] ) ? $wp_filter[ current_filter() ]->current_priority() : false;
}
