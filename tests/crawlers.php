<?php
require __DIR__ . '/bootstrap.php';
require_once ABSPATH . 'wp-admin/includes/template.php';

$option = Read_With_Care_Storage::OPTION_SETTINGS;
try {
    update_option( $option, array( 'search_bots' => 0 ) );
    $initial = Read_With_Care::settings();
    check_read_with_care( ! $initial['search_bots'] && $initial['bot_list'] === Read_With_Care_Indexing::default_bot_list(), 'Existing disabled setting receives editable defaults' );
    $agent = 'Mozilla/5.0 (compatible; Google-InspectionTool/1.0;)';
    check_read_with_care( array( 'googlebot.com' ) === Read_With_Care_Indexing::crawler_domains( $agent, $initial['bot_list'] ), 'Google Inspection Tool requires verified Google DNS by default' );

    $edited = "Googlebot*\nExampleBot* | crawler.example.org";
    $settings = Read_With_Care_Admin::sanitize_settings( array( 'search_bots' => 1, 'bot_list' => $edited ) );
    update_option( $option, $settings );
    check_read_with_care( ! Read_With_Care_Indexing::crawler_domains( $agent, $settings['bot_list'] ), 'Removing a default crawler removes its matching rule' );
    check_read_with_care( array( 'googlebot.com' ) === Read_With_Care_Indexing::crawler_domains( 'Googlebot-Image/1.0', $edited ), 'Name mask matches a Googlebot variant' );
    check_read_with_care( array( 'crawler.example.org' ) === Read_With_Care_Indexing::crawler_domains( 'exampleBOT-News/1.0', $edited ), 'Custom rule matches case-insensitively and specifies its own operator domain' );
    check_read_with_care( ! Read_With_Care_Indexing::crawler_domains( 'OtherExampleBot/1.0', $edited ), 'Mask matches the whole product name' );
    $disabled = Read_With_Care_Admin::sanitize_settings( array() );
    update_option( $option, $disabled );
    $enabled = Read_With_Care_Admin::sanitize_settings( array( 'search_bots' => 1 ) );
    check_read_with_care( ! $disabled['search_bots'] && $enabled['search_bots'] && $enabled['bot_list'] === $edited, 'Turning access off and on preserves the edited list' );
    $invalid = Read_With_Care_Admin::sanitize_settings( array( 'search_bots' => 1, 'bot_list' => 'UnlistedBot' ) );
    check_read_with_care( $invalid === $disabled && get_settings_errors( $option ), 'Invalid custom rule retains previously saved settings' );
    check_read_with_care( is_wp_error( Read_With_Care_Indexing::parse_bot_list( "bingbot\nUnknownBot | invalid" ) ), 'Invalid DNS suffix is rejected' );
    $empty = Read_With_Care_Admin::sanitize_settings( array( 'search_bots' => 1, 'bot_list' => '' ) );
    update_option( $option, $empty );
    check_read_with_care( '' === Read_With_Care::settings()['bot_list'] && ! Read_With_Care_Indexing::crawler_domains( $agent, '' ), 'An explicitly empty list remains empty' );
    $epoch = get_option( Read_With_Care_Storage::OPTION_POLICY_EPOCH );
    $reset = Read_With_Care_Admin::sanitize_settings( array_merge( $empty, array( 'bot_list_mode' => 'default', 'bot_list' => 'ignored-invalid-rule' ) ) );
    update_option( $option, $reset );
    check_read_with_care( ! array_key_exists( 'bot_list', get_option( $option ) ) && 'default' === Read_With_Care::settings()['bot_list_mode'] && $initial['bot_list'] === Read_With_Care::settings()['bot_list'], 'Reset discards the override and loads the bundled list' );
    check_read_with_care( $epoch === get_option( Read_With_Care_Storage::OPTION_POLICY_EPOCH ), 'Resetting just the list preserves reader confirmations' );
    $legacy = "Googlebot*\nGoogle-InspectionTool\nYandexBot\nYandexImages\nYandexVideo\nYandexMobileBot\nYandexAccessibilityBot\nYandexRenderResourcesBot\nYandexWebmaster\nYandexPagechecker\nYandexDirect\nYandexDirectDyn\nYandexPartner\nYandexMetrika\nYaDirectFetcher\nbingbot";
    foreach ( array( $legacy => 'default', $edited => 'custom', '' => 'custom' ) as $legacy_list => $mode ) {
        update_option( $option, array( 'bot_list' => $legacy_list ) );
        $effective = Read_With_Care::settings();
        check_read_with_care( $mode === $effective['bot_list_mode'] && ( 'default' === $mode ? $initial['bot_list'] : $legacy_list ) === $effective['bot_list'], 'Recognize legacy ' . $mode . ' crawler settings' );
        $old_policy = $effective;
        unset( $old_policy['bot_list_mode'] );
        $old_policy['bot_list'] = $legacy_list;
        $old_fingerprint = hash( 'sha256', wp_json_encode( array( Read_With_Care_Access::warning( 0, false ), $old_policy, get_option( Read_With_Care_Storage::OPTION_POLICY_EPOCH, '' ) ) ) );
        update_option( $option, Read_With_Care_Admin::sanitize_settings( array_merge( $effective, array( 'bot_list_mode' => 'default' ) ) ) );
        check_read_with_care( $old_fingerprint === Read_With_Care_Access::fingerprint( 0, true ), 'Reset preserves the pre-upgrade confirmation fingerprint' );
    }

    $saved_server = $_SERVER;
    $_SERVER['REMOTE_ADDR'] = '198.51.100.10';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = '5.255.253.1, 203.0.113.5';
    check_read_with_care( '198.51.100.10' === Read_With_Care_Indexing::client_ip(), 'Direct public TCP peer ignores X-Forwarded-For spoofing' );
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = '5.255.253.1, 198.51.100.20, 127.0.0.1';
    check_read_with_care( '198.51.100.20' === Read_With_Care_Indexing::client_ip(), 'Loopback proxy resolves rightmost external client IP from X-Forwarded-For' );
    unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
    $_SERVER['HTTP_X_REAL_IP'] = '198.51.100.30';
    check_read_with_care( '198.51.100.30' === Read_With_Care_Indexing::client_ip(), 'Loopback proxy falls back to public X-Real-IP when X-Forwarded-For is absent' );
    $_SERVER['HTTP_X_REAL_IP'] = '10.0.0.5';
    check_read_with_care( false === Read_With_Care_Indexing::client_ip(), 'Loopback proxy rejects private forwarded client IPs' );

    check_read_with_care( Read_With_Care_Indexing::social_bot( 'TelegramBot (like TwitterBot)' ), 'TelegramBot is recognized as a social preview bot' );
    check_read_with_care( Read_With_Care_Indexing::social_bot( 'Mozilla/5.0 (compatible; vkShare; +http://vk.com/dev/Share)' ), 'vkShare is recognized as a social preview bot' );
    check_read_with_care( ! Read_With_Care_Indexing::social_bot( 'Mozilla/5.0 Chrome/120.0.0.0' ), 'Ordinary browser User-Agent is not a social preview bot' );

    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_USER_AGENT'] = 'TelegramBot (like TwitterBot)';
    update_option( $option, array( 'search_bots' => 1, 'social_bots' => 1 ) );
    check_read_with_care( true === Read_With_Care_Indexing::allow_public_read( false ), 'Enabled social preview bot bypasses the site entry gate' );
    update_option( $option, array( 'search_bots' => 1, 'social_bots' => 0 ) );
    check_read_with_care( false === Read_With_Care_Indexing::allow_public_read( false ), 'Disabled social preview setting keeps the site entry gate active' );
    $_SERVER = $saved_server;

    echo "SUCCESS: $checks crawler settings checks\n";
} finally {
    null === $old_settings ? delete_option( $option ) : update_option( $option, $old_settings );
    null === $old_epoch ? delete_option( Read_With_Care_Storage::OPTION_POLICY_EPOCH ) : update_option( Read_With_Care_Storage::OPTION_POLICY_EPOCH, $old_epoch );
}
