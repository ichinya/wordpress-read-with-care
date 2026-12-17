<?php
require __DIR__ . '/bootstrap.php';

function subscribe_test_browser() {
    unset( $GLOBALS['read_with_care_http_site_cookies'] );
    $page = site_consent_read_with_care( home_url( '/' ) );
    unset( $GLOBALS['read_with_care_http_site_cookies'] );
    $links = new WP_HTML_Tag_Processor( $page['body'] );
    while ( $links->next_tag( 'LINK' ) ) {
        $href = $links->get_attribute( 'href' );
        if ( 'application/rss+xml' === $links->get_attribute( 'type' ) && is_string( $href ) ) {
            wp_parse_str( (string) wp_parse_url( $href, PHP_URL_QUERY ), $query );
            if ( isset( $query[ Read_With_Care_Feeds::PARAM ] ) ) { return array( $page, $href, $query[ Read_With_Care_Feeds::PARAM ] ); }
        }
    }
    throw new RuntimeException( sprintf( 'Missing personalized RSS discovery link (HTTP %d, RSS types %d, subscription parameters %d, withdrawal forms %d)',
        $page['status'], substr_count( $page['body'], 'application/rss+xml' ), substr_count( $page['body'], 'rwc_feed=' ), substr_count( $page['body'], 'data-consent-withdraw' ) ) );
}

$original = get_option( Read_With_Care_Site::OPTION, null );
try {
    update_option( Read_With_Care_Site::OPTION, array_merge( (array) $original, array( 'enabled' => 1 ) ) );
    $bare = get_feed_link();
    $warning = fixture_read_with_care( Read_With_Care_Storage::POST_TYPE, 'Feed warning', 'Protected' );
    $post = fixture_read_with_care( 'post', 'Subscription fixture', 'RWC_FEED_RESTRICTED_BODY' );
    update_post_meta( $post, Read_With_Care_Storage::META_WARNING, $warning );
    update_post_meta( $post, Read_With_Care_Storage::META_TEASER, 'RWC_FEED_PUBLIC_TEASER' );
    Read_With_Care_Media::flush(); // Finish the editorial request before the separate HTTP reader visits.
    check_read_with_care( 403 === http_read_with_care( $bare )['status'], 'Ordinary reader needs consent for the feed' );
    list( $first, $link, $token ) = subscribe_test_browser();
    $anchors = new WP_HTML_Tag_Processor( $first['body'] );
    $found = false;
    while ( $anchors->next_tag( 'A' ) ) {
        if ( $link === $anchors->get_attribute( 'href' ) ) { $found = true; break; }
    }
    check_read_with_care( $found, 'Default theme offers a visible personal RSS link' );
    list( , $other ) = subscribe_test_browser();
    check_read_with_care( $other !== $link, 'Independent consents have different subscription addresses' );
    $rss = http_read_with_care( $link );
    check_read_with_care( false !== strpos( $rss['body'], 'RWC_FEED_PUBLIC_TEASER' ) && false === strpos( $rss['body'], 'RWC_FEED_RESTRICTED_BODY' ), 'Subscribed readers only receive the teaser of a restricted post' );
    check_read_with_care( 200 === $rss['status'] && false !== strpos( $rss['body'], '<rss' ) && false !== stripos( $rss['headers'], 'no-store' ), 'Private RSS subscription works without a browser cookie' );
    $atom = http_read_with_care( add_query_arg( Read_With_Care_Feeds::PARAM, $token, get_feed_link( 'atom' ) ) );
    check_read_with_care( 200 === $atom['status'] && false !== strpos( $atom['body'], '<feed' ), 'Atom subscription works without a browser cookie' );
    check_read_with_care( 403 === http_read_with_care( add_query_arg( Read_With_Care_Feeds::PARAM, $token, home_url( '/' ) ) )['status'], 'A feed subscription cannot open the website' );
    $bad = add_query_arg( Read_With_Care_Feeds::PARAM, $token . '0', $bare );
    check_read_with_care( 403 === http_read_with_care( $bad, $first['cookies'] )['status'], 'An invalid subscription stays invalid even in a consented browser' );
    $expire = array( 'expires' => time() - 1, 'feed_id' => bin2hex( random_bytes( 16 ) ) );
    check_read_with_care( ! Read_With_Care_Feeds::valid( Read_With_Care_Feeds::token( $expire ) ), 'Subscription expires with its consent' );
    preg_match( '/name="liliadna_consent_token" value="([^"]+)"/', $first['body'], $form );
    $withdrawn = http_read_with_care( home_url( '/' ), $first['cookies'], array(
        'liliadna_consent_action' => 'withdraw', 'liliadna_consent_token' => $form[1], 'liliadna_consent_return' => home_url( '/' ),
    ) );
    check_read_with_care( 303 === $withdrawn['status'] && 403 === http_read_with_care( $link, array(), null, array( 'If-None-Match: "previous"' ) )['status'], 'Withdrawn subscription cannot refresh or reuse an HTTP 304' );
    check_read_with_care( 200 === http_read_with_care( $other )['status'], 'Withdrawal affects only its own subscription' );
    list( , $renewed ) = subscribe_test_browser();
    check_read_with_care( $renewed !== $link && 403 === http_read_with_care( $link )['status'], 'New consent never revives the old link' );
    $legacy = rwc_site_unpack( $first['cookies']['liliadna_access'] );
    unset( $legacy['feed_id'] );
    $legacy_cookies = array_merge( $first['cookies'], array( 'liliadna_access' => rwc_site_pack( $legacy ), 'liliadna_consent_csrf' => bin2hex( random_bytes( 32 ) ) ) );
    $upgraded = http_read_with_care( home_url( '/' ), $legacy_cookies );
    $receipt = rwc_site_unpack( $upgraded['cookies']['liliadna_access'] );
    check_read_with_care( isset( $receipt['feed_id'] ) && $receipt['expires'] === $legacy['expires'], 'Existing consent gains a feed identity without extending its term' );
    $again = http_read_with_care( home_url( '/' ), $legacy_cookies );
    check_read_with_care( $again['cookies']['liliadna_access'] === $upgraded['cookies']['liliadna_access'], 'Parallel upgrades of the same legacy consent agree' );

    // Exercise the real crawler filter on a feed query, with an isolated positive DNS cache fixture.
    $GLOBALS['wp_query'] = new WP_Query( array( 'feed' => 'rss2' ) );
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REMOTE_ADDR'] = '192.0.2.9';
    $_SERVER['HTTP_USER_AGENT'] = 'Google-InspectionTool/1.0';
    $cached = 'pre_transient_read_with_care_bot_dns_' . md5( 'googlebot.com/192.0.2.9' );
    add_filter( $cached, '__return_true' );
    check_read_with_care( is_feed() && apply_filters( 'liliadna_fox_public_read_request', false ), 'Verified, listed crawler may read the ordinary feed without a cookie or token' );
    $_SERVER['HTTP_USER_AGENT'] = 'OtherReader/1.0';
    check_read_with_care( ! apply_filters( 'liliadna_fox_public_read_request', false ), 'Unlisted reader does not receive crawler access' );
    remove_filter( $cached, '__return_true' );
    echo "SUCCESS: $checks subscription checks\n";
} finally {
    null === $original ? delete_option( Read_With_Care_Site::OPTION ) : update_option( Read_With_Care_Site::OPTION, $original );
    cleanup_read_with_care();
}
