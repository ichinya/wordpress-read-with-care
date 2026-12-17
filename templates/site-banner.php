<?php
defined( 'ABSPATH' ) || exit;
$title = Read_With_Care_Site::copy( 'banner' )[0];
$return = Read_With_Care_Site::is_view( 'banner' ) ? home_url( '/' ) : rwc_site_current_url();
if ( isset( $_POST['liliadna_consent_return'] ) ) { $return = rwc_site_return_url( wp_unslash( $_POST['liliadna_consent_return'] ) ); }
?>
<!doctype html>
<html <?php language_attributes(); ?>><head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $title . ' — ' . get_bloginfo( 'name' ) ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( add_query_arg( 'ver', READ_WITH_CARE_VERSION, plugins_url( 'assets/read-with-care.css', READ_WITH_CARE_FILE ) ) ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( add_query_arg( 'ver', READ_WITH_CARE_VERSION, plugins_url( 'assets/site-pages.css', READ_WITH_CARE_FILE ) ) ); ?>">
</head><body><main class="read-with-care-gate">
<p><?php bloginfo( 'name' ); ?></p><h1 id="consent-gate-title"><?php echo esc_html( $title ); ?></h1>
<?php echo Read_With_Care_Site::body( 'banner' ); ?>
<p><a href="<?php echo esc_url( Read_With_Care_Site::url( 'policy' ) ); ?>"><?php esc_html_e( 'Cookies and age confirmation', 'read-with-care-content-warnings' ); ?></a></p>
<form method="post" action="<?php echo esc_url( home_url( '/' ) ); ?>">
<input type="hidden" name="liliadna_consent_token" value="<?php echo esc_attr( $rwc_banner_token ?? rwc_site_form_token( 'allow' ) ); ?>">
<input type="hidden" name="liliadna_consent_return" value="<?php echo esc_url( $rwc_banner_return ?? remove_query_arg( 'liliadna_cookie_check', $return ) ); ?>">
<p><label><input type="checkbox" name="liliadna_consent_age" value="1" required> <?php esc_html_e( 'I am at least 18 years old and wish to continue.', 'read-with-care-content-warnings' ); ?></label></p>
<?php if ( $liliadna_access_message ) { ?><p role="alert"><?php echo esc_html( $liliadna_access_message ); ?></p><?php } ?>
<button class="read-with-care-button" name="liliadna_consent_action" value="allow"><?php esc_html_e( 'Continue', 'read-with-care-content-warnings' ); ?></button>
</form></main></body></html>
