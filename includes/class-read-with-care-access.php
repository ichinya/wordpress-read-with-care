<?php
defined( 'ABSPATH' ) || exit;

/** Providers must return passed/failed/unknown, threshold, method, provider, checked_at, expires_at. */
interface Read_With_Care_Age_Provider {
    public function verify( $post_id, array $input );
}

/** Field names mapped to REST argument schemas, validated before verify() is called. */
interface Read_With_Care_Form_Provider extends Read_With_Care_Age_Provider {
    public function form_fields();
}

final class Read_With_Care_Local_Provider implements Read_With_Care_Form_Provider {
    public function form_fields() {
        return array();
    }

    public function verify( $post_id, array $input ) {
        return array( 'status' => 'passed', 'threshold' => 18, 'method' => 'self_declared',
            'provider' => 'local', 'checked_at' => time(), 'expires_at' => time() + Read_With_Care_Access::lifetime() );
    }
}

final class Read_With_Care_Access {
    const COOKIE = Read_With_Care_Storage::COOKIE;
    const AGE_COOKIE = Read_With_Care_Storage::AGE_COOKIE;
    const CSRF = Read_With_Care_Storage::CSRF;

    public static function hooks() {
        add_action( 'template_redirect', array( __CLASS__, 'browser_cookie' ), -99 );
        foreach ( array( 'admin_post_read_with_care_confirm', 'admin_post_nopriv_read_with_care_confirm',
            'admin_post_read_with_care_reset', 'admin_post_nopriv_read_with_care_reset' ) as $hook ) {
            add_action( $hook, array( __CLASS__, 'submit' ) );
        }
    }

    public static function restricted( $id ) {
        foreach ( (array) get_post_meta( $id, Read_With_Care_Storage::META_WARNING, false ) as $value ) {
            if ( ! is_scalar( $value ) || ( '' !== (string) $value && '0' !== (string) $value ) ) {
                return true;
            }
        }
        return false;
    }

    public static function warning( $id, $translate = true ) {
        $template_id = absint( get_post_meta( $id, Read_With_Care_Storage::META_WARNING, true ) );
        $post = $template_id > 0 ? get_post( $template_id ) : null;
        $valid = $post && Read_With_Care_Storage::POST_TYPE === $post->post_type;
        // The signature uses the original stored values, independent of the reader's locale.
        $defaults = $translate ? array(
            'heading' => __( 'For adult readers', 'read-with-care-content-warnings' ),
            'body' => __( 'This material is intended for adults. Confirm that you are at least 18 years old.', 'read-with-care-content-warnings' ),
            'confirm' => __( 'I am 18 or older — continue reading', 'read-with-care-content-warnings' ),
            'exit_label' => __( 'Return to the home page', 'read-with-care-content-warnings' ),
        ) : array(
            'heading' => 'For adult readers',
            'body' => 'This material is intended for adults. Confirm that you are at least 18 years old.',
            'confirm' => 'I am 18 or older — continue reading',
            'exit_label' => 'Return to the home page',
        );
        $heading = $valid ? get_post_meta( $template_id, Read_With_Care_Storage::META_HEADING, true ) : '';
        $body = $valid ? $post->post_content : $defaults['body'];
        if ( $translate && $valid ) {
            $heading = Read_With_Care::preset_text( $template_id, 'heading', $heading );
            $body = Read_With_Care::preset_text( $template_id, 'body', $body );
        }
        return array(
            'id' => $template_id,
            'heading' => $heading ?: $defaults['heading'],
            'body' => $body,
            'confirm' => ( $valid ? get_post_meta( $template_id, Read_With_Care_Storage::META_CONFIRM, true ) : '' ) ?: $defaults['confirm'],
            'exit_label' => ( $valid ? get_post_meta( $template_id, Read_With_Care_Storage::META_EXIT_LABEL, true ) : '' ) ?: $defaults['exit_label'],
            'exit_url' => self::safe_exit( $valid ? get_post_meta( $template_id, Read_With_Care_Storage::META_EXIT_URL, true ) : '' ),
            'revision' => $valid ? (string) get_post_meta( $template_id, Read_With_Care_Storage::META_REVISION, true ) : 'missing',
            'provider' => (string) apply_filters( 'read_with_care_required_provider', 'local', $id ),
        );
    }

