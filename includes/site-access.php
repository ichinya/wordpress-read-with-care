<?php
/** Mandatory, signed browser permission. No article markup is sent before consent. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/class-read-with-care-feeds.php';

// HTML must never be shared between visitors with and without permission.
// Cache drop-ins run before themes: purge/disable their existing HTML cache too.
if ( Read_With_Care_Site::enabled() && ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }

function rwc_site_revision() {
    // A changed notice requires a new consent. Old theme-only receipts cannot silently authorize new wording.
    static $revision;
    if ( null === $revision ) {
        $revision = 'site:' . hash( 'sha256', wp_json_encode( array(
            Read_With_Care_Site::copy( 'banner' ), Read_With_Care_Site::copy( 'policy' ), Read_With_Care_Site::url( 'policy' )
        ) ) );
    }
    return $revision;
}
function rwc_site_age_required() {
    return true;
}
function rwc_site_path() {
    return trailingslashit( wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/' );
}
function rwc_site_pack( $record ) {
    $body = rtrim( strtr( base64_encode( wp_json_encode( $record ) ), '+/', '-_' ), '=' );
    return $body . '.' . hash_hmac( 'sha256', $body, wp_salt( 'auth' ) );
}
function rwc_site_unpack( $token, $now = null ) {
    if ( ! is_string( $token ) || strlen( $token ) > 2048 || ! preg_match( '/^([A-Za-z0-9_-]+)\.([a-f0-9]{64})$/D', $token, $parts ) ) { return null; }
    if ( ! hash_equals( hash_hmac( 'sha256', $parts[1], wp_salt( 'auth' ) ), $parts[2] ) ) { return null; }
    $json = base64_decode( strtr( $parts[1], '-_', '+/' ), true );
    $value = false === $json ? null : json_decode( $json, true );
    $now = null === $now ? time() : $now;
    if ( ! is_array( $value ) || ( $value['version'] ?? null ) !== rwc_site_revision()
        || ( $value['analytics'] ?? null ) !== true || ( $value['ads'] ?? null ) !== true
        || ! isset( $value['ageConfirmed'], $value['issued'], $value['expires'] )
        || ! is_bool( $value['ageConfirmed'] ) || ! is_int( $value['issued'] ) || ! is_int( $value['expires'] )
        || $value['issued'] <= 0 || $value['issued'] > $now + 60 || $value['expires'] <= $now
        || $value['expires'] !== $value['issued'] + 180 * DAY_IN_SECONDS
        || ( rwc_site_age_required() && ! $value['ageConfirmed'] ) ) { return null; }
    return $value;
}
function rwc_site_record() {
    if ( ! Read_With_Care_Site::enabled() ) { return null; }
    return rwc_site_unpack( isset( $_COOKIE['liliadna_access'] ) ? wp_unslash( $_COOKIE['liliadna_access'] ) : '' );
}
function rwc_site_cookie( $name, $value, $expires ) {
    setcookie( $name, $value, array( 'expires' => $expires, 'path' => rwc_site_path(),
        'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
}
function rwc_site_no_cache() {
    nocache_headers();
    header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
    header( 'Vary: Cookie', false );
}
function rwc_site_csrf_secret() {
    $secret = isset( $_COOKIE['liliadna_consent_csrf'] ) ? wp_unslash( $_COOKIE['liliadna_consent_csrf'] ) : '';
    if ( ! is_string( $secret ) || ! preg_match( '/^[a-f0-9]{64}$/D', $secret ) ) {
        $secret = bin2hex( random_bytes( 32 ) );
        rwc_site_cookie( 'liliadna_consent_csrf', $secret, time() + 180 * DAY_IN_SECONDS );
        $_COOKIE['liliadna_consent_csrf'] = $secret;
    }
    return $secret;
}
function rwc_site_form_token( $action ) {
    return hash_hmac( 'sha256', $action . '|' . rwc_site_csrf_secret(), wp_salt( 'nonce' ) );
}
function rwc_site_same_origin( $url ) {
    $home = wp_parse_url( home_url( '/' ) );
    $target = wp_parse_url( $url );
    if ( ! is_array( $target ) || ( isset( $target['user'] ) || isset( $target['pass'] ) ) ) { return false; }
    $home_port = $home['port'] ?? ( 'https' === $home['scheme'] ? 443 : 80 );
    $target_port = $target['port'] ?? ( ( $target['scheme'] ?? '' ) === 'https' ? 443 : 80 );
    return strtolower( $target['host'] ?? '' ) === strtolower( $home['host'] )
        && ( $target['scheme'] ?? '' ) === $home['scheme'] && $target_port === $home_port;
}
function rwc_site_verify_form( $action ) {
    $secret = isset( $_COOKIE['liliadna_consent_csrf'] ) ? wp_unslash( $_COOKIE['liliadna_consent_csrf'] ) : '';
    $token = isset( $_POST['liliadna_consent_token'] ) ? wp_unslash( $_POST['liliadna_consent_token'] ) : '';
    if ( ! is_string( $secret ) || ! preg_match( '/^[a-f0-9]{64}$/D', $secret ) || ! is_string( $token )
        || ! hash_equals( hash_hmac( 'sha256', $action . '|' . $secret, wp_salt( 'nonce' ) ), $token ) ) { return false; }
    foreach ( array( 'HTTP_ORIGIN', 'HTTP_REFERER' ) as $header ) {
        if ( ! empty( $_SERVER[ $header ] ) && ! rwc_site_same_origin( wp_unslash( $_SERVER[ $header ] ) ) ) { return false; }
    }
    return true;
}
function rwc_site_return_url( $url = '' ) {
    if ( ! is_string( $url ) || ! $url || ! rwc_site_same_origin( $url ) ) { return home_url( '/' ); }
    $path = wp_parse_url( $url, PHP_URL_PATH ) ?: '/';
    if ( 0 !== strpos( trailingslashit( $path ), rwc_site_path() ) ) { return home_url( '/' ); }
    return wp_validate_redirect( $url, home_url( '/' ) );
}
function rwc_site_current_url() {
    $home = wp_parse_url( home_url( '/' ) );
    $uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
    if ( ! is_string( $uri ) || '/' !== substr( $uri, 0, 1 ) || '//' === substr( $uri, 0, 2 ) ) { return home_url( '/' ); }
    return rwc_site_return_url( $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $uri );
}

// Only the public welcome screen is shared. A custom template must opt in and
// list its display dependencies, and use the two slots for its private fields.
function rwc_site_cached_banner( $skin ) {
    if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || is_user_logged_in() || is_customize_preview() || is_preview() ) { return false; }
    $context = apply_filters( 'read_with_care_banner_cache_context', READ_WITH_CARE_DIR . 'templates/site-banner.php' === $skin ? array() : null, $skin );
    if ( ! is_array( $context ) ) { return false; }
    $identity = array( READ_WITH_CARE_VERSION, $skin, filemtime( $skin ), $context, get_language_attributes(),
        get_bloginfo( 'name' ), get_bloginfo( 'charset' ), home_url( '/' ), plugins_url( '', READ_WITH_CARE_FILE ),
        Read_With_Care_Site::url( 'policy' ), Read_With_Care_Site::copy( 'banner' ) );
    $key = hash_hmac( 'sha256', serialize( $identity ), wp_salt( 'nonce' ) );
    $token_slot = 'rwc-token-' . $key;
    $return_slot = 'https://return.invalid/' . $key;
    $render = static function () use ( $skin, $token_slot, $return_slot ) {
        $rwc_banner_token = $token_slot;
        $rwc_banner_return = $return_slot;
        $liliadna_access_message = '';
        ob_start();
        require $skin;
        $body = ob_get_clean();
        return 1 === substr_count( $body, $token_slot ) && 1 === substr_count( $body, $return_slot ) ? $body : false;
    };
    // An internal reverse proxy may provide the same anonymous HTML as the
    // built-in transient. The outer HTTP response stays private in both cases.
    $html = apply_filters( 'read_with_care_cached_banner', null, $key, $render );
    if ( ! is_string( $html ) ) {
        $name = 'rwc_banner_' . $key;
        $html = get_transient( $name );
        if ( false === $html ) {
            $html = $render();
            if ( false === $html ) { return false; }
            set_transient( $name, $html, HOUR_IN_SECONDS );
        }
    }
    if ( ! is_string( $html ) || 1 !== substr_count( $html, $token_slot ) || 1 !== substr_count( $html, $return_slot ) ) { return false; }
    $return = Read_With_Care_Site::is_view( 'banner' ) ? home_url( '/' ) : remove_query_arg( 'liliadna_cookie_check', rwc_site_current_url() );
    echo strtr( $html, array( $token_slot => esc_attr( rwc_site_form_token( 'allow' ) ), $return_slot => esc_url( $return ) ) );
    return true;
}
function rwc_site_render( $message = '', $status = 200 ) {
    rwc_site_no_cache();
    status_header( $status );
    header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
    header_remove( 'Link' );
    header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
    rwc_site_csrf_secret();
    $liliadna_access_message = $message;
    $skin = apply_filters( 'read_with_care_site_banner_template', READ_WITH_CARE_DIR . 'templates/site-banner.php' );
    if ( 200 === $status && '' === $message && rwc_site_cached_banner( $skin ) ) { exit; }
    require $skin;
    exit;
}
function rwc_site_post() {
    if ( ! Read_With_Care_Site::enabled() || ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' || ! isset( $_POST['liliadna_consent_action'] ) ) { return; }
    $action = wp_unslash( $_POST['liliadna_consent_action'] );
    if ( ! in_array( $action, array( 'allow', 'withdraw' ), true ) || ! rwc_site_verify_form( $action ) ) {
        rwc_site_render( 'Не удалось проверить отправку формы. Обновите страницу и убедитесь, что cookie для сайта разрешены.', 403 );
    }
    $return = rwc_site_return_url( isset( $_POST['liliadna_consent_return'] ) ? wp_unslash( $_POST['liliadna_consent_return'] ) : '' );
    rwc_site_no_cache();
    if ( 'withdraw' === $action ) {
        $record = rwc_site_record();
        if ( $record && ! Read_With_Care_Feeds::revoke( $record ) ) {
            rwc_site_render( 'Не удалось сохранить отзыв разрешения. Повторите попытку.', 503 );
        }
        rwc_site_cookie( 'liliadna_access', '', time() - YEAR_IN_SECONDS );
        unset( $_COOKIE['liliadna_access'] );
        // Remove the old unsigned preferences cookie as well.
        setcookie( 'liliadna_consent', '', array( 'expires' => time() - YEAR_IN_SECONDS, 'path' => rwc_site_path(), 'secure' => is_ssl(), 'samesite' => 'Lax' ) );
        wp_safe_redirect( remove_query_arg( 'liliadna_cookie_check', $return ), 303 );
        exit;
    }
    if ( rwc_site_age_required() && ( $_POST['liliadna_consent_age'] ?? '' ) !== '1' ) {
        rwc_site_render( 'Для входа подтвердите, что вам исполнилось 18 лет.', 403 );
    }
    $now = time();
    $record = rwc_site_record() ?: array( 'version' => rwc_site_revision(), 'analytics' => true, 'ads' => true,
        'feed_id' => bin2hex( random_bytes( 16 ) ),
        'ageConfirmed' => ( $_POST['liliadna_consent_age'] ?? '' ) === '1', 'issued' => $now, 'expires' => $now + 180 * DAY_IN_SECONDS );
    $record = Read_With_Care_Feeds::with_identity( $record );
    rwc_site_cookie( 'liliadna_access', rwc_site_pack( $record ), $record['expires'] );
    wp_safe_redirect( add_query_arg( 'liliadna_cookie_check', '1', $return ), 303 );
    exit;
}
add_action( 'init', 'rwc_site_post', -100 );

function rwc_site_gate() {
    if ( ! Read_With_Care_Site::enabled() || is_admin() || is_robots() || is_favicon() || wp_doing_ajax() ) { return; }
    rwc_site_no_cache();
    if ( isset( $_GET[ Read_With_Care_Feeds::PARAM ] ) ) {
        header( 'Referrer-Policy: no-referrer' );
        header( 'X-Robots-Tag: noindex, nofollow' );
        if ( is_feed() && ! is_trackback() && ! is_preview() && ! is_embed()
            && in_array( Read_With_Care_Access::request_method(), array( 'GET', 'HEAD' ), true )
            && Read_With_Care_Feeds::valid( wp_unslash( $_GET[ Read_With_Care_Feeds::PARAM ] ) ) ) { return; }
        status_header( 403 );
        header( 'Content-Type: text/plain; charset=UTF-8' );
        echo 'Ссылка на ленту недействительна. Откройте сайт и скопируйте свою ссылку RSS.';
        exit;
    }
    if ( Read_With_Care_Site::is_view( 'policy' ) ) {
        // Render the public text by itself: no sidebar, counters, related posts or third-party embeds.
        rwc_site_csrf_secret();
        status_header( 200 );
        header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
        require READ_WITH_CARE_DIR . 'templates/site-policy.php';
        exit;
    }
    if ( Read_With_Care_Site::is_view( 'banner' ) ) { rwc_site_render(); }
    // Crawler exceptions skip only this entry screen. Per-post warnings and passwords still apply.
    if ( apply_filters( 'liliadna_fox_public_read_request', false ) ) { return; }
    $record = rwc_site_record();
    if ( $record ) {
        rwc_site_csrf_secret();
        if ( ! isset( $record['feed_id'] ) ) {
            $record = Read_With_Care_Feeds::with_identity( $record );
            rwc_site_cookie( 'liliadna_access', rwc_site_pack( $record ), $record['expires'] );
        }
        if ( isset( $_GET['liliadna_cookie_check'] ) ) {
            wp_safe_redirect( remove_query_arg( 'liliadna_cookie_check', rwc_site_current_url() ), 303 ); exit;
        }
        if ( ! is_feed() ) {
            Read_With_Care_Feeds::personalize_links( $record );
            return;
        }
        if ( in_array( Read_With_Care_Access::request_method(), array( 'GET', 'HEAD' ), true )
            && Read_With_Care_Feeds::valid( Read_With_Care_Feeds::token( $record ) ) ) { return; }
    }
    if ( is_feed() || is_trackback() ) {
        status_header( 403 ); header( 'Content-Type: text/plain; charset=UTF-8' );
        echo 'Для доступа подтвердите возраст и использование cookie на сайте: ' . esc_url_raw( home_url( '/' ) ); exit;
    }
    $message = isset( $_GET['liliadna_cookie_check'] ) ? 'Браузер не сохранил разрешение. Разрешите cookie для этого сайта и повторите вход.' : '';
    rwc_site_render( $message );
}
add_action( 'template_redirect', 'rwc_site_gate', -1000 );
function rwc_site_rest( $result, $server, $request ) {
    if ( ! Read_With_Care_Site::enabled() ) { return $result; }
    rwc_site_no_cache();
    if ( rwc_site_record() || current_user_can( 'edit_posts' ) ) { return $result; }
    // Telegram authenticates server-to-server requests with ThreadTandem's secret.
    $webhook = '/threadtandem/v1/webhook';
    $route = $request->get_route();
    $is_webhook = $route === $webhook || ( class_exists( 'ThreadTandem_Migration' )
        && ThreadTandem_Migration::owns_webhook( rest_url( ltrim( $route, '/' ) ), rest_url( ltrim( $webhook, '/' ) ) ) );
    if ( $is_webhook && $request->get_method() === 'POST'
        && class_exists( 'ThreadTandem_Webhook' ) && ThreadTandem_Webhook::authorize( $request ) === true ) { return $result; }
    return new WP_Error( 'liliadna_consent_required', 'Для доступа подтвердите использование cookie на сайте.', array( 'status' => 403 ) );
}
add_filter( 'rest_pre_dispatch', 'rwc_site_rest', -1000, 3 );
function rwc_site_ajax() {
    if ( wp_doing_ajax() && Read_With_Care_Site::enabled() && ! rwc_site_record() && ! current_user_can( 'edit_posts' ) ) {
        rwc_site_no_cache();
        wp_send_json_error( array( 'message' => 'Сначала подтвердите вход на сайте.' ), 403 );
    }
}
add_action( 'admin_init', 'rwc_site_ajax', -1000 );
function rwc_site_status() {
    if ( ! Read_With_Care_Site::enabled() || ! isset( $_GET['liliadna_consent_status'] ) ) { return; }
    rwc_site_no_cache();
    wp_send_json( array( 'accepted' => ! Read_With_Care_Site::enabled() || (bool) rwc_site_record() ) );
}
add_action( 'init', 'rwc_site_status', -90 );
function rwc_site_early_headers() {
    if ( Read_With_Care_Site::enabled() && ! is_admin() ) { rwc_site_no_cache(); }
}
add_action( 'send_headers', 'rwc_site_early_headers', -1000 );
function rwc_site_withdraw_markup( $block = false ) {
    if ( ! Read_With_Care_Site::enabled() || ! rwc_site_record() || is_admin() || is_feed() || wp_doing_ajax()
        || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) { return ''; }
    $classes = 'wp-block-button consent-withdraw-form';
    $wrapper = $block ? get_block_wrapper_attributes( array( 'class' => $classes ) ) : 'class="' . $classes . '"';
    do_action( 'read_with_care_withdraw_rendered' );
    ob_start();
    ?>
    <form <?php echo $wrapper; ?> method="post" action="<?php echo esc_url( home_url( '/' ) ); ?>" data-consent-withdraw>
        <input type="hidden" name="liliadna_consent_token" value="<?php echo esc_attr( rwc_site_form_token( 'withdraw' ) ); ?>">
        <input type="hidden" name="liliadna_consent_return" value="<?php echo esc_url( rwc_site_current_url() ); ?>">
        <button class="wp-block-button__link wp-element-button footer-consent" type="submit" name="liliadna_consent_action" value="withdraw">Отозвать согласие на cookie</button>
    </form>
    <?php
    return trim( ob_get_clean() );
}

function rwc_site_footer_form() {
    if ( ! did_action( 'read_with_care_withdraw_rendered' ) ) { echo rwc_site_withdraw_markup(); }
}

add_action( 'init', static function () {
    wp_register_script( 'read-with-care-withdraw-editor', plugins_url( 'blocks/withdraw/editor.js', READ_WITH_CARE_FILE ),
        array( 'wp-blocks', 'wp-block-editor', 'wp-element' ), READ_WITH_CARE_VERSION, true );
    register_block_type( READ_WITH_CARE_DIR . 'blocks/withdraw', array(
        'render_callback' => static function () { return rwc_site_withdraw_markup( true ); },
    ) );
    add_shortcode( 'read_with_care_withdraw', static function () { return rwc_site_withdraw_markup(); } );
} );

add_action( 'wp_footer', static function () {
    if ( ! current_theme_supports( 'read-with-care-withdraw' ) ) {
        if ( rwc_site_record() ) {
            echo '<p><a rel="alternate" type="application/rss+xml" href="' . esc_url( get_feed_link( 'rss2' ) ) . '">RSS</a></p>';
        }
        rwc_site_footer_form();
    }
} );
