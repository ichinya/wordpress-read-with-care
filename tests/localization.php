<?php
// Run in a disposable site after setting WPLANG; the plugin must come from the release ZIP.
require __DIR__ . '/bootstrap.php';

$wanted = $argv[2] ?? '';
check_read_with_care( in_array( $wanted, array( 'en_US', 'ru_RU' ), true ) && determine_locale() === $wanted, 'WordPress selected ' . $wanted );
$russian = 'ru_RU' === $wanted;
$column = Read_With_Care_Admin::columns( array() );
check_read_with_care( $column['read_with_care'] === ( $russian ? 'Предупреждение' : 'Warning' ), 'Editor label uses the requested language' );
$expected = $russian
    ? array( 'Стандартное 18+' => 'Материал для совершеннолетних', 'Ненормативная лексика' => 'В тексте встречается грубая лексика', 'Чувствительные материалы' => 'Чувствительный материал' )
    : array( 'Standard 18+' => 'For adult readers', 'Strong language' => 'This material contains strong language', 'Sensitive content' => 'This material may be distressing' );
$post_id = fixture_read_with_care( 'post', 'Localization fixture' );
try {
    foreach ( get_posts( array( 'post_type' => Read_With_Care_Storage::POST_TYPE, 'numberposts' => -1 ) ) as $template ) {
        $title = get_the_title( $template );
        if ( ! isset( $expected[ $title ] ) ) {
            continue;
        }
        update_post_meta( $post_id, Read_With_Care_Storage::META_WARNING, $template->ID );
        $gate = Read_With_Care_Public::gate( $post_id );
        check_read_with_care( false !== strpos( $gate, $expected[ $title ] ), 'Starter warning: ' . $title );
        check_read_with_care( false !== strpos( $gate, $russian ? 'Вернуться на главную' : 'Return to the home page' ), 'Exit link follows the locale' );
        $edit = get_post( $template->ID, OBJECT, 'edit' );
        check_read_with_care( $edit->post_title === $title, 'Template editor shows the localized title' );
        $saved = wp_update_post( array( 'ID' => $template->ID, 'post_title' => $edit->post_title, 'post_content' => $edit->post_content ), true );
        check_read_with_care( ! is_wp_error( $saved ) && get_post( $template->ID )->post_content === $template->post_content, 'Saving an unchanged translation preserves the source text' );
        unset( $expected[ $title ] );
    }
    check_read_with_care( ! $expected, 'All three starter templates were localized' );
    // A missing template must still show a readable default in the visitor's locale.
    update_post_meta( $post_id, Read_With_Care_Storage::META_WARNING, 'invalid' );
    $gate = Read_With_Care_Public::gate( $post_id );
    check_read_with_care( false !== strpos( $gate, $russian ? 'Мне исполнилось 18 лет' : 'I am 18 or older' ), 'Fallback warning uses the selected locale' );
    $custom = fixture_read_with_care( Read_With_Care_Storage::POST_TYPE, 'Editorial template', 'Авторский текст' );
    update_post_meta( $post_id, Read_With_Care_Storage::META_WARNING, $custom );
    update_post_meta( $post_id, Read_With_Care_Storage::META_TEASER, 'Мой анонс' );
    update_post_meta( $custom, Read_With_Care_Storage::META_CONFIRM, 'Continue / Читать' );
    $html = Read_With_Care_Public::public_html( $post_id );
    foreach ( array( 'Авторский текст', 'Мой анонс', 'Continue / Читать' ) as $text ) {
        check_read_with_care( false !== strpos( $html, $text ), 'Custom text is preserved: ' . $text );
    }
} finally {
    cleanup_read_with_care();
}
