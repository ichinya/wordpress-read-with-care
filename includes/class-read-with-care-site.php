<?php
defined( 'ABSPATH' ) || exit;

final class Read_With_Care_Site {
    const OPTION = 'read_with_care_site';
    const BANNER = 'banner';
    const POLICY = 'policy';

    public static function enabled() {
        return ! empty( get_option( self::OPTION, array() )['enabled'] );
    }

    public static function defaults( $kind ) {
        if ( self::BANNER === $kind ) {
            return array( 'Добро пожаловать', '<p>На сайте есть материалы для взрослых. Для входа подтвердите, что вам исполнилось 18 лет.</p><p>Мы используем cookie для работы сайта. С вашего согласия мы собираем статистику посещений. На страницах может появляться реклама.</p><p>Нажимая «Разрешить и войти», вы разрешаете использование cookie для аналитики и рекламы. До входа можно прочитать, как мы обрабатываем данные.</p>' );
        }
        return array( 'Cookie и обработка данных',
            '<p>Здесь описано, какие данные используются при чтении сайта и как отозвать разрешение.</p>' .
            '<h2>Работа сайта</h2><p>Технические cookie нужны для работы форм, входа и запоминания подтверждений. Разрешение на вход хранится в этом браузере до 180 дней. Для отдельных материалов сайт может запросить дополнительное подтверждение. Настройки чтения и закладки могут храниться в локальном хранилище браузера.</p>' .
            '<h2>Статистика посещений</h2><p>С вашего согласия мы собираем статистику посещений.</p>' .
            '<h2>Реклама</h2><p>На страницах могут появляться рекламные объявления. После разрешения рекламные сервисы могут получать сведения о странице, устройстве и показе объявления, использовать cookie для подбора рекламы, учёта показов и переходов.</p>' .
            '<h2>Как отозвать разрешение</h2><p>Нажмите «Отозвать согласие на cookie» внизу страницы. При следующем открытии сайта вы снова увидите экран входа. Удалить ранее сохранённые cookie и данные локального хранилища можно в настройках браузера.</p>' );
    }

    private static function public_page( $id ) {
        if ( ! $id ) { return null; }
        $p = get_post( $id );
        if ( ! $p || 'page' !== $p->post_type || 'publish' !== $p->post_status || '' !== $p->post_password
            || Read_With_Care_Access::restricted( $id ) || (int) get_option( 'page_on_front' ) === (int) $id
            || (int) get_option( 'page_for_posts' ) === (int) $id ) { return null; }
        return $p;
    }

    public static function page( $kind ) {
        $options = get_option( self::OPTION, array() );
        return self::public_page( absint( $options[ $kind ] ?? 0 ) );
    }

    public static function url( $kind ) {
        $page = self::page( $kind );
        return $page ? get_permalink( $page ) : add_query_arg( 'rwc_site', $kind, home_url( '/' ) );
    }

    public static function copy( $kind ) {
        $p = self::page( $kind );
        return $p ? array( $p->post_title, $p->post_content ) : self::defaults( $kind );
    }

    public static function body( $kind ) {
        $allowed = array_fill_keys( array( 'p','h2','h3','h4','ul','ol','li','strong','em','br','blockquote','b','i' ), array() );
        $allowed['a'] = array( 'href' => true, 'title' => true );
        return wp_kses( wpautop( strip_shortcodes( self::copy( $kind )[1] ) ), $allowed );
    }

    public static function is_view( $kind ) {
        if ( is_feed() || is_embed() || is_preview() || is_trackback() || is_404() ) { return false; }
        $p = self::page( $kind );
        if ( $p && is_page( $p->ID ) ) { return true; }
        if ( wp_parse_url( rwc_site_current_url(), PHP_URL_PATH ) !== wp_parse_url( home_url( '/' ), PHP_URL_PATH )
            || ! ( is_front_page() || is_home() ) ) { return false; }
        return ( $_GET['rwc_site'] ?? '' ) === $kind
            || ( self::POLICY === $kind && '1' === ( $_GET['liliadna_cookie_info'] ?? '' ) );
    }

