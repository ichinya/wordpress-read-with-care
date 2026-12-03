<?php
defined( 'ABSPATH' ) || exit;

/** Compatibility with earlier releases. */
final class Read_With_Care_Compatibility {
    const READER_PREFIX = 'avela_';
    const LEGACY_COOKIES = array(
        'avela_browser' => Read_With_Care_Storage::CSRF,
        'avela_age' => Read_With_Care_Storage::AGE_COOKIE,
        'avela_grants' => Read_With_Care_Storage::COOKIE,
    );

    public static function hooks() {
        foreach ( array( 'admin_post_', 'admin_post_nopriv_' ) as $prefix ) {
            foreach ( array( 'confirm', 'reset' ) as $action ) {
                add_action( $prefix . self::READER_PREFIX . $action, static function () {
                    Read_With_Care_Access::submit( true );
                } );
            }
        }
        // Existing provider implementations may implement either of these interfaces.
        foreach ( array( 'Age_Provider', 'Form_Provider', 'Local_Provider', 'Access' ) as $name ) {
            $old = 'Avela_' . $name;
            if ( ! interface_exists( $old, false ) && ! class_exists( $old, false ) ) {
                class_alias( 'Read_With_Care_' . $name, $old );
            }
        }
        add_filter( 'read_with_care_required_provider', static function ( $value, $id ) {
            return apply_filters( 'avela_required_provider', $value, $id );
        }, 0, 2 );
        add_filter( 'read_with_care_providers', static function ( $value ) {
            return apply_filters( 'avela_providers', $value );
        }, 0 );
        add_filter( 'read_with_care_restricted_media_urls', static function ( $urls, $id, $ids ) {
            return apply_filters( 'avela_restricted_media_urls', $urls, $id, $ids );
        }, 0, 3 );
        add_action( 'read_with_care_purge_cache', static function () {
            do_action( 'avela_purge_cache' );
        } );
        add_action( 'avela_rebuild_media', array( 'Read_With_Care_Media', 'sync' ) );
    }

    // These original Russian strings are also part of the signed data in existing reader cookies.
    const WARNING_DEFAULTS = array(
        'heading' => 'Материал для совершеннолетних',
        'body' => 'Материал предназначен для совершеннолетних. Подтвердите, что вам исполнилось 18 лет.',
        'confirm' => 'Мне исполнилось 18 лет — читать',
        'exit_label' => 'Вернуться на главную',
    );

    /** Older releases saved factory templates as ordinary, editable posts. */
    public static function identify_presets() {
        $originals = array(
            'adult' => array(
                'title' => 'Стандартное 18+',
                'heading' => 'Материал для совершеннолетних',
                'body' => 'Далее размещён материал, предназначенный для совершеннолетних. Подтвердите, что вам исполнилось 18 лет.',
            ),
            'language' => array(
                'title' => 'Ненормативная лексика',
                'heading' => 'В тексте встречается грубая лексика',
                'body' => 'Материал содержит ненормативную лексику и предназначен для совершеннолетних читателей.',
            ),
            'sensitive' => array(
                'title' => 'Чувствительные материалы',
                'heading' => 'Чувствительный материал',
                'body' => 'Текст и изображения могут вызвать сильные переживания. Продолжайте, только если готовы к такому содержимому и вам исполнилось 18 лет.',
            ),
        );
        foreach ( $originals as $key => $row ) {
            $posts = get_posts( array( 'post_type' => Read_With_Care_Storage::POST_TYPE, 'post_status' => 'any',
                'title' => $row['title'], 'orderby' => 'ID', 'order' => 'ASC', 'numberposts' => 1 ) );
            if ( ! $posts ) {
                continue;
            }
            $post = $posts[0];
            if ( $post->post_title === $row['title'] && $post->post_content === $row['body']
                && get_post_meta( $post->ID, Read_With_Care_Storage::META_HEADING, true ) === $row['heading'] ) {
                add_post_meta( $post->ID, '_read_with_care_preset', array( 'key' => $key, 'original' => $row ), true );
            }
        }
    }
}
