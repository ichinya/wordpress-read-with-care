<?php
/** Exercise the on-wire cookie format issued through 0.1.6. */
function check_cookie_migration( $url, $before, $accepted, $fields, $secret, $post_id ) {
    $names = array( 'avela_browser' => 'read_with_care_browser', 'avela_age' => 'read_with_care_age', 'avela_grants' => 'read_with_care_grants' );
    check_read_with_care( isset( $before['cookies']['read_with_care_browser'] )
        && false === stripos( $before['headers'], 'Set-Cookie: avela_' ), 'Fresh visitors receive only the new browser cookie name' );
    $legacy = array();
    foreach ( $names as $old => $new ) {
        $legacy[ $old ] = $accepted['cookies'][ $new ];
    }
    $submitted = http_read_with_care( admin_url( 'admin-post.php' ), array( 'avela_browser' => $legacy['avela_browser'] ), $fields );
    check_read_with_care( 303 === $submitted['status'] && $legacy['avela_browser'] === $submitted['cookies']['read_with_care_browser']
        && ! isset( $submitted['cookies']['avela_browser'] ), 'A form opened before the rename can still be submitted' );

    $migrated = http_read_with_care( $url, $legacy );
    check_read_with_care( false !== strpos( $migrated['body'], $secret ), 'Existing consent works on the first request after the update' );
    foreach ( $names as $old => $new ) {
        check_read_with_care( ! isset( $migrated['cookies'][ $old ] ) && $legacy[ $old ] === $migrated['cookies'][ $new ],
            "Replaces $old with $new and preserves its value" );
        check_read_with_care( preg_match( '/^Set-Cookie: ' . $new . '=[^\r\n]*/mi', $migrated['headers'], $header )
            && false === stripos( $header[0], 'expires=' ) && false === stripos( $header[0], 'max-age=' ), "$new stays a session cookie" );
    }
    $next = http_read_with_care( $url, $migrated['cookies'] );
    check_read_with_care( false === stripos( $next['headers'], 'Set-Cookie: avela_' ) && false !== strpos( $next['body'], $secret ),
        'Subsequent visits use only the new names' );
    $reset = http_read_with_care( admin_url( 'admin-post.php' ), $legacy, reader_form_read_with_care( $migrated['body'], $post_id, 'reset' ) );
    check_read_with_care( 303 === $reset['status'] && ! isset( $reset['cookies']['avela_grants'] ) && ! isset( $reset['cookies']['read_with_care_grants'] )
        && false === strpos( http_read_with_care( $url, $reset['cookies'] )['body'], $secret ), 'Reset during migration removes the old grant too' );

    $mixed = $legacy + array( 'read_with_care_browser' => str_repeat( 'b', 48 ), 'read_with_care_grants' => Read_With_Care_Access::sign( array() ) );
    $precedence = http_read_with_care( $url, $mixed );
    check_read_with_care( $mixed['read_with_care_browser'] === $precedence['cookies']['read_with_care_browser']
        && false === strpos( $precedence['body'], $secret ), 'New cookie values take precedence over old confirmations' );
    $invalid = http_read_with_care( $url, array( 'avela_age' => 'invalid', 'avela_grants' => $legacy['avela_age'] ) );
    check_read_with_care( array() === array_intersect_key( $invalid['cookies'], array_flip( array( 'avela_age', 'avela_grants', 'read_with_care_age', 'read_with_care_grants' ) ) ),
        'Invalid or wrong-purpose legacy confirmations are discarded' );

    $settings = get_option( Read_With_Care_Storage::OPTION_SETTINGS );
    update_option( Read_With_Care_Storage::OPTION_SETTINGS, array_merge( $settings, array( 'hours' => 1 ) ) );
    try {
        $deadline = time() + 120;
        $entry = Read_With_Care_Access::decode( $legacy['avela_age'], 'age' );
        $entry['local']['expires_at'] = $deadline;
        $persistent = http_read_with_care( $url, array( 'avela_age' => Read_With_Care_Access::sign( $entry, 'age' ) ) );
        check_read_with_care( preg_match( '/^Set-Cookie: read_with_care_age=[^;]*;\s*expires=([^;]+)/mi', $persistent['headers'], $expiry )
            && $deadline === strtotime( $expiry[1] ), 'Migrated persistent evidence retains its original deadline' );
        $entry['local']['expires_at'] = time() - 1;
        $expired = http_read_with_care( $url, array( 'avela_age' => Read_With_Care_Access::sign( $entry, 'age' ) ) );
        check_read_with_care( ! isset( $expired['cookies']['avela_age'] ) && ! isset( $expired['cookies']['read_with_care_age'] ),
            'Expired legacy evidence is removed without renewal' );
    } finally {
        update_option( Read_With_Care_Storage::OPTION_SETTINGS, $settings );
    }
}
