<?php
defined( 'ABSPATH' ) || exit;
$option = Read_With_Care_Storage::OPTION_SETTINGS;
$sections = array(
    'entry'       => array( 'welcome-view-site', __( 'Site entry', 'read-with-care-content-warnings' ) ),
    'posts'       => array( 'admin-post', __( 'Post warnings', 'read-with-care-content-warnings' ) ),
    'crawlers'    => array( 'search', __( 'Search crawlers', 'read-with-care-content-warnings' ) ),
    'diagnostics' => array( 'admin-tools', __( 'Diagnostics', 'read-with-care-content-warnings' ) ),
);
?>
<div class="wrap rwc-admin">
    <header class="rwc-heading">
        <span class="rwc-mark dashicons dashicons-book-alt" aria-hidden="true"></span>
        <div><h1><?php esc_html_e( 'Read With Care · Warning settings', 'read-with-care-content-warnings' ); ?></h1>
            <span class="rwc-version"><?php /* translators: %s: installed plugin version. */ printf( esc_html__( 'Version %s', 'read-with-care-content-warnings' ), esc_html( READ_WITH_CARE_VERSION ) ); ?></span>
        </div>
    </header>
    <hr class="wp-header-end">
    <?php settings_errors( $option ); ?>
    <?php settings_errors( Read_With_Care_Site::OPTION ); ?>
    <div class="rwc-layout">
        <nav class="rwc-nav" aria-label="<?php esc_attr_e( 'Settings sections', 'read-with-care-content-warnings' ); ?>">
            <?php foreach ( $sections as $key => $section ) : ?>
                <a href="#rwc-<?php echo esc_attr( $key ); ?>"><span aria-hidden="true" class="dashicons dashicons-<?php echo esc_attr( $section[0] ); ?>"></span><?php echo esc_html( $section[1] ); ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="rwc-main">
            <form method="post" action="options.php">
                <?php settings_fields( 'read_with_care' ); ?>
                <section class="rwc-panel" id="rwc-entry" aria-labelledby="rwc-entry-title">
                    <h2 id="rwc-entry-title"><?php echo esc_html( $sections['entry'][1] ); ?></h2>
                    <?php Read_With_Care_Site::fields(); ?>
                </section>
                <section class="rwc-panel" id="rwc-posts" aria-labelledby="rwc-posts-title">
                    <h2 id="rwc-posts-title"><?php echo esc_html( $sections['posts'][1] ); ?></h2>
                    <div class="rwc-row">
                        <label for="rwc-scope"><?php esc_html_e( 'Confirmation applies to', 'read-with-care-content-warnings' ); ?></label>
                        <select id="rwc-scope" name="<?php echo esc_attr( $option ); ?>[scope]">
                            <?php foreach ( array( 'post' => __( 'This article only', 'read-with-care-content-warnings' ), 'warning' => __( 'All articles with the same warning', 'read-with-care-content-warnings' ) ) as $value => $label ) : ?>
                                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $s['scope'], $value ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="rwc-row">
                        <label for="rwc-hours"><?php esc_html_e( 'Duration in hours', 'read-with-care-content-warnings' ); ?></label>
                        <div><input id="rwc-hours" name="<?php echo esc_attr( $option ); ?>[hours]" type="number" min="0" max="720" value="<?php echo absint( $s['hours'] ); ?>" aria-describedby="rwc-hours-help">
                            <p class="description" id="rwc-hours-help"><?php esc_html_e( 'Enter 0 for a session cookie that expires after at most 12 hours, or 1–720 for a fixed duration. Up to 12 recent confirmations are saved.', 'read-with-care-content-warnings' ); ?></p>
                        </div>
                    </div>
                    <?php foreach ( array( 'repeat' => __( 'Ask again after a warning changes', 'read-with-care-content-warnings' ), 'reset' => __( 'Show the “Hide this material” button', 'read-with-care-content-warnings' ) ) as $key => $label ) : ?>
                        <label class="rwc-check"><input type="checkbox" name="<?php echo esc_attr( $option . '[' . $key . ']' ); ?>" value="1" <?php checked( $s[ $key ], 1 ); ?>><?php echo esc_html( $label ); ?></label>
                    <?php endforeach; ?>
                </section>
                <section class="rwc-panel" id="rwc-crawlers" aria-labelledby="rwc-crawlers-title">
                    <h2 id="rwc-crawlers-title"><?php echo esc_html( $sections['crawlers'][1] ); ?></h2>
                    <?php foreach ( array( 'images' => __( 'Exclude restricted images from search engines', 'read-with-care-content-warnings' ), 'public_sitemaps' => __( 'Allow access to XML sitemaps and their stylesheets through the theme login screen', 'read-with-care-content-warnings' ), 'social_bots' => __( 'Allow messenger and social network link preview bots through the site entry screen', 'read-with-care-content-warnings' ) ) as $key => $label ) : ?>
                        <label class="rwc-check"><input type="checkbox" name="<?php echo esc_attr( $option . '[' . $key . ']' ); ?>" value="1" <?php checked( $s[ $key ], 1 ); ?>><?php echo esc_html( $label ); ?></label>
                    <?php endforeach; ?>
                    <div class="rwc-crawler-access">
                        <input id="rwc-search-bots" type="checkbox" name="<?php echo esc_attr( $option ); ?>[search_bots]" value="1" <?php checked( $s['search_bots'], 1 ); ?>>
                        <label for="rwc-search-bots"><?php esc_html_e( 'Allow verified crawlers through the site entry screen', 'read-with-care-content-warnings' ); ?></label>
                        <div class="rwc-bot-list">
                            <label for="rwc-bot-list"><?php esc_html_e( 'Allowed crawlers', 'read-with-care-content-warnings' ); ?></label>
                            <div class="rwc-bot-tools">
                                <select id="rwc-bot-mode" name="<?php echo esc_attr( $option ); ?>[bot_list_mode]" aria-label="<?php esc_attr_e( 'Crawler list mode', 'read-with-care-content-warnings' ); ?>">
                                    <option value="default" <?php selected( $s['bot_list_mode'], 'default' ); ?>><?php esc_html_e( 'Plugin defaults', 'read-with-care-content-warnings' ); ?></option>
                                    <option value="custom" <?php selected( $s['bot_list_mode'], 'custom' ); ?>><?php esc_html_e( 'Custom list', 'read-with-care-content-warnings' ); ?></option>
                                </select>
                                <span id="rwc-bot-status" aria-live="polite"></span>
                                <button type="button" class="button" id="rwc-bot-edit" aria-controls="rwc-bot-list" hidden><?php esc_html_e( 'Edit list', 'read-with-care-content-warnings' ); ?></button>
                                <button type="button" class="button" id="rwc-bot-reset" aria-controls="rwc-bot-list" hidden><?php esc_html_e( 'Restore default list', 'read-with-care-content-warnings' ); ?></button>
                            </div>
                            <textarea id="rwc-bot-list" name="<?php echo esc_attr( $option ); ?>[bot_list]" data-default="<?php echo esc_attr( Read_With_Care_Indexing::default_bot_list() ); ?>" rows="6" class="large-text code" spellcheck="false" aria-describedby="rwc-bot-help"><?php echo esc_textarea( $s['bot_list'] ); ?></textarea>
                            <p class="description" id="rwc-bot-help"><?php esc_html_e( 'Enter one crawler name or mask per line. An asterisk matches any part of a name, for example Googlebot*. For another provider, enter its mask and DNS domain, for example ExampleBot* | crawler.example.org. An empty list allows no crawlers.', 'read-with-care-content-warnings' ); ?></p>
                        </div>
                    </div>
                </section>
                <div class="rwc-save">
                    <?php submit_button( null, 'primary', 'submit', false ); ?>
                    <p class="description"><?php esc_html_e( 'Changing settings other than the crawler list clears previous confirmations. Clicking the button is a self-declaration of age (self_declared). VK and external verification services are not connected.', 'read-with-care-content-warnings' ); ?></p>
                </div>
            </form>
            <section class="rwc-panel" id="rwc-diagnostics" aria-labelledby="rwc-diagnostics-title">
                <h2 id="rwc-diagnostics-title"><?php echo esc_html( $sections['diagnostics'][1] ); ?></h2>
                <div class="rwc-diagnostic-links">
                    <strong><?php /* translators: %d: number of posts with a warning. */ printf( esc_html__( 'Posts with a warning: %d.', 'read-with-care-content-warnings' ), count( Read_With_Care_Media::index() ) ); ?></strong>
                    <a href="<?php echo esc_url( home_url( '/robots.txt' ) ); ?>"><?php esc_html_e( 'Check robots.txt', 'read-with-care-content-warnings' ); ?></a>
                </div>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <input type="hidden" name="action" value="read_with_care_rebuild">
                    <?php wp_nonce_field( 'read_with_care_rebuild' ); ?>
                    <?php submit_button( __( 'Rebuild the media index and clear the cache', 'read-with-care-content-warnings' ), 'secondary', 'rwc-rebuild', false ); ?>
                </form>
                <details class="rwc-disclosure"><summary><?php esc_html_e( 'Caching and search engines', 'read-with-care-content-warnings' ); ?></summary>
                    <p><?php esc_html_e( 'The public entry banner can be cached. WordPress checks consent and fills in each browser’s form before sending a private response. Configure any full-page cache or CDN to pass personalized requests through to WordPress.', 'read-with-care-content-warnings' ); ?></p>
                    <p><?php esc_html_e( 'Search engines can index the title and manual teaser. Anyone with a direct file URL can still open it. Robots rules limit crawling and do not control access.', 'read-with-care-content-warnings' ); ?></p>
                    <?php foreach ( Read_With_Care_Media::rules() as $host => $rules ) : ?>
                        <h3><?php echo esc_html( $host ); ?></h3>
                        <p><?php echo strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) === $host ? esc_html__( 'These rules are added to the virtual WordPress robots.txt file.', 'read-with-care-content-warnings' ) : esc_html__( 'External host: add these rules to its robots.txt or configure X-Robots-Tag on the file server.', 'read-with-care-content-warnings' ); ?></p>
                        <textarea aria-label="<?php echo esc_attr( 'robots.txt · ' . $host ); ?>" class="large-text code" rows="6" readonly><?php echo esc_textarea( "User-agent: *\n" . implode( "\n", $rules ) ); ?></textarea>
                    <?php endforeach; ?>
                    <p><?php esc_html_e( 'Filename prefixes cover image sizes and WebP/AVIF copies. They may also match other files with the same prefix. CDNs that rename files need a read_with_care_restricted_media_urls adapter.', 'read-with-care-content-warnings' ); ?></p>
                </details>
            </section>
        </div>
    </div>
</div>
