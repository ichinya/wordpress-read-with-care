<?php
defined( 'ABSPATH' ) || exit;

/** Providers must return passed/failed/unknown, threshold, method, provider, checked_at, expires_at. */
interface Avela_Age_Provider {
    public function verify( $post_id, array $input );
}

/** Field names mapped to REST argument schemas, validated before verify() is called. */
interface Avela_Form_Provider extends Avela_Age_Provider {
    public function form_fields();
}

final class Avela_Local_Provider implements Avela_Form_Provider {
    public function form_fields() {
        return array();
    }

    public function verify( $post_id, array $input ) {
        return array( 'status' => 'passed', 'threshold' => 18, 'method' => 'self_declared',
            'provider' => 'local', 'checked_at' => time(), 'expires_at' => time() + Avela_Access::lifetime() );
    }
}

final class Avela_Access {
    const COOKIE = 'avela_grants';
    const AGE_COOKIE = 'avela_age';
    const CSRF = 'avela_browser';

    public static function hooks() {
        add_action( 'init', array( __CLASS__, 'browser_cookie' ), 1 );
        foreach ( array( 'admin_post_avela_confirm', 'admin_post_nopriv_avela_confirm',
            'admin_post_avela_reset', 'admin_post_nopriv_avela_reset' ) as $hook ) {
            add_action( $hook, array( __CLASS__, 'submit' ) );
        }
    }

    public static function restricted( $id ) {
        foreach ( (array) get_post_meta( $id, '_avela_warning', false ) as $value ) {
            if ( ! is_scalar( $value ) || ( '' !== (string) $value && '0' !== (string) $value ) ) {
                return true;
            }
        }
        return false;
    }

    public static function warning( $id ) {
        $template_id = absint( get_post_meta( $id, '_avela_warning', true ) );
        $post = $template_id > 0 ? get_post( $template_id ) : null;
        $valid = $post && 'avela_warning' === $post->post_type;
        // Archived/deleted templates always keep their posts gated.
        return array(
            'id' => $template_id,
            'heading' => $valid ? ( get_post_meta( $template_id, '_avela_heading', true ) ?: 'Материал для совершеннолетних' ) : 'Материал для совершеннолетних',
            'body' => $valid ? $post->post_content : 'Материал предназначен для совершеннолетних. Подтвердите, что вам исполнилось 18 лет.',
            'confirm' => $valid ? ( get_post_meta( $template_id, '_avela_confirm', true ) ?: 'Мне исполнилось 18 лет — читать' ) : 'Мне исполнилось 18 лет — читать',
            'exit_label' => $valid ? ( get_post_meta( $template_id, '_avela_exit_label', true ) ?: 'Вернуться на главную' ) : 'Вернуться на главную',
            'exit_url' => self::safe_exit( $valid ? get_post_meta( $template_id, '_avela_exit_url', true ) : '' ),
            'revision' => $valid ? (string) get_post_meta( $template_id, '_avela_revision', true ) : 'missing',
            'provider' => (string) apply_filters( 'avela_required_provider', 'local', $id ),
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
            if ( ! empty( $_SERVER[ $header ] ) && ! self::same_origin( self::server_string( $header ) ) ) {
                return false;
            }
        }
        return true;
    }

