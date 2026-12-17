<?php
defined( 'ABSPATH' ) || exit;
$title = Read_With_Care_Site::copy( 'policy' )[0];
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $title . ' — ' . get_bloginfo( 'name' ) ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( add_query_arg( 'ver', READ_WITH_CARE_VERSION, plugins_url( 'assets/read-with-care.css', READ_WITH_CARE_FILE ) ) ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( add_query_arg( 'ver', READ_WITH_CARE_VERSION, plugins_url( 'assets/site-pages.css', READ_WITH_CARE_FILE ) ) ); ?>">
</head>
<body><main class="cookie-info read-with-care-gate">
<nav><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php bloginfo( 'name' ); ?></a></nav>
<h1><?php echo esc_html( $title ); ?></h1>
<?php echo Read_With_Care_Site::body( 'policy' ); ?>
<?php if ( rwc_site_record() && ( ! Read_With_Care_Site::bisclet_manages_cookies() || Bisclet_Entry::has_choice() ) ) { rwc_site_footer_form(); } else { ?>
<p><a href="<?php echo esc_url( Read_With_Care_Site::url( 'banner' ) ); ?>">К экрану входа</a></p>
<?php } ?>
</main></body></html>