    public static function sanitize( $input ) {
        $old = get_option( self::OPTION, array() );
        if ( ! is_array( $input ) ) { return $old; }
        $next = array( 'enabled' => empty( $input['enabled'] ) ? 0 : 1 );
        foreach ( array( self::BANNER, self::POLICY ) as $kind ) {
            $raw = $input[ $kind ] ?? 0;
            $id = is_scalar( $raw ) && ctype_digit( (string) $raw ) ? (int) $raw : -1;
            if ( $id && ! self::public_page( $id ) ) {
                add_settings_error( self::OPTION, 'rwc_private_page', 'Выберите опубликованную открытую страницу без пароля и предупреждения.' );
                return $old;
            }
            $next[ $kind ] = $id;
        }
        if ( $next['banner'] && $next['banner'] === $next['policy'] ) {
            add_settings_error( self::OPTION, 'rwc_duplicate_page', 'Для баннера и обработки данных нужны разные страницы.' );
            return $old;
        }
        return $next;
    }

    public static function fields() {
        $saved = get_option( self::OPTION, array() );
        ?>
        <label class="rwc-check"><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[enabled]" value="1" <?php checked( self::enabled() ); ?>><?php esc_html_e( 'Show a notice before entering the site', 'read-with-care-content-warnings' ); ?></label>
        <?php foreach ( array( self::BANNER => __( 'Banner page', 'read-with-care-content-warnings' ), self::POLICY => __( 'Data policy page', 'read-with-care-content-warnings' ) ) as $kind => $label ) : ?>
            <div class="rwc-row">
                <label for="rwc-site-<?php echo esc_attr( $kind ); ?>"><?php echo esc_html( $label ); ?></label>
                <div>
                    <?php
                    wp_dropdown_pages( array( 'id' => 'rwc-site-' . $kind, 'name' => self::OPTION . '[' . $kind . ']',
                        'show_option_none' => __( 'Built-in page', 'read-with-care-content-warnings' ), 'option_none_value' => '0',
                        'selected' => absint( $saved[ $kind ] ?? 0 ), 'post_status' => 'publish' ) );
                    $page = self::page( $kind );
                    ?>
                    <div class="rwc-page-links">
                        <?php if ( $page && get_edit_post_link( $page->ID, 'raw' ) ) : ?>
                            <a href="<?php echo esc_url( get_edit_post_link( $page->ID, 'raw' ) ); ?>"><?php esc_html_e( 'Edit page text', 'read-with-care-content-warnings' ); ?></a>
                        <?php endif; ?>
                        <a href="<?php echo esc_url( self::url( $kind ) ); ?>"><?php esc_html_e( 'Preview page', 'read-with-care-content-warnings' ); ?></a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        <p class="description"><?php esc_html_e( 'The banner uses the selected page’s title and text. The plugin adds the confirmation form. Readers can open the data policy before entering.', 'read-with-care-content-warnings' ); ?></p>
        <details class="rwc-disclosure"><summary><?php esc_html_e( 'Withdrawal button in the footer', 'read-with-care-content-warnings' ); ?></summary>
            <p><?php
                /* translators: %s: withdrawal shortcode shown in a code element. */
                printf( esc_html__( 'Add the withdrawal block to the footer, or place %s in a Shortcode block. The button uses the theme’s styles and appears after consent.', 'read-with-care-content-warnings' ), '<code>[read_with_care_withdraw]</code>' );
            ?></p>
        </details>
        <?php
    }
}
add_action( 'admin_init', static function () {
    register_setting( 'read_with_care', Read_With_Care_Site::OPTION, array( 'sanitize_callback' => array( 'Read_With_Care_Site', 'sanitize' ) ) );
} );
foreach ( array( 'add_option_', 'update_option_', 'delete_option_' ) as $rwc_option_hook ) {
    add_action( $rwc_option_hook . Read_With_Care_Site::OPTION, array( 'Read_With_Care', 'purge' ), 10, 0 );
}
unset( $rwc_option_hook );
