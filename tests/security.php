<?php
/** Adversarial integration cases. Fixtures are always removed in finally. */
require __DIR__ . '/bootstrap.php';
// Keep CLI headers available while testing actual signed-cookie writes.
ob_start();
$issues = array();
function audit_read_with_care( $condition, $message ) {
    global $issues, $checks;
    ++$checks;
    if ( ! $condition ) {
        $issues[] = $message;
    }
    echo ( $condition ? 'PASS ' : 'FAIL ' ) . $message . "\n";
}

try {
    wp_set_current_user( 0 );
    update_option( Read_With_Care_Storage::OPTION_SETTINGS, array( 'scope' => 'post', 'hours' => 0, 'repeat' => 1, 'reset' => 1, 'images' => 1 ) );
    $_COOKIE = array( Read_With_Care_Access::CSRF => str_repeat( 'a', 48 ) );
    $warning = fixture_read_with_care( Read_With_Care_Storage::POST_TYPE, 'Read_With_Care security warning', 'Чувствительный материал.' );
    $post_id = fixture_read_with_care( 'post', 'Read_With_Care security fixture', 'READ_WITH_CARE_SECURITY_BODY' );
    update_post_meta( $post_id, Read_With_Care_Storage::META_WARNING, $warning );
    update_post_meta( $post_id, Read_With_Care_Storage::META_TEASER, 'READ_WITH_CARE_SECURITY_PUBLIC' );
    $media = fixture_read_with_care( 'attachment', 'READ_WITH_CARE_SECURITY_MEDIA' );
    update_post_meta( $media, '_wp_attached_file', '2099/02/read-with-care-security.png' );
    update_post_meta( $post_id, '_thumbnail_id', $media );
    $comment_id = wp_insert_comment( array( 'comment_post_ID' => $post_id,
        'comment_content' => 'READ_WITH_CARE_SECURITY_COMMENT', 'comment_author' => 'Read_With_Care security', 'comment_approved' => 1 ) );
    Read_With_Care_Media::flush();

    $query = new WP_Query( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post__in' => array( $media ), 'fields' => 'ids' ) );
    audit_read_with_care( ! in_array( $media, $query->posts, true ), 'Explicit include cannot override attachment restrictions' );

    delete_option( Read_With_Care_Storage::OPTION_MEDIA_INDEX );
    delete_post_meta( $post_id, Read_With_Care_Storage::META_MEDIA_INDEX );
    audit_read_with_care( ! get_comments( array( 'post_id' => $post_id, 'status' => 'approve' ) ), 'Missing derived media index cannot expose comments' );
    audit_read_with_care( Read_With_Care_Media::hidden( $media ), 'Missing derived media index keeps attachments closed' );
    Read_With_Care_Media::sync( $post_id );

    $during_rebuild = null;
    $observe = function ( $urls, $owner ) use ( $post_id, &$during_rebuild ) {
        if ( $owner === $post_id ) {
            $during_rebuild = ! get_comments( array( 'post_id' => $post_id, 'status' => 'approve' ) );
        }
        return $urls;
    };
    add_filter( 'read_with_care_restricted_media_urls', $observe, 10, 2 );
    Read_With_Care_Media::rebuild();
    remove_filter( 'read_with_care_restricted_media_urls', $observe );
    audit_read_with_care( true === $during_rebuild, 'Rebuild never publishes an empty access registry' );

    $relative_media = fixture_read_with_care( 'attachment', 'READ_WITH_CARE_RELATIVE_MEDIA' );
    update_post_meta( $relative_media, '_wp_attached_file', '2099/02/read-with-care-relative.png' );
    $relative_url = wp_parse_url( wp_get_upload_dir()['baseurl'], PHP_URL_PATH ) . '/2099/02/read-with-care-relative.png';
    $relative_post = fixture_read_with_care( 'post', 'Read_With_Care relative fixture', '<img src="' . $relative_url . '" alt="">' );
    update_post_meta( $relative_post, Read_With_Care_Storage::META_WARNING, $warning );
    Read_With_Care_Media::sync( $relative_post );
    audit_read_with_care( Read_With_Care_Media::hidden( $relative_media ), 'Relative image URLs without a class retain attachment ownership' );

    $other = fixture_read_with_care( 'post', 'Read_With_Care independent owner', 'READ_WITH_CARE_OTHER_BODY' );
    $interleaved = false;
    $nested = function ( $urls, $owner ) use ( $post_id, $other, $warning, &$interleaved ) {
        if ( $owner === $post_id && ! $interleaved ) {
            $interleaved = true;
            update_post_meta( $other, Read_With_Care_Storage::META_WARNING, $warning );
            Read_With_Care_Media::sync( $other );
        }
        return $urls;
    };
    add_filter( 'read_with_care_restricted_media_urls', $nested, 10, 2 );
    Read_With_Care_Media::sync( $post_id );
    remove_filter( 'read_with_care_restricted_media_urls', $nested );
    audit_read_with_care( isset( Read_With_Care_Media::index()[ $other ] ) && ! empty( Read_With_Care_Media::index()[ $other ]['ready'] ), 'Interleaved owner saves do not overwrite each other' );
    $same_owner = false;
    $nested_same = function ( $urls, $owner ) use ( $post_id, $relative_media, &$same_owner ) {
        if ( $owner === $post_id && ! $same_owner ) {
            $same_owner = true;
            update_post_meta( $post_id, '_thumbnail_id', $relative_media );
            Read_With_Care_Media::sync( $post_id );
        }
        return $urls;
    };
    add_filter( 'read_with_care_restricted_media_urls', $nested_same, 10, 2 );
    Read_With_Care_Media::sync( $post_id );
    remove_filter( 'read_with_care_restricted_media_urls', $nested_same );
    audit_read_with_care( in_array( $relative_media, Read_With_Care_Media::index()[ $post_id ]['ids'], true ), 'An older build cannot overwrite a newer revision of the same owner' );
    update_post_meta( $post_id, '_thumbnail_id', $media );
    Read_With_Care_Media::sync( $post_id );

    $GLOBALS['post'] = get_post( $post_id );
    setup_postdata( $GLOBALS['post'] );
    $shortcode_called = false;
    add_shortcode( 'read_with_care_probe', function () use ( &$shortcode_called ) { $shortcode_called = true; return 'INTERNAL_SHORTCODE_OUTPUT'; } );
    update_post_meta( $post_id, Read_With_Care_Storage::META_TEASER, '[read_with_care_probe] READ_WITH_CARE_SECURITY_PUBLIC' );
    $teaser_html = apply_filters( 'the_content', 'READ_WITH_CARE_SECURITY_BODY' );
    audit_read_with_care( ! $shortcode_called && false === strpos( $teaser_html, 'INTERNAL_SHORTCODE_OUTPUT' ), 'Public teaser does not execute shortcodes' );
    remove_shortcode( 'read_with_care_probe' );
    update_post_meta( $post_id, Read_With_Care_Storage::META_TEASER, 'READ_WITH_CARE_SECURITY_PUBLIC' );

    $age = ( new Read_With_Care_Local_Provider() )->verify( $post_id, array() );
    $grant = array( 'v' => Read_With_Care_Access::fingerprint( $post_id ), 'exp' => time() + 3600, 'method' => 'self_declared', 'provider' => 'local' );
    $_COOKIE[ Read_With_Care_Access::AGE_COOKIE ] = Read_With_Care_Access::sign( array( 'local' => $age ), 'age' );
    audit_read_with_care( ! Read_With_Care_Access::allowed( $post_id ), 'Age evidence alone does not accept a warning' );
    $_COOKIE[ Read_With_Care_Access::COOKIE ] = Read_With_Care_Access::sign( array( Read_With_Care_Access::key( $post_id ) => $grant ) );
    audit_read_with_care( Read_With_Care_Access::allowed( $post_id ), 'Independent age evidence and accepted warning together grant access' );
    update_post_meta( $warning, Read_With_Care_Storage::META_REVISION, 'new_conditions' );
    audit_read_with_care( ! Read_With_Care_Access::allowed( $post_id ) && null !== Read_With_Care_Access::age_result( 'local' ), 'New warning invalidates its acceptance while retaining valid age evidence' );
    $grant['v'] = Read_With_Care_Access::fingerprint( $post_id );
    $_COOKIE[ Read_With_Care_Access::COOKIE ] = Read_With_Care_Access::sign( array( Read_With_Care_Access::key( $post_id ) => $grant ) );
    $age['expires_at'] = time() - 1;
    $_COOKIE[ Read_With_Care_Access::AGE_COOKIE ] = Read_With_Care_Access::sign( array( 'local' => $age ), 'age' );
    audit_read_with_care( ! Read_With_Care_Access::allowed( $post_id ), 'Expired age evidence closes even an accepted warning' );
    $_COOKIE = array( Read_With_Care_Access::CSRF => str_repeat( 'a', 48 ) );
    $policy_settings = Read_With_Care::settings();
    $no_repeat = $policy_settings;
    $no_repeat['repeat'] = 0;
    update_option( Read_With_Care_Storage::OPTION_SETTINGS, $no_repeat );
    $age = ( new Read_With_Care_Local_Provider() )->verify( $post_id, array() );
    $_COOKIE[ Read_With_Care_Access::AGE_COOKIE ] = Read_With_Care_Access::sign( array( 'local' => $age ), 'age' );
    $grant['v'] = Read_With_Care_Access::fingerprint( $post_id );
    $_COOKIE[ Read_With_Care_Access::COOKIE ] = Read_With_Care_Access::sign( array( Read_With_Care_Access::key( $post_id ) => $grant ) );
    $old_form_token = Read_With_Care_Access::token( $post_id, 'confirm' );
    update_post_meta( $warning, Read_With_Care_Storage::META_REVISION, 'changed_with_no_repeat' );
    audit_read_with_care( Read_With_Care_Access::allowed( $post_id ) && ! Read_With_Care_Access::valid_token( $post_id, 'confirm', $old_form_token ), 'Disabling repeat preserves past consent but never accepts a stale form' );
    update_option( Read_With_Care_Storage::OPTION_SETTINGS, $policy_settings );
    $_COOKIE = array( Read_With_Care_Access::CSRF => str_repeat( 'a', 48 ) );
    $extra_profile = ( new Read_With_Care_Local_Provider() )->verify( $post_id, array() );
    $extra_profile['birth_date'] = '1900-01-01';
    $extra_profile['document_photo'] = 'PRIVATE_PROFILE_DATA';
    $written = Read_With_Care_Access::grant( $post_id, $extra_profile );
    $stored_age = Read_With_Care_Access::decode( $_COOKIE[ Read_With_Care_Access::AGE_COOKIE ] ?? '', 'age' )['local'] ?? array();
    audit_read_with_care( true === $written && ! isset( $stored_age['birth_date'], $stored_age['document_photo'] ) && 6 === count( $stored_age ), 'Provider profile extras are never persisted in age evidence' );
    $_COOKIE = array( Read_With_Care_Access::CSRF => str_repeat( 'a', 48 ) );

    $long_provider = 'p' . str_repeat( 'x', 63 );
    $long_required = function () use ( $long_provider ) { return $long_provider; };
    add_filter( 'read_with_care_required_provider', $long_required );
    $large_grant = array( 'v' => str_repeat( 'a', 64 ), 'exp' => time() + 3600,
        'method' => 'm' . str_repeat( 'x', 63 ), 'provider' => $long_provider, 'checked_at' => time() );
    $old_grants = array();
    for ( $i = 0; $i < 11; ++$i ) {
        $candidate = $old_grants + array( 'p' . ( 999990 + $i ) => $large_grant );
        if ( strlen( Read_With_Care_Access::sign( $candidate ) ) > 3750 ) {
            break;
        }
        $old_grants = $candidate;
    }
    $_COOKIE[ Read_With_Care_Access::COOKIE ] = Read_With_Care_Access::sign( $old_grants );
    $long_result = ( new Read_With_Care_Local_Provider() )->verify( $post_id, array() );
    $long_result['provider'] = $long_provider;
    $long_result['method'] = $large_grant['method'];
    $written = Read_With_Care_Access::grant( $post_id, $long_result );
    audit_read_with_care( true === $written && strlen( $_COOKIE[ Read_With_Care_Access::COOKIE ] ) <= 3800 && Read_With_Care_Access::allowed( $post_id ), 'A full consent cookie evicts older entries and retains the newly confirmed post' );
    remove_filter( 'read_with_care_required_provider', $long_required );
    $_COOKIE = array( Read_With_Care_Access::CSRF => str_repeat( 'a', 48 ) );

    $broken_required = function () { return 'broken'; };
    $broken_providers = function () {
        return array( 'broken' => new class implements Read_With_Care_Age_Provider {
            public function verify( $post_id, array $input ) { throw new RuntimeException( 'PRIVATE_PROVIDER_EXCEPTION' ); }
        } );
    };
    $die_handler = function () {
        return function ( $message, $title, $args ) { throw new RuntimeException( (string) $message, $args['response'] ); };
    };
    add_filter( 'read_with_care_required_provider', $broken_required );
    add_filter( 'read_with_care_providers', $broken_providers );
    add_filter( 'wp_die_handler', $die_handler );
    $old_method = $_SERVER['REQUEST_METHOD'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    if ( Read_With_Care_Site::bisclet_manages_cookies() ) {
        $_COOKIE[ Bisclet_Entry::cookie_name() ] = Bisclet_Entry::token( array(
            'consent_id' => wp_generate_uuid4(), 'event_id' => wp_generate_uuid4(),
            'revision' => Bisclet::revision( Bisclet::conditions() ),
            'categories' => array( 'necessary' => true, 'analytics' => false, 'marketing' => false ),
        ), time() + 3600 );
    }
    $_POST = reader_form_read_with_care( Read_With_Care_Public::form( $post_id, 'confirm', 'Read' ), (string) $post_id, 'confirm' );
    try {
        Read_With_Care_Access::submit();
        $closed_error = false;
    } catch ( RuntimeException $e ) {
        $closed_error = 503 === $e->getCode() && false === strpos( $e->getMessage(), 'PRIVATE_PROVIDER_EXCEPTION' ) && ! isset( $_COOKIE[ Read_With_Care_Access::COOKIE ] );
    } finally {
        remove_filter( 'read_with_care_required_provider', $broken_required );
        remove_filter( 'read_with_care_providers', $broken_providers );
        remove_filter( 'wp_die_handler', $die_handler );
        $_POST = array();
        if ( null === $old_method ) { unset( $_SERVER['REQUEST_METHOD'] ); } else { $_SERVER['REQUEST_METHOD'] = $old_method; }
    }
    audit_read_with_care( $closed_error, 'Provider exception yields a closed generic 503 without disclosing details' );

    $public_post = fixture_read_with_care( 'post', 'Read_With_Care public shared-media fixture', 'Public text' );
    update_post_meta( $public_post, '_thumbnail_id', $media );
    $media_url = wp_get_upload_dir()['baseurl'] . '/2099/02/read-with-care-security.png';
    audit_read_with_care( in_array( $public_post, Read_With_Care_Media::public_uses( $media, $post_id ), true ), 'Editor can detect a restricted file reused by a public post' );
    audit_read_with_care( array() === Read_With_Care_Public::sitemap_images( array( array( 'src' => $media_url ) ), $public_post ), 'Public image sitemap omits restricted shared files too' );
    audit_read_with_care( '' === Read_With_Care_Public::seo_image( $media_url ), 'Open Graph adapters omit restricted files on public posts too' );
    audit_read_with_care( false === strpos( Read_With_Care_Public::strip_media_html( '<meta property="og:image" content="' . $media_url . '">' ), 'read-with-care-security.png' ), 'Raw social-image tags cannot expose a restricted shared file' );
    $wpdb->update( $wpdb->posts, array( 'post_excerpt' => 'READ_WITH_CARE_CAPTION_SECRET', 'post_mime_type' => 'image/png' ), array( 'ID' => $media ) );
    clean_post_cache( $media );
    audit_read_with_care( null === wp_prepare_attachment_for_js( $media ), 'Media-library JSON is hidden from a viewer without edit permission' );
    $GLOBALS['post'] = get_post( $public_post );
    $gallery = do_shortcode( '[gallery ids="' . $media . '"]' );
    audit_read_with_care( false === strpos( $gallery, 'READ_WITH_CARE_CAPTION_SECRET' ), 'Gallery include cannot reveal the caption of a restricted file' );

    set_error_handler( function ( $severity, $message ) { throw new RuntimeException( $message ); } );
    try {
        $malformed = ! Read_With_Care_Access::valid_token( $post_id, 'confirm', array( 'bad' ) );
    } catch ( Throwable $e ) {
        $malformed = false;
    } finally {
        restore_error_handler();
    }
    audit_read_with_care( $malformed, 'Array-shaped form token is rejected without a PHP warning' );
    $result = ( new Read_With_Care_Local_Provider() )->verify( $post_id, array() );
    $bad_result = $result;
    $bad_result['expires_at'] = array( time() + 3600 );
    audit_read_with_care( is_wp_error( Read_With_Care_Access::grant( $post_id, $bad_result ) ), 'Malformed provider expiry cannot issue consent' );
    $bad_result = $result;
    $bad_result['method'] = array( 'document_verified' );
    audit_read_with_care( is_wp_error( Read_With_Care_Access::grant( $post_id, $bad_result ) ), 'Malformed provider method cannot issue consent' );

    $admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
    if ( $admins ) {
        wp_set_current_user( $admins[0]->ID );
        require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
        $previous_screen = $GLOBALS['current_screen'] ?? null;
        $GLOBALS['current_screen'] = WP_Screen::get( 'upload' );
        audit_read_with_care( is_array( wp_prepare_attachment_for_js( $media ) ), 'Authorized editor retains complete media-library JSON' );
        $GLOBALS['current_screen'] = $previous_screen;
        $_POST = array( 'read_with_care_nonce' => wp_create_nonce( 'read_with_care_save' ), 'read_with_care_warning' => 'invalid' );
        Read_With_Care_Admin::save( $post_id, get_post( $post_id ) );
        audit_read_with_care( Read_With_Care_Access::restricted( $post_id ), 'Malformed editor selection cannot silently disable a warning' );
        Read_With_Care_Admin::save( $public_post, get_post( $public_post ) );
        audit_read_with_care( Read_With_Care_Access::restricted( $public_post ), 'Malformed non-empty selection on an unguarded post enables the safe fallback' );
        update_post_meta( $public_post, Read_With_Care_Storage::META_WARNING, 0 );
        update_post_meta( $post_id, Read_With_Care_Storage::META_WARNING, $warning );
        update_post_meta( $post_id, Read_With_Care_Storage::META_TEASER, 'READ_WITH_CARE_SECURITY_PUBLIC' );
        $_POST = array();
        wp_set_current_user( 0 );
    }
    Read_With_Care_Media::flush();

    if ( in_array( '--http', $argv, true ) ) {
        $before = site_consent_read_with_care( get_permalink( $post_id ) );
        audit_read_with_care( 200 === $before['status'] && false !== strpos( $before['body'], 'read_with_care_token' ), 'Security fixture is reachable behind existing site consent' );
        $media_list = http_read_with_care( add_query_arg( array( 'rest_route' => '/wp/v2/media', 'include' => $media ), home_url( '/' ) ) );
        audit_read_with_care( 200 === $media_list['status'] && array() === json_decode( $media_list['body'], true ), 'REST media include returns an empty collection, not an error object' );
        $feed = http_read_with_care( get_feed_link( 'rss2' ) );
        preg_match( '/^ETag:\s*(.+)\r?$/mi', $feed['headers'], $etag );
        $conditional = http_read_with_care( get_feed_link( 'rss2' ), array(), null, array(
            'If-None-Match: ' . trim( $etag[1] ?? '"previous-public-copy"' ),
            'If-Modified-Since: Wed, 01 Jan 2031 00:00:00 GMT',
        ) );
        audit_read_with_care( 200 === $conditional['status'] && false !== strpos( $conditional['body'], 'READ_WITH_CARE_SECURITY_PUBLIC' ), 'Conditional feed request cannot reuse a pre-restriction body through HTTP 304' );
        $form = reader_form_read_with_care( $before['body'], $post_id, 'confirm' );
        $cross_origin = http_read_with_care( admin_url( 'admin-post.php' ), $before['cookies'], $form, array( 'Origin: https://untrusted.example' ) );
        audit_read_with_care( 403 === $cross_origin['status'], 'Cross-origin confirmation is denied even with a captured form token' );
        $bad_form = http_read_with_care( admin_url( 'admin-post.php' ), $before['cookies'], array(
            'action' => 'read_with_care_confirm', 'post_id' => $post_id, 'read_with_care_token' => array( 'bad' ),
        ) );
        audit_read_with_care( 403 === $bad_form['status'] && false === stripos( $bad_form['body'], 'warning:' ) && false === strpos( $bad_form['body'], 'class-read-with-care-access.php' ), 'Malformed HTTP form does not disclose PHP diagnostics' );
        $atom = http_read_with_care( get_feed_link( 'atom' ) );
        audit_read_with_care( 200 === $atom['status'] && false !== strpos( $atom['body'], 'READ_WITH_CARE_SECURITY_PUBLIC' ) && false === strpos( $atom['body'], 'READ_WITH_CARE_SECURITY_BODY' ), 'Atom exposes only the public teaser' );
        $comments_feed = http_read_with_care( get_post_comments_feed_link( $post_id, 'rss2' ) );
        audit_read_with_care( 200 === $comments_feed['status'] && false === strpos( $comments_feed['body'], 'READ_WITH_CARE_SECURITY_COMMENT' ), 'Post comment feed does not expose protected comments' );
        $embed = http_read_with_care( add_query_arg( array( 'rest_route' => '/oembed/1.0/embed', 'url' => get_permalink( $post_id ) ), home_url( '/' ) ) );
        $embed_data = json_decode( $embed['body'], true );
        audit_read_with_care( 200 === $embed['status'] && ! isset( $embed_data['thumbnail_url'] ) && false === strpos( $embed['body'], 'READ_WITH_CARE_SECURITY_BODY' ), 'Native oEmbed omits protected body and thumbnails' );
        update_post_meta( $post_id, Read_With_Care_Storage::META_ADULT, 1 );
        $adult_page = http_read_with_care( get_permalink( $post_id ) );
        audit_read_with_care( false !== strpos( $adult_page['body'], 'name="rating" content="adult"' ), 'Explicit adult classification can be enabled independently' );
        if ( $admins ) {
            $session_manager = WP_Session_Tokens::get_instance( $admins[0]->ID );
            $session_token = $session_manager->create( time() + 300 );
            $saved_browser_cookies = $_COOKIE;
            try {
                $login = wp_generate_auth_cookie( $admins[0]->ID, time() + 300, 'logged_in', $session_token );
                $_COOKIE[ LOGGED_IN_COOKIE ] = $login;
                wp_set_current_user( $admins[0]->ID );
                $auth = array( LOGGED_IN_COOKIE => $login, AUTH_COOKIE => wp_generate_auth_cookie( $admins[0]->ID, time() + 300, 'auth', $session_token ) );
                $editor_rest = http_read_with_care( add_query_arg( array( 'rest_route' => '/wp/v2/posts/' . $post_id, 'context' => 'edit' ), home_url( '/' ) ), $auth, null, array( 'X-WP-Nonce: ' . wp_create_nonce( 'wp_rest' ) ) );
                $editor_data = json_decode( $editor_rest['body'], true );
                audit_read_with_care( 200 === $editor_rest['status'] && 'READ_WITH_CARE_SECURITY_BODY' === ( $editor_data['content']['raw'] ?? null ), 'Authenticated editor receives raw content for Gutenberg through real REST' );
            } finally {
                $session_manager->destroy( $session_token );
                $_COOKIE = $saved_browser_cookies;
                wp_set_current_user( 0 );
            }
        }
    }
    echo count( $issues ) ? 'AUDIT FAILED: ' . count( $issues ) . " cases\n" : "SUCCESS: $checks security checks\n";
} catch ( Throwable $e ) {
    $issues[] = $e->getMessage();
    fwrite( STDERR, $e->getMessage() . "\n" . $e->getTraceAsString() . "\n" );
} finally {
    cleanup_read_with_care();
    ob_end_flush();
}
exit( $issues ? 1 : 0 );
