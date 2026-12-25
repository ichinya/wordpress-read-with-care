<?php
defined( 'ABSPATH' ) || exit;

/** One server-rendered form for this page's outstanding reader and cookie decisions. */
final class Read_With_Care_Bisclet {
    public static function article() {
        $id = is_singular() ? get_queried_object_id() : 0;
        return $id && ! post_password_required( $id ) && Read_With_Care_Public::locked( $id ) ? $id : 0;
    }

    public static function screen( $site, $id, $settings = false ) {
        $cookies = Read_With_Care_Site::bisclet_manages_cookies() && ( $settings || ! Bisclet_Entry::has_choice() );
        $revision = $cookies ? Bisclet::revision( Bisclet::conditions() ) : '';
        $warning = $id ? Read_With_Care_Access::warning( $id ) : null;
        $event = isset( $_POST['rwc_choice_event'] ) && is_string( $_POST['rwc_choice_event'] ) ? sanitize_text_field( wp_unslash( $_POST['rwc_choice_event'] ) ) : '';
        $consent = isset( $_POST['rwc_choice_id'] ) && is_string( $_POST['rwc_choice_id'] ) ? sanitize_text_field( wp_unslash( $_POST['rwc_choice_id'] ) ) : '';
        if ( 'POST' !== Read_With_Care_Access::request_method() ) {
            $event = wp_generate_uuid4();
            $consent = wp_generate_uuid4();
        }
        // Bind the nonce to the requested page, the visible terms, and the particular warning.
        $scope = 'rwc_entry|' . rwc_site_current_url() . '|' . $event . '|' . $consent . '|' . $revision . '|'
            . ( $site ? rwc_site_revision() : '' ) . '|' . $id . '|' . ( $id ? Read_With_Care_Access::fingerprint( $id, true ) : '' );
        rwc_site_no_cache();
        header_remove( 'Link' );
        header( 'X-Robots-Tag: noindex, nofollow' );
        if ( 'POST' === Read_With_Care_Access::request_method() ) {
            $nonce = isset( $_POST['rwc_choice_nonce'] ) && is_string( $_POST['rwc_choice_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['rwc_choice_nonce'] ) ) : '';
            // The first GET is cookie-free. Require browser-supplied same-origin evidence on its POST.
            if ( ! wp_is_uuid( $event, 4 ) || ! wp_is_uuid( $consent, 4 ) || ! wp_verify_nonce( $nonce, $scope )
                || ( empty( $_SERVER['HTTP_ORIGIN'] ) && empty( $_SERVER['HTTP_REFERER'] ) )
                || ! Read_With_Care_Access::request_origin_allowed()
                || ( ( $site || $id ) && '1' !== ( $_POST['rwc_reader_confirm'] ?? '' ) ) ) {
                wp_die( esc_html__( 'This form has expired. Return to the article and refresh the page.', 'read-with-care-content-warnings' ), '', array( 'response' => 403 ) );
            }
            if ( $cookies ) {
                $selected = $_POST['bisclet_categories'] ?? array();
                if ( ! is_array( $selected ) || count( $selected ) > 2 || count( array_filter( $selected, 'is_string' ) ) !== count( $selected ) ) {
                    wp_die( esc_html__( 'Invalid decision.', 'bisclet' ), '', array( 'response' => 400 ) );
                }
                $saved = Bisclet_Entry::save( wp_unslash( $selected ), $revision, $event, $consent );
                if ( is_wp_error( $saved ) ) {
                    wp_die( esc_html( $saved->get_error_message() ), '', array( 'response' => $saved->get_error_data()['status'] ?? 400 ) );
                }
            }
            if ( $id ) { Read_With_Care_Access::confirm_article( $id ); }
            if ( $site ) { rwc_site_allow(); }
            $return = $settings || Read_With_Care_Site::is_view( 'banner' ) ? home_url( '/' ) : rwc_site_current_url();
            wp_safe_redirect( add_query_arg( 'rwc_entry_check', '1', $return ), 303 );
            exit;
        }
        if ( isset( $_GET['rwc_entry_check'] ) ) {
            wp_die( esc_html__( 'Could not save your confirmation. Allow cookies and try again.', 'read-with-care-content-warnings' ), '', array( 'response' => 403 ) );
        }
        $title = $id ? get_the_title( $id ) : get_bloginfo( 'name' );
        ?>
        <!doctype html><html <?php language_attributes(); ?>><head><meta charset="<?php bloginfo( 'charset' ); ?>">
        <meta name="viewport" content="width=device-width, initial-scale=1"><title><?php echo esc_html( $title ); ?></title>
        <link rel="stylesheet" href="<?php echo esc_url( plugins_url( 'assets/read-with-care.css', READ_WITH_CARE_FILE ) ); ?>">
        <link rel="stylesheet" href="<?php echo esc_url( plugins_url( 'assets/site-pages.css', READ_WITH_CARE_FILE ) ); ?>"></head>
        <body><main class="read-with-care-gate"><h1><?php echo esc_html( $title ); ?></h1>
        <?php if ( $warning ) { echo wpautop( esc_html( Read_With_Care_Access::teaser( $id ) ) ); ?>
            <h2><?php echo esc_html( $warning['heading'] ); ?></h2>
            <?php echo wpautop( wp_kses( $warning['body'], Read_With_Care_Admin::allowed_html() ) ); ?>
            <p><a href="<?php echo esc_url( $warning['exit_url'] ); ?>"><?php echo esc_html( $warning['exit_label'] ); ?></a></p>
        <?php } ?>
        <?php if ( $site || $id ) { ?>
            <p><?php esc_html_e( 'Essential cookies remember your reading confirmation.', 'read-with-care-content-warnings' ); ?></p>
        <?php } ?>
        <form method="post">
        <?php wp_nonce_field( $scope, 'rwc_choice_nonce', false ); ?>
        <input type="hidden" name="rwc_choice_id" value="<?php echo esc_attr( $consent ); ?>">
        <input type="hidden" name="rwc_choice_event" value="<?php echo esc_attr( $event ); ?>">
        <?php if ( $site || $id ) { ?>
            <p><label><input type="checkbox" name="rwc_reader_confirm" value="1" required>
            <?php esc_html_e( 'I am at least 18 years old and wish to continue.', 'read-with-care-content-warnings' ); ?></label></p>
        <?php } ?>
        <?php if ( $cookies ) { Bisclet_Entry::fields(); } ?>
        <button type="submit" class="read-with-care-button"><?php esc_html_e( 'Save and continue', 'read-with-care-content-warnings' ); ?></button>
        </form>
        <?php if ( ! $settings && is_callable( array( 'Bisclet', 'gate_metrica_markup' ) ) ) { Bisclet::gate_metrica_markup(); } ?>
        <?php if ( $settings ) { rwc_site_settings_reset(); } ?>
        </main></body></html>
        <?php
        exit;
    }
}