    /** Callers validate the exact method, URI, origin, address or agent they expect. */
    public static function server_string( $key ) {
        return isset( $_SERVER[ $key ] ) && is_string( $_SERVER[ $key ] )
            ? wp_unslash( $_SERVER[ $key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated according to the header's purpose.
    }

    public static function teaser( $id ) {
        // Plain text is deliberate: no shortcode, embed, image or unsafe automatic excerpt.
        $value = get_post_meta( $id, '_avela_teaser', true );
        return is_string( $value ) ? $value : '';
    }

    public static function lifetime() {
        $hours = (int) Avela::settings()['hours'];
        return $hours > 0 ? min( 720, $hours ) * HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS;
    }

    public static function key( $id ) {
        return 'warning' === Avela::settings()['scope']
            ? 'w' . absint( get_post_meta( $id, '_avela_warning', true ) ) : 'p' . absint( $id );
    }

    public static function fingerprint( $id, $current_warning = false ) {
        $warning = self::warning( $id );
        if ( ! $current_warning && ! Avela::settings()['repeat'] ) {
            $warning = array( 'id' => $warning['id'], 'provider' => $warning['provider'] );
        }
        return hash( 'sha256', wp_json_encode( array( $warning, Avela::settings(), get_option( 'avela_policy_epoch', '' ) ) ) );
    }

    public static function sign( array $payload, $purpose = 'grants' ) {
        $body = rtrim( strtr( base64_encode( wp_json_encode( $payload ) ), '+/', '-_' ), '=' );
        return $body . '.' . hash_hmac( 'sha256', $body, self::secret( $purpose ) );
    }

    private static function secret( $purpose ) {
        return wp_salt( 'auth' ) . '|avela-v2|' . get_current_blog_id() . '|' . home_url( '/' ) . '|' . $purpose;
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

    private static function cookie_value( $name ) {
        return isset( $_COOKIE[ $name ] ) && is_string( $_COOKIE[ $name ] )
            ? wp_unslash( $_COOKIE[ $name ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decode() verifies the signature or browser_id() validates the exact hex format.
    }

    private static function browser_id() {
        $value = self::cookie_value( self::CSRF );
        return preg_match( '/^[a-f0-9]{48}$/D', $value ) ? $value : '';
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
        if ( isset( $_GET['avela_preview'] ) && current_user_can( 'edit_post', $id )
            && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_avela_preview_nonce'] ?? '' ) ), 'avela_preview_' . $id ) ) {
            return 'after' === $_GET['avela_preview'];
        }
        $grants = self::decode( self::cookie_value( self::COOKIE ) );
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
        if ( ! is_admin() && '' === self::browser_id() ) {
            self::cookie( self::CSRF, bin2hex( random_bytes( 24 ) ) );
        }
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
            return new WP_Error( 'avela_age_unknown', 'Подтверждение не получено. Материал остаётся закрытым.' );
        }
        // A provider may return a full profile. Persist only the age decision, never its extra data.
        $result = array_intersect_key( $result, array_flip( array( 'status', 'threshold', 'method', 'provider', 'checked_at', 'expires_at' ) ) );
        $result['expires_at'] = min( $result['expires_at'], $now + self::lifetime() );
        $ages = self::decode( self::cookie_value( self::AGE_COOKIE ), 'age' );
        $ages[ $result['provider'] ] = $result;
        $ages = array_slice( $ages, -4, null, true );
        $age_cookie = self::sign( $ages, 'age' );
        if ( strlen( $age_cookie ) > 3800 || ! self::cookie( self::AGE_COOKIE, $age_cookie, Avela::settings()['hours'] ? $now + self::lifetime() : 0 ) ) {
            return false;
        }
        $grants = array_filter( self::decode( self::cookie_value( self::COOKIE ) ), function ( $g ) use ( $now ) {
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
            ? ( Avela::settings()['hours'] ? time() + self::lifetime() : 0 ) : time() - HOUR_IN_SECONDS );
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
        $ages = self::decode( self::cookie_value( self::AGE_COOKIE ), 'age' );
        $result = $ages[ $provider ] ?? null;
        return is_array( $result ) && self::valid_age_result( $result, $provider ) ? $result : null;
    }

    private static function provider_input( $provider ) {
        if ( ! $provider instanceof Avela_Form_Provider ) {
            // The 0.1.3 extension contract delegates field validation to the installed adapter.
            return wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- submit() checks the browser-bound token first.
        }
        $input = array();
        $fields = $provider->form_fields();
        if ( ! is_array( $fields ) ) {
            return new WP_Error( 'avela_invalid_field_schema' );
        }
        foreach ( $fields as $name => $schema ) {
            if ( ! is_string( $name ) || ! is_array( $schema ) || empty( $schema['type'] ) ) {
                return new WP_Error( 'avela_invalid_field_schema' );
            }
            if ( ! isset( $_POST[ $name ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- submit() has verified the signed form.
                if ( true === ( $schema['required'] ?? false ) ) {
                    return new WP_Error( 'avela_missing_field' );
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
        Avela_Public::private_headers();
        // These three values identify and authenticate the public form before any mutation.
        // phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $post_id = is_string( $_POST['post_id'] ?? null ) ? wp_unslash( $_POST['post_id'] ) : '';
        $requested = is_string( $_POST['action'] ?? null ) ? wp_unslash( $_POST['action'] ) : '';
        $token = is_string( $_POST['avela_token'] ?? null ) ? wp_unslash( $_POST['avela_token'] ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $id = absint( $post_id );
        $actions = array( 'avela_confirm' => 'confirm', 'avela_reset' => 'reset' );
        $action = $actions[ $requested ] ?? '';
        if ( 'POST' !== self::server_string( 'REQUEST_METHOD' ) || ! $id || (string) $id !== $post_id || '' === $action
            || ! self::request_origin_allowed() || ! self::restricted( $id ) || ! is_post_publicly_viewable( $id )
            || ! self::valid_token( $id, $action, $token ) ) {
            wp_die( 'Форма устарела. Вернитесь к статье и обновите страницу.', 'Read With Care', array( 'response' => 403 ) );
        }
        if ( 'reset' === $action ) {
            $grants = self::decode( self::cookie_value( self::COOKIE ) );
            unset( $grants[ self::key( $id ) ] );
            if ( ! self::write_grants( $grants ) ) {
                wp_die( 'Не удалось сбросить подтверждение. Повторите попытку.', 'Read With Care', array( 'response' => 503 ) );
            }
        } else {
            $providers = apply_filters( 'avela_providers', array( 'local' => new Avela_Local_Provider() ) );
            $required = self::warning( $id )['provider'];
            $provider = is_array( $providers ) ? ( $providers[ $required ] ?? null ) : null;
            $result = self::age_result( $required );
            if ( null === $result && ! $provider instanceof Avela_Age_Provider ) {
                wp_die( 'Способ подтверждения сейчас недоступен. Материал остаётся закрытым.', 'Read With Care', array( 'response' => 503 ) );
            }
            if ( null === $result ) {
                try {
                    $input = self::provider_input( $provider );
                    $result = is_wp_error( $input ) ? null : $provider->verify( $id, $input );
                } catch ( Throwable $error ) {
                    wp_die( 'Сервис подтверждения сейчас недоступен. Материал остаётся закрытым.', 'Read With Care', array( 'response' => 503 ) );
                }
            }
            $saved = is_array( $result ) ? self::grant( $id, $result )
                : new WP_Error( 'avela_age_unknown', 'Сервис не вернул подтверждение. Материал остаётся закрытым.' );
            if ( is_wp_error( $saved ) ) {
                wp_die( esc_html( $saved->get_error_message() ), 'Read With Care', array( 'response' => 403 ) );
            }
            if ( ! $saved ) {
                wp_die( 'Подтверждение не сохранено. Разрешите cookie и повторите попытку.', 'Read With Care', array( 'response' => 403 ) );
            }
        }
        wp_safe_redirect( get_permalink( $id ), 303 );
        exit;
    }
}