    public static function safe_exit( $url ) {
        return self::same_origin( $url ) ? esc_url_raw( $url ) : home_url( '/' );
    }

    public static function same_origin( $url ) {
        if ( ! is_string( $url ) ) {
            return false;
        }
        $home = wp_parse_url( home_url( '/' ) );
        $parts = wp_parse_url( $url );
        return is_array( $parts ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] )
            && strtolower( $parts['host'] ?? '' ) === strtolower( $home['host'] )
            && ( $parts['scheme'] ?? '' ) === $home['scheme']
            && ( $parts['port'] ?? ( 'https' === $parts['scheme'] ? 443 : 80 ) ) === ( $home['port'] ?? ( 'https' === $home['scheme'] ? 443 : 80 ) );
    }

    public static function request_origin_allowed() {
        foreach ( array( 'HTTP_ORIGIN', 'HTTP_REFERER' ) as $header ) {
            if ( ! isset( $_SERVER[ $header ] ) || '' === $_SERVER[ $header ] ) {
                continue;
            }
            $origin = filter_var( wp_unslash( $_SERVER[ $header ] ), FILTER_VALIDATE_URL );
            if ( false === $origin || ! self::same_origin( $origin ) ) {
                return false;
            }
        }
        return true;
    }

    public static function request_method() {
        return filter_var( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ), FILTER_VALIDATE_REGEXP,
            array( 'options' => array( 'regexp' => '/^(?:GET|HEAD|POST)$/D' ) ) );
    }

    public static function teaser( $id ) {
        // Plain text is deliberate: no shortcode, embed, image or unsafe automatic excerpt.
        $value = get_post_meta( $id, Read_With_Care_Storage::META_TEASER, true );
        return is_string( $value ) ? $value : '';
    }

    public static function lifetime() {
        $hours = (int) Read_With_Care::settings()['hours'];
        return $hours > 0 ? min( 720, $hours ) * HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS;
    }

    public static function key( $id ) {
        return 'warning' === Read_With_Care::settings()['scope']
            ? 'w' . absint( get_post_meta( $id, Read_With_Care_Storage::META_WARNING, true ) ) : 'p' . absint( $id );
    }

    public static function fingerprint( $id, $current_warning = false ) {
        $warning = self::warning( $id, false );
        if ( ! $current_warning && ! Read_With_Care::settings()['repeat'] ) {
            $warning = array( 'id' => $warning['id'], 'provider' => $warning['provider'] );
        }
        $policy = Read_With_Care::settings();
        unset( $policy['bot_list_mode'] );
        // Existing signatures included the then-current crawler list. Preserve
        // that input across list edits without binding grants to new crawler rules.
        $policy['bot_list'] = self::grant_bot_list();
        return hash( 'sha256', wp_json_encode( array( $warning, $policy, get_option( Read_With_Care_Storage::OPTION_POLICY_EPOCH, '' ) ) ) );
    }

    public static function grant_bot_list() {
        $stored = (array) get_option( Read_With_Care_Storage::OPTION_SETTINGS, array() );
        if ( ! isset( $stored['bot_list_mode'] ) && isset( $stored['bot_list'] ) ) {
            return $stored['bot_list'];
        }
        return $stored['legacy_grant_bot_list'] ?? Read_With_Care_Indexing::LEGACY_BOT_LIST;
    }

    public static function sign( array $payload, $purpose = 'grants' ) {
        $body = rtrim( strtr( base64_encode( wp_json_encode( $payload ) ), '+/', '-_' ), '=' );
        return $body . '.' . hash_hmac( 'sha256', $body, self::secret( $purpose ) );
    }

    private static function secret( $purpose ) {
        return wp_salt( 'auth' ) . Read_With_Care_Storage::SIGNING_NAMESPACE . get_current_blog_id() . '|' . home_url( '/' ) . '|' . $purpose;
    }

    public static function decode( $cookie, $purpose = 'grants' ) {
        if ( ! is_string( $cookie ) || strlen( $cookie ) > 3800 ) {
            return array();
        }
        $parts = explode( '.', $cookie );
        if ( 2 !== count( $parts ) || ! hash_equals( hash_hmac( 'sha256', $parts[0], self::secret( $purpose ) ), $parts[1] ) ) {
            return array();
        }
        $json = base64_decode( strtr( $parts[0], '-_', '+/' ), true );
        $data = false === $json ? null : json_decode( $json, true );
        return is_array( $data ) ? $data : array();
    }

    private static function signed_cookie( $purpose ) {
        $name = 'age' === $purpose ? self::AGE_COOKIE : self::COOKIE;
        $value = filter_var( wp_unslash( $_COOKIE[ $name ] ?? '' ), FILTER_VALIDATE_REGEXP,
            array( 'options' => array( 'regexp' => '/^[A-Za-z0-9_-]{1,3735}\.[a-f0-9]{64}$/D' ) ) );
        return self::decode( $value, $purpose );
    }

    private static function browser_id() {
        return (string) filter_var( wp_unslash( $_COOKIE[ self::CSRF ] ?? '' ), FILTER_VALIDATE_REGEXP,
            array( 'options' => array( 'regexp' => '/^[a-f0-9]{48}$/D' ) ) );
    }

    public static function editing( $id ) {
        return current_user_can( 'edit_post', $id ) && ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) );
    }

    public static function allowed( $id ) {
        if ( ! self::restricted( $id ) ) {
            return true;
        }
        // Feeds and embeds are always public, even for an accepted visitor.
        if ( is_feed() || is_embed() ) {
            return false;
        }
        if ( isset( $_GET['read_with_care_preview'] ) && current_user_can( 'edit_post', $id )
            && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_read_with_care_preview_nonce'] ?? '' ) ), 'read_with_care_preview_' . $id ) ) {
            return 'after' === $_GET['read_with_care_preview'];
        }
        $grants = self::signed_cookie( 'grants' );
        $grant = $grants[ self::key( $id ) ] ?? array();
        $provider = self::warning( $id )['provider'];
        return is_array( $grant ) && isset( $grant['v'], $grant['exp'], $grant['method'], $grant['provider'] )
            && is_string( $grant['v'] ) && hash_equals( self::fingerprint( $id ), $grant['v'] )
            && is_int( $grant['exp'] ) && $grant['exp'] > time() && is_string( $grant['method'] )
            && $grant['provider'] === $provider && null !== self::age_result( $provider );
    }

    public static function cookie( $name, $value, $expires = 0 ) {
        if ( headers_sent() ) {
            return false;
        }
        $result = setcookie( $name, $value, array( 'expires' => $expires, 'path' => '/',
            'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
        if ( $result ) {
            if ( $expires > 0 && $expires < time() ) {
                unset( $_COOKIE[ $name ] );
            } else {
                $_COOKIE[ $name ] = $value;
            }
        }
        return $result;
    }

    public static function browser_cookie() {
        if ( ! is_singular() || is_feed() || is_embed() || is_trackback() || ! in_array( self::request_method(), array( 'GET', 'POST' ), true ) ) { return; }
        $id = get_queried_object_id();
        if ( ! self::restricted( $id ) || post_password_required( $id ) ) { return; }
        if ( apply_filters( 'liliadna_fox_public_read_request', false ) ) { return; }
        if ( Read_With_Care_Site::bisclet_manages_cookies() && ! Bisclet_Entry::has_choice() ) {
            Read_With_Care_Bisclet::screen( false, Read_With_Care_Bisclet::article() );
        }
        if ( '' === self::browser_id() ) { self::cookie( self::CSRF, bin2hex( random_bytes( 24 ) ) ); }
    }

    public static function token( $id, $action, $expires = null ) {
        $expires = $expires ?? time() + 2 * HOUR_IN_SECONDS;
        $browser = self::browser_id();
        if ( '' === $browser ) {
            return '';
        }
        return $expires . ':' . hash_hmac( 'sha256', $id . '|' . $action . '|' . $expires . '|'
            . $browser . '|' . self::fingerprint( $id, true ), self::secret( 'form' ) );
    }

    public static function valid_token( $id, $action, $token ) {
        if ( ! is_string( $token ) || strlen( $token ) > 100 ) {
            return false;
        }
        $parts = explode( ':', $token );
        return 2 === count( $parts ) && ctype_digit( $parts[0] )
            && (int) $parts[0] > time() && (int) $parts[0] <= time() + 2 * HOUR_IN_SECONDS
            && hash_equals( self::token( $id, $action, (int) $parts[0] ), $token );
    }

    public static function grant( $id, array $result ) {
        $now = time();
        if ( ! self::valid_age_result( $result, self::warning( $id )['provider'] ) ) {
            return new WP_Error( 'read_with_care_age_unknown', __( 'Confirmation was not received. The material remains hidden.', 'read-with-care-content-warnings' ) );
        }
        // A provider may return a full profile. Persist only the age decision, never its extra data.
        $result = array_intersect_key( $result, array_flip( array( 'status', 'threshold', 'method', 'provider', 'checked_at', 'expires_at' ) ) );
        $result['expires_at'] = min( $result['expires_at'], $now + self::lifetime() );
        $ages = self::signed_cookie( 'age' );
        $ages[ $result['provider'] ] = $result;
        $ages = array_slice( $ages, -4, null, true );
        $age_cookie = self::sign( $ages, 'age' );
        if ( strlen( $age_cookie ) > 3800 || ! self::cookie( self::AGE_COOKIE, $age_cookie, Read_With_Care::settings()['hours'] ? $now + self::lifetime() : 0 ) ) {
            return false;
        }
        $grants = array_filter( self::signed_cookie( 'grants' ), function ( $g ) use ( $now ) {
            return is_array( $g ) && ( $g['exp'] ?? 0 ) > $now;
        } );
        unset( $grants[ self::key( $id ) ] );
        $grants = array_slice( $grants, -11, null, true );
        $grants[ self::key( $id ) ] = array( 'v' => self::fingerprint( $id ),
            'exp' => min( $result['expires_at'], $now + self::lifetime() ),
            'method' => $result['method'], 'provider' => $result['provider'], 'checked_at' => $result['checked_at'] );
        return self::write_grants( $grants );
    }

    private static function write_grants( array $grants ) {
        while ( count( $grants ) > 1 && strlen( self::sign( $grants ) ) > 3800 ) {
            array_shift( $grants );
        }
        $cookie = self::sign( $grants );
        if ( strlen( $cookie ) > 3800 ) {
            return false;
        }
        return self::cookie( self::COOKIE, $grants ? $cookie : '', $grants
            ? ( Read_With_Care::settings()['hours'] ? time() + self::lifetime() : 0 ) : time() - HOUR_IN_SECONDS );
    }

    public static function valid_age_result( array $result, $provider ) {
        $now = time();
        return 'passed' === ( $result['status'] ?? '' ) && isset( $result['threshold'], $result['method'], $result['provider'], $result['checked_at'], $result['expires_at'] )
            && is_int( $result['threshold'] ) && $result['threshold'] >= 18
            && is_string( $result['method'] ) && 1 === preg_match( '/^[a-z][a-z0-9_]{0,63}$/D', $result['method'] )
            && is_string( $result['provider'] ) && 1 === preg_match( '/^[a-z][a-z0-9_]{0,63}$/D', $result['provider'] ) && $result['provider'] === $provider
            && is_int( $result['checked_at'] ) && $result['checked_at'] > 0 && $result['checked_at'] <= $now
            && is_int( $result['expires_at'] ) && $result['expires_at'] > $now;
    }

    public static function age_result( $provider ) {
        $ages = self::signed_cookie( 'age' );
        $result = $ages[ $provider ] ?? null;
        return is_array( $result ) && self::valid_age_result( $result, $provider ) ? $result : null;
    }

    private static function provider_input( $provider ) {
        if ( ! $provider instanceof Read_With_Care_Form_Provider ) {
            // A provider must declare its fields to receive any submitted values.
            return array();
        }
        $input = array();
        $fields = $provider->form_fields();
        if ( ! is_array( $fields ) ) {
            return new WP_Error( 'read_with_care_invalid_field_schema' );
        }
        foreach ( $fields as $name => $schema ) {
            if ( ! is_string( $name ) || ! is_array( $schema ) || empty( $schema['type'] ) ) {
                return new WP_Error( 'read_with_care_invalid_field_schema' );
            }
            if ( ! isset( $_POST[ $name ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- submit() has verified the signed form.
                if ( true === ( $schema['required'] ?? false ) ) {
                    return new WP_Error( 'read_with_care_missing_field' );
                }
                continue;
            }
            $value = wp_unslash( $_POST[ $name ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated against the provider schema below.
            $valid = rest_validate_value_from_schema( $value, $schema, $name );
            if ( is_wp_error( $valid ) ) {
                return $valid;
            }
            $input[ $name ] = rest_sanitize_value_from_schema( $value, $schema, $name );
            if ( is_wp_error( $input[ $name ] ) ) {
                return $input[ $name ];
            }
        }
        return $input;
    }

    public static function submit() {
        Read_With_Care_Public::private_headers();
        $post_id = filter_var( wp_unslash( $_POST['post_id'] ?? '' ), FILTER_VALIDATE_REGEXP,
            array( 'options' => array( 'regexp' => '/^[1-9][0-9]*$/D' ) ) );
        $requested = filter_var( wp_unslash( $_POST['action'] ?? '' ), FILTER_VALIDATE_REGEXP,
            array( 'options' => array( 'regexp' => '/^[a-z_]+$/D' ) ) );
        $token = filter_var( wp_unslash( $_POST['read_with_care_token'] ?? '' ), FILTER_VALIDATE_REGEXP,
            array( 'options' => array( 'regexp' => '/^[0-9]{1,19}:[a-f0-9]{64}$/D' ) ) );
        $id = absint( $post_id );
        $actions = array( 'read_with_care_confirm' => 'confirm', 'read_with_care_reset' => 'reset' );
        $action = $actions[ $requested ] ?? '';
        if ( ( Read_With_Care_Site::bisclet_manages_cookies() && ! Bisclet_Entry::has_choice() )
            || 'POST' !== self::request_method() || ! $id || (string) $id !== $post_id || '' === $action
            || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['read_with_care_nonce'] ?? '' ) ), 'read_with_care_reader_' . $action . '_' . $id )
            || ! self::request_origin_allowed() || ! self::restricted( $id ) || ! is_post_publicly_viewable( $id )
            || ! self::valid_token( $id, $action, $token ) ) {
            wp_die( __( 'This form has expired. Return to the article and refresh the page.', 'read-with-care-content-warnings' ), 'Read With Care', array( 'response' => 403 ) );
        }
        if ( 'reset' === $action ) {
            $grants = self::signed_cookie( 'grants' );
            unset( $grants[ self::key( $id ) ] );
            if ( ! self::write_grants( $grants ) ) {
                wp_die( __( 'Could not reset your confirmation. Please try again.', 'read-with-care-content-warnings' ), 'Read With Care', array( 'response' => 503 ) );
            }
        } else {
            self::confirm_article( $id );
        }
        wp_safe_redirect( get_permalink( $id ), 303 );
        exit;
    }

    /** Both the standalone and combined forms validate the request before reaching this point. */
    public static function confirm_article( $id ) {
        $providers = apply_filters( 'read_with_care_providers', array( 'local' => new Read_With_Care_Local_Provider() ) );
        $required = self::warning( $id )['provider'];
        $provider = is_array( $providers ) ? ( $providers[ $required ] ?? null ) : null;
        $result = self::age_result( $required );
        if ( null === $result && ! $provider instanceof Read_With_Care_Age_Provider ) {
            wp_die( __( 'This confirmation method is currently unavailable. The material remains hidden.', 'read-with-care-content-warnings' ), 'Read With Care', array( 'response' => 503 ) );
        }
        if ( null === $result ) {
            try {
                $input = self::provider_input( $provider );
                $result = is_wp_error( $input ) ? null : $provider->verify( $id, $input );
            } catch ( Throwable $error ) {
                wp_die( __( 'The verification service is currently unavailable. The material remains hidden.', 'read-with-care-content-warnings' ), 'Read With Care', array( 'response' => 503 ) );
            }
        }
        $saved = is_array( $result ) ? self::grant( $id, $result )
            : new WP_Error( 'read_with_care_age_unknown', __( 'The service did not confirm your age. The material remains hidden.', 'read-with-care-content-warnings' ) );
        if ( is_wp_error( $saved ) ) {
            wp_die( esc_html( $saved->get_error_message() ), 'Read With Care', array( 'response' => 403 ) );
        }
        if ( ! $saved ) {
            wp_die( __( 'Could not save your confirmation. Allow cookies and try again.', 'read-with-care-content-warnings' ), 'Read With Care', array( 'response' => 403 ) );
        }
    }
}
