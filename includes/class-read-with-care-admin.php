<?php
defined( 'ABSPATH' ) || exit;

final class Read_With_Care_Admin {
    public static function hooks() {
        add_filter( 'title_edit_pre', array( __CLASS__, 'preset_title' ), 1, 2 );
        add_filter( 'content_edit_pre', array( __CLASS__, 'preset_content' ), 1, 2 );
        add_filter( 'wp_insert_post_data', array( __CLASS__, 'keep_preset_source' ), 10, 2 );
        add_filter( 'the_title', array( __CLASS__, 'preset_title' ), 10, 2 );
        add_action( 'add_meta_boxes', array( __CLASS__, 'boxes' ) );
        add_action( 'save_post', array( __CLASS__, 'save' ), 20, 2 );
        add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
        add_action( 'admin_init', array( __CLASS__, 'settings' ) );
        add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
        add_action( 'admin_post_read_with_care_rebuild', array( __CLASS__, 'rebuild' ) );
        add_filter( 'manage_post_posts_columns', array( __CLASS__, 'columns' ) );
        add_action( 'manage_post_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
        add_filter( 'plugin_action_links_' . plugin_basename( READ_WITH_CARE_FILE ), array( __CLASS__, 'links' ) );
    }

    public static function preset_title( $title, $id = 0 ) {
        if ( $id && Read_With_Care_Storage::POST_TYPE === get_post_type( $id ) ) {
            return Read_With_Care::preset_text( $id, 'title', $title );
        }
        return $title;
    }

    public static function preset_content( $content, $id ) {
        if ( $id && Read_With_Care_Storage::POST_TYPE === get_post_type( $id ) ) {
            return Read_With_Care::preset_text( $id, 'body', $content );
        }
        return $content;
    }

    // Opening and saving an unchanged translation must not turn it into a custom warning.
    public static function keep_preset_source( $data, $postarr ) {
        if ( Read_With_Care_Storage::POST_TYPE !== $data['post_type'] || empty( $postarr['ID'] ) ) {
            return $data;
        }
        $id = $postarr['ID'];
        foreach ( array( 'post_title' => 'title', 'post_content' => 'body' ) as $name => $field ) {
            $stored = get_post_field( $name, $id, 'raw' );
            if ( wp_unslash( $data[ $name ] ) === Read_With_Care::preset_text( $id, $field, $stored ) ) {
                $data[ $name ] = wp_slash( $stored );
            }
        }
        return $data;
    }

    public static function allowed_html() {
        return array( 'p' => array(), 'br' => array(), 'strong' => array(), 'em' => array(),
            'b' => array(), 'i' => array(), 'a' => array( 'href' => true, 'title' => true, 'rel' => true ),
            'ul' => array(), 'ol' => array(), 'li' => array() );
    }

    public static function boxes() {
        foreach ( array( 'post', 'page' ) as $type ) {
            add_meta_box( 'read-with-care-post', __( 'Read With Care · Content warning', 'read-with-care-content-warnings' ), array( __CLASS__, 'post_box' ), $type, 'normal', 'high', array( '__block_editor_compatible_meta_box' => true ) );
        }
        add_meta_box( 'read-with-care-template', __( 'Warning text and actions', 'read-with-care-content-warnings' ), array( __CLASS__, 'template_box' ), Read_With_Care_Storage::POST_TYPE, 'normal', 'high' );
    }

    public static function post_box( $post ) {
        wp_nonce_field( 'read_with_care_save', 'read_with_care_nonce' );
        $selected = get_post_meta( $post->ID, Read_With_Care_Storage::META_WARNING, true );
        $templates = get_posts( array( 'post_type' => Read_With_Care_Storage::POST_TYPE, 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
        echo '<p><label for="read-with-care-warning"><strong>' . esc_html__( 'Warning', 'read-with-care-content-warnings' ) . '</strong></label></p><select id="read-with-care-warning" name="read_with_care_warning"><option value="0">' . esc_html__( 'No warning', 'read-with-care-content-warnings' ) . '</option>';
        $found = false;
        foreach ( $templates as $template ) {
            $found = $found || (string) $selected === (string) $template->ID;
            echo '<option value="' . absint( $template->ID ) . '" ' . selected( $selected, $template->ID, false ) . '>' . esc_html( get_the_title( $template ) ) . '</option>';
        }
        if ( $selected && ! $found ) {
            echo '<option selected value="' . esc_attr( $selected ) . '">' . esc_html__( 'Template unavailable — the standard 18+ warning applies', 'read-with-care-content-warnings' ) . '</option>';
        }
        echo '</select><p><label for="read-with-care-teaser"><strong>' . esc_html__( 'Public teaser', 'read-with-care-content-warnings' ) . '</strong></label></p>';
        echo '<textarea class="widefat" rows="5" id="read-with-care-teaser" name="read_with_care_teaser">' . esc_textarea( Read_With_Care_Access::teaser( $post->ID ) ) . '</textarea>';
        echo '<p class="description">' . esc_html__( 'Enter plain text suitable for all readers. It replaces the full text and the automatic excerpt in public views. The article title stays visible.', 'read-with-care-content-warnings' ) . '</p>';
        if ( $selected && ! Read_With_Care_Access::teaser( $post->ID ) ) {
            echo '<p class="notice notice-error inline"><strong>' . esc_html__( 'The teaser is empty.', 'read-with-care-content-warnings' ) . '</strong> ' . esc_html__( 'Only the title and the warning will be visible before confirmation.', 'read-with-care-content-warnings' ) . '</p>';
        }
        echo '<p><label><input type="checkbox" name="read_with_care_adult" value="1" ' . checked( get_post_meta( $post->ID, Read_With_Care_Storage::META_ADULT, true ), 1, false ) . '> ' . esc_html__( 'Add an adult rating for sexually explicit content', 'read-with-care-content-warnings' ) . '</label></p>';
        echo '<p class="description">' . esc_html__( 'This is a separate rating for search engines. Leave it off for strong language and standard 18+ warnings.', 'read-with-care-content-warnings' ) . '</p>';
        if ( $selected ) {
            foreach ( array( 'before' => __( 'Before confirmation', 'read-with-care-content-warnings' ), 'after' => __( 'After confirmation', 'read-with-care-content-warnings' ) ) as $mode => $label ) {
                $url = add_query_arg( array( 'read_with_care_preview' => $mode, '_read_with_care_preview_nonce' => wp_create_nonce( 'read_with_care_preview_' . $post->ID ) ), get_preview_post_link( $post ) );
                echo '<a class="button" target="_blank" rel="noopener" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a> ';
            }
            echo '<p class="description">' . esc_html__( 'The preview uses saved settings. Update the article first.', 'read-with-care-content-warnings' ) . '</p>';
            $entry = Read_With_Care_Media::index()[ $post->ID ] ?? array( 'ids' => array() );
            /* translators: %d: number of restricted media items. */
            echo '<p>' . sprintf( esc_html__( 'Restricted media items: %d. URL restrictions apply wherever a file is used, including public posts.', 'read-with-care-content-warnings' ), count( $entry['ids'] ) ) . '</p>';
            foreach ( $entry['ids'] as $id ) {
                if ( count( Read_With_Care_Media::owners( $id ) ) > 1 ) {
                    /* translators: %d: media ID. */
                    echo '<p class="notice notice-warning inline">' . sprintf( esc_html__( 'Media item #%d belongs to multiple restricted posts. Removing one warning keeps the other restrictions in effect.', 'read-with-care-content-warnings' ), absint( $id ) ) . '</p>';
                }
                foreach ( Read_With_Care_Media::public_uses( $id, $post->ID ) as $public_id ) {
                    /* translators: 1: media ID, 2: public post title. */
                    echo '<p class="notice notice-warning inline">' . sprintf( esc_html__( 'Media item #%1$d also appears in the public post “%2$s”. The restriction affects its image. Choose a separate file for the public post.', 'read-with-care-content-warnings' ), absint( $id ), esc_html( get_the_title( $public_id ) ) ) . '</p>';
                }
            }
        }
    }

    public static function template_box( $post ) {
        wp_nonce_field( 'read_with_care_save', 'read_with_care_nonce' );
        echo '<p>' . esc_html__( 'Use the title above to identify this template. Use the main editor for the explanation shown to readers. Paragraphs, emphasis and links are supported. Age rating: 18+.', 'read-with-care-content-warnings' ) . '</p>';
        $fields = array( 'heading' => array( __( 'Warning heading', 'read-with-care-content-warnings' ), __( 'For adult readers', 'read-with-care-content-warnings' ) ),
            'confirm' => array( __( 'Confirmation button', 'read-with-care-content-warnings' ), __( 'I am 18 or older — continue reading', 'read-with-care-content-warnings' ) ),
            'exit_label' => array( __( 'Exit link text', 'read-with-care-content-warnings' ), __( 'Return to the home page', 'read-with-care-content-warnings' ) ),
            'exit_url' => array( __( 'Exit URL on this site', 'read-with-care-content-warnings' ), home_url( '/' ) ) );
        foreach ( $fields as $key => $field ) {
            $value = get_post_meta( $post->ID, Read_With_Care_Storage::META_PREFIX . $key, true );
            if ( 'heading' === $key ) {
                $value = Read_With_Care::preset_text( $post->ID, 'heading', $value );
            }
            echo '<p><label for="read-with-care-' . esc_attr( $key ) . '">' . esc_html( $field[0] ) . '</label><br>';
            echo '<input class="widefat" type="' . ( 'exit_url' === $key ? 'url' : 'text' ) . '" id="read-with-care-' . esc_attr( $key ) . '" name="read_with_care_' . esc_attr( $key ) . '" placeholder="' . esc_attr( $field[1] ) . '" value="' . esc_attr( $value ) . '"></p>';
        }
        /* translators: %s: warning template revision. */
        echo '<p>' . sprintf( esc_html__( 'Revision: %s. Saving updates the revision. If you delete the template, its posts use the default warning.', 'read-with-care-content-warnings' ), esc_html( get_post_meta( $post->ID, Read_With_Care_Storage::META_REVISION, true ) ?: __( 'initial', 'read-with-care-content-warnings' ) ) ) . '</p>';
    }

    public static function save( $id, $post ) {
        if ( wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
            || ! isset( $_POST['read_with_care_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['read_with_care_nonce'] ) ), 'read_with_care_save' )
            || ! current_user_can( 'edit_post', $id ) ) {
            return;
        }
        if ( Read_With_Care_Storage::POST_TYPE === $post->post_type && current_user_can( 'manage_options' ) ) {
            foreach ( array( 'heading', 'confirm', 'exit_label', 'exit_url' ) as $field ) {
                if ( ! isset( $_POST[ 'read_with_care_' . $field ] ) || ! is_string( $_POST[ 'read_with_care_' . $field ] ) ) {
                    continue;
                }
                $value = sanitize_text_field( wp_unslash( $_POST[ 'read_with_care_' . $field ] ?? '' ) );
                if ( 'heading' === $field ) {
                    $stored = get_post_meta( $id, Read_With_Care_Storage::META_HEADING, true );
                    if ( $value === Read_With_Care::preset_text( $id, 'heading', $stored ) ) {
                        $value = $stored;
                    }
                }
                update_post_meta( $id, Read_With_Care_Storage::META_PREFIX . $field, 'exit_url' === $field && '' !== $value ? Read_With_Care_Access::safe_exit( $value ) : $value );
            }
            $version = array( $post->post_content );
            foreach ( array( 'heading', 'confirm', 'exit_label', 'exit_url' ) as $field ) {
                $version[] = get_post_meta( $id, Read_With_Care_Storage::META_PREFIX . $field, true );
            }
            update_post_meta( $id, Read_With_Care_Storage::META_REVISION, substr( hash( 'sha256', wp_json_encode( $version ) ), 0, 16 ) );
            Read_With_Care::purge();
        } elseif ( in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
            // Only an explicit canonical zero removes a warning. Missing/broken fields preserve it.
            $warning = null;
            if ( isset( $_POST['read_with_care_warning'] ) ) {
                $warning = is_string( $_POST['read_with_care_warning'] ) ? wp_unslash( $_POST['read_with_care_warning'] ) : false; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only a canonical numeric selection may change the warning.
            }
            $valid_warning = is_string( $warning ) && (string) absint( $warning ) === $warning;
            if ( $valid_warning ) {
                update_post_meta( $id, Read_With_Care_Storage::META_WARNING, absint( $warning ) );
            } elseif ( null !== $warning && ! Read_With_Care_Access::restricted( $id ) ) {
                // A malformed non-empty selection on a new post must not publish it unguarded.
                update_post_meta( $id, Read_With_Care_Storage::META_WARNING, 'invalid' );
            }
            if ( isset( $_POST['read_with_care_teaser'] ) && is_string( $_POST['read_with_care_teaser'] ) ) {
                update_post_meta( $id, Read_With_Care_Storage::META_TEASER, sanitize_textarea_field( wp_unslash( $_POST['read_with_care_teaser'] ) ) );
            }
            if ( $valid_warning ) {
                update_post_meta( $id, Read_With_Care_Storage::META_ADULT, isset( $_POST['read_with_care_adult'] ) && '1' === $_POST['read_with_care_adult'] ? 1 : 0 );
            }
        }
    }

    public static function menu() {
        add_submenu_page( 'edit.php?post_type=' . Read_With_Care_Storage::POST_TYPE, __( 'Read With Care settings', 'read-with-care-content-warnings' ), __( 'Settings and diagnostics', 'read-with-care-content-warnings' ), 'manage_options', 'read-with-care', array( __CLASS__, 'page' ) );
    }

    public static function rebuild() {
        Read_With_Care_Public::private_headers();
        if ( 'POST' !== Read_With_Care_Access::request_method() ) {
            wp_die( __( 'Please submit the form.', 'read-with-care-content-warnings' ), 'Read With Care', array( 'response' => 405 ) );
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( __( 'You do not have permission to do this.', 'read-with-care-content-warnings' ), 'Read With Care', array( 'response' => 403 ) );
        }
        check_admin_referer( 'read_with_care_rebuild' );
        Read_With_Care_Media::rebuild();
        Read_With_Care::purge();
        wp_safe_redirect( admin_url( 'edit.php?post_type=' . Read_With_Care_Storage::POST_TYPE . '&page=read-with-care' ), 303 );
        exit;
    }

    public static function settings() {
        register_setting( 'read_with_care', Read_With_Care_Storage::OPTION_SETTINGS, array( 'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ) ) );
    }

    public static function sanitize_settings( $input ) {
        $input = is_array( $input ) ? $input : array();
        update_option( Read_With_Care_Storage::OPTION_POLICY_EPOCH, wp_generate_uuid4(), false );
        Read_With_Care::purge();
        return array( 'scope' => 'warning' === ( $input['scope'] ?? '' ) ? 'warning' : 'post',
            'hours' => min( 720, absint( $input['hours'] ?? 0 ) ), 'repeat' => empty( $input['repeat'] ) ? 0 : 1,
            'reset' => empty( $input['reset'] ) ? 0 : 1, 'images' => empty( $input['images'] ) ? 0 : 1,
            'public_sitemaps' => empty( $input['public_sitemaps'] ) ? 0 : 1,
            'search_bots' => empty( $input['search_bots'] ) ? 0 : 1 );
    }

    public static function page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $s = Read_With_Care::settings();
        echo '<div class="wrap"><h1>' . esc_html__( 'Read With Care · Warning settings', 'read-with-care-content-warnings' ) . '</h1><form method="post" action="options.php">';
        settings_fields( 'read_with_care' );
        Read_With_Care_Site::fields();
        echo '<table class="form-table"><tr><th>' . esc_html__( 'Confirmation applies to', 'read-with-care-content-warnings' ) . '</th><td><select name="' . esc_attr( Read_With_Care_Storage::OPTION_SETTINGS ) . '[scope]">';
        foreach ( array( 'post' => __( 'This article only', 'read-with-care-content-warnings' ), 'warning' => __( 'All articles with the same warning', 'read-with-care-content-warnings' ) ) as $value => $label ) {
            echo '<option value="' . esc_attr( $value ) . '" ' . selected( $s['scope'], $value, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select></td></tr><tr><th>' . esc_html__( 'Duration in hours', 'read-with-care-content-warnings' ) . '</th><td><input type="number" min="0" max="720" name="' . esc_attr( Read_With_Care_Storage::OPTION_SETTINGS ) . '[hours]" value="' . absint( $s['hours'] ) . '"><p class="description">' . esc_html__( 'Enter 0 for a session cookie that expires after at most 12 hours, or 1–720 for a fixed duration. Up to 12 recent confirmations are saved.', 'read-with-care-content-warnings' ) . '</p></td></tr>';
        foreach ( array( 'repeat' => __( 'Ask again after a warning changes', 'read-with-care-content-warnings' ), 'reset' => __( 'Show the “Hide this material” button', 'read-with-care-content-warnings' ), 'images' => __( 'Exclude restricted images from search engines', 'read-with-care-content-warnings' ),
            'public_sitemaps' => __( 'Allow access to XML sitemaps and their stylesheets through the theme login screen', 'read-with-care-content-warnings' ),
            'search_bots' => __( 'Allow verified Yandex crawlers (including the Yandex Advertising Network and Metrica), Google and Bing through the theme login screen', 'read-with-care-content-warnings' ) ) as $key => $label ) {
            echo '<tr><th>' . esc_html( $label ) . '</th><td><input type="checkbox" name="' . esc_attr( Read_With_Care_Storage::OPTION_SETTINGS ) . '[' . esc_attr( $key ) . ']" value="1" ' . checked( $s[ $key ], 1, false ) . '></td></tr>';
        }
        echo '</table><p>' . esc_html__( 'Saving these settings clears previous confirmations. Clicking the button is a self-declaration of age (self_declared). VK and external verification services are not connected.', 'read-with-care-content-warnings' ) . '</p>';
        submit_button();
        echo '</form><hr><h2>' . esc_html__( 'Caching and search engines', 'read-with-care-content-warnings' ) . '</h2><p>' . esc_html__( 'The public entry banner can be cached. WordPress checks consent and fills in each browser’s form before sending a private response. Configure any full-page cache or CDN to pass personalized requests through to WordPress.', 'read-with-care-content-warnings' ) . '</p>';
        echo '<p>' . esc_html__( 'Search engines can index the title and manual teaser. Anyone with a direct file URL can still open it. Robots rules limit crawling and do not control access.', 'read-with-care-content-warnings' ) . '</p>';
        /* translators: %d: number of posts with a warning. */
        echo '<p>' . sprintf( esc_html__( 'Posts with a warning: %d.', 'read-with-care-content-warnings' ), count( Read_With_Care_Media::index() ) ) . ' <a href="' . esc_url( home_url( '/robots.txt' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Check robots.txt', 'read-with-care-content-warnings' ) . '</a></p>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="read_with_care_rebuild">';
        wp_nonce_field( 'read_with_care_rebuild' );
        submit_button( __( 'Rebuild the media index and clear the cache', 'read-with-care-content-warnings' ), 'secondary', 'submit', false );
        echo '</form>';
        foreach ( Read_With_Care_Media::rules() as $host => $rules ) {
            echo '<h3>' . esc_html( $host ) . '</h3><p>' . ( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) === $host ? esc_html__( 'These rules are added to the virtual WordPress robots.txt file.', 'read-with-care-content-warnings' ) : esc_html__( 'External host: add these rules to its robots.txt or configure X-Robots-Tag on the file server.', 'read-with-care-content-warnings' ) ) . '</p>';
            echo '<textarea class="large-text code" rows="6" readonly>' . esc_textarea( "User-agent: *\n" . implode( "\n", $rules ) ) . '</textarea>';
        }
        echo '<p>' . esc_html__( 'Filename prefixes cover image sizes and WebP/AVIF copies. They may also match other files with the same prefix. CDNs that rename files need a read_with_care_restricted_media_urls adapter.', 'read-with-care-content-warnings' ) . '</p></div>';
    }

    public static function early_cache() {
        if ( ! defined( 'WP_CACHE' ) || ! WP_CACHE || ! is_file( WP_CONTENT_DIR . '/advanced-cache.php' ) ) { return ''; }
        if ( ! defined( 'BREEZE_ADVANCED_CACHE' ) || ! BREEZE_ADVANCED_CACHE || ! defined( 'BREEZE_VERSION' )
            || version_compare( BREEZE_VERSION, '2.6.6', '<' ) || is_multisite() ) { return 'unknown'; }
        // Breeze exits before reading its configuration on admin requests. Inspect
        // the same generated single-site settings that its frontend drop-in loads.
        $file = WP_CONTENT_DIR . '/breeze-config/breeze-config.php';
        if ( ! is_readable( $file ) ) { return 'unknown'; }
        $config = include $file;
        $options = $config['cache_options'] ?? array();
        if ( ! is_array( $options ) || ! array_key_exists( 'breeze-active', $options ) ) { return 'unknown'; }
        $active = filter_var( $options['breeze-active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
        $html = filter_var( $options['breeze-enable-html-cache'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
        if ( false === $active || false === $html ) { return ''; }
        return true === $active && true === $html ? 'breeze' : 'unknown';
    }

    public static function notices() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $cache = self::early_cache();
        if ( $cache ) {
            $message = 'breeze' === $cache
                ? __( 'Breeze has full-page HTML caching enabled. Keep Cache System on. For pages that depend on consent, turn off Cache Full Page HTML under File Optimization or configure exclusions before WordPress, then purge Breeze and Varnish.', 'read-with-care-content-warnings' )
                : __( 'An early WordPress page cache is configured. Check that pages requiring consent reach WordPress before a shared copy can be served. Purge older copies after changing the cache rules.', 'read-with-care-content-warnings' );
            echo '<div class="notice notice-warning"><p>Read With Care: ' . esc_html( $message ) . '</p></div>';
        }
        if ( file_exists( ABSPATH . 'robots.txt' ) ) {
            echo '<div class="notice notice-warning"><p>' . esc_html__( 'Read With Care detected a physical robots.txt that overrides the WordPress rules. Copy the rules from the Read With Care settings into that file.', 'read-with-care-content-warnings' ) . '</p></div>';
        }
        foreach ( Read_With_Care_Media::index() as $entry ) {
            if ( empty( $entry['ready'] ) ) {
                echo '<div class="notice notice-error"><p>' . esc_html__( 'The Read With Care media index is unavailable. Public media listings are temporarily closed and conservative robots rules apply to uploads. Rebuild the index in the Read With Care settings and check for database or adapter errors.', 'read-with-care-content-warnings' ) . '</p></div>';
                break;
            }
        }
    }

    public static function columns( $columns ) {
        $columns['read_with_care'] = __( 'Warning', 'read-with-care-content-warnings' );
        return $columns;
    }

    public static function column( $column, $id ) {
        if ( 'read_with_care' === $column ) {
            echo Read_With_Care_Access::restricted( $id ) ? '18+ · ' . esc_html( get_the_title( absint( get_post_meta( $id, Read_With_Care_Storage::META_WARNING, true ) ) ) ?: __( 'Default warning', 'read-with-care-content-warnings' ) ) : '—';
        }
    }

    public static function links( $links ) {
        array_unshift( $links, '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . Read_With_Care_Storage::POST_TYPE . '&page=read-with-care' ) ) . '">' . esc_html__( 'Settings', 'read-with-care-content-warnings' ) . '</a>' );
        return $links;
    }
}
