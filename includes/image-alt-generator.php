<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function cbio_get_first_post_title_for_attachment($attachment_id, $deep_scan = false) {
    $cache_key = 'cbio_post_title_' . $attachment_id;
    $post_title = wp_cache_get($cache_key, 'cbio_alt_text');
    if (false === $post_title) {
        $posts = get_posts(array(
            'post_type' => 'any',
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'fields' => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            'meta_key' => '_thumbnail_id',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            'meta_value' => $attachment_id,
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false
        ));
        if (!empty($posts)) {
            $post = get_post($posts[0]);
            $post_title = $post ? $post->post_title : '';
            wp_cache_set($cache_key, $post_title, 'cbio_alt_text', HOUR_IN_SECONDS);
            return $post_title;
        }

        if ($deep_scan) {
            $file = get_post_meta($attachment_id, '_wp_attached_file', true);
            $filename = $file ? wp_basename($file) : '';
            if ($filename && strlen($filename) > 6) {
                $posts = get_posts(array(
                    'post_type' => 'any',
                    'post_status' => 'publish',
                    'posts_per_page' => 1,
                    's' => $filename,
                    'fields' => 'ids',
                    'no_found_rows' => true,
                    'update_post_meta_cache' => false,
                    'update_post_term_cache' => false
                ));
                if (!empty($posts)) {
                    $post = get_post($posts[0]);
                    $post_title = $post ? $post->post_title : '';
                    wp_cache_set($cache_key, $post_title, 'cbio_alt_text', HOUR_IN_SECONDS);
                    return $post_title;
                }
            }
        }

        $attachment = get_post($attachment_id);
        if ($attachment && $attachment->post_parent) {
            $parent = get_post($attachment->post_parent);
            if ($parent && 'publish' === $parent->post_status) {
                $post_title = $parent->post_title;
                wp_cache_set($cache_key, $post_title, 'cbio_alt_text', HOUR_IN_SECONDS);
                return $post_title;
            }
        }
        wp_cache_set($cache_key, '', 'cbio_alt_text', HOUR_IN_SECONDS);
    }
    return $post_title ? $post_title : '';
}

function cbio_generate_alt_from_filename( $filename ) {
    $filename_no_ext = preg_replace( '/\\.[^.]+$/', '', $filename );
    $filename_clean = str_replace( array( '-', '_' ), ' ', $filename_no_ext );
    $filename_clean = preg_replace( '/\s*\d+\s*/', ' ', $filename_clean );
    $filename_clean = preg_replace( '/\b(img|pic|thumb)\b/i', '', $filename_clean );
    $filename_clean = trim( preg_replace( '/\s+/', ' ', $filename_clean ) );
    $filename_clean = ucwords( strtolower( $filename_clean ) );
    return ! empty( $filename_clean ) ? $filename_clean : __( 'Image', 'coding-bunny-image-optimizer-lite' );
}

function cbio_get_sku_for_attachment( $attachment_id ) {
    $sku = '';
    $attachment = get_post( $attachment_id );
    if ( ! $attachment ) return $sku;
    $parent_id = $attachment->post_parent;
    if ( ! $parent_id ) return $sku;
    if ( ! function_exists( 'wc_get_product' ) ) return $sku;
    $product = wc_get_product( $parent_id );
    if ( $product ) $sku = $product->get_sku();
    return $sku;
}

function cbio_generate_alt_text_with_template( $attachment_id, $deep_scan = false ) {
    $template = get_option( 'cbio_alt_text_template', '{post_title}' );
    $attachment = get_post( $attachment_id );
    $file = get_post_meta( $attachment_id, '_wp_attached_file', true );
    $filename = $file ? wp_basename( $file ) : '';
    $post_title = cbio_get_first_post_title_for_attachment( $attachment_id, $deep_scan );
    $title = $attachment ? $attachment->post_title : '';
    if ( $title ) {
        $title = str_replace( array( '-', '_' ), ' ', $title );
        $title = ucwords( strtolower( $title ) );
    }
    $caption = $attachment ? $attachment->post_excerpt : '';
    $site_title = get_bloginfo( 'name' );
    $filename_clean = cbio_generate_alt_from_filename( $filename );
    $sku = cbio_get_sku_for_attachment( $attachment_id );

    $replacements = array(
        '{post_title}'  => $post_title,
        '{title}'       => $title,
        '{caption}'     => $caption,
        '{filename}'    => $filename_clean,
        '{site_title}'  => $site_title,
        '{sku}'         => $sku,
    );
    $alt_text = $template;
    foreach ( $replacements as $tag => $value ) {
        $alt_text = str_replace( $tag, $value, $alt_text );
    }
    $alt_text = trim( $alt_text );
    if ( empty( $alt_text ) ) $alt_text = $filename_clean;
    return esc_html( $alt_text );
}

function cbio_generate_alt_text( $attachment_id, $deep_scan = false, &$ai_error = null ) {
    $ai_error = null;
    if ( function_exists( 'cbio_ai_is_enabled' ) && cbio_ai_is_enabled() ) {
        $result = cbio_ai_generate_alt_text( $attachment_id );
        if ( ! is_wp_error( $result ) ) {
            return esc_html( $result );
        }
        $ai_error = new WP_Error(
            $result->get_error_code(),
            sprintf(
                /* translators: 1: attachment ID, 2: error message. */
                __( 'Image #%1$d: %2$s', 'coding-bunny-image-optimizer-lite' ),
                (int) $attachment_id,
                $result->get_error_message()
            )
        );
        cbio_ai_log_error( $ai_error );
    }
    return cbio_generate_alt_text_with_template( $attachment_id, $deep_scan );
}

function cbio_alt_protected_words() {
    $raw   = (string) get_option( 'cbio_alt_protected_words', '' );
    $words = array();
    foreach ( explode( ',', $raw ) as $word ) {
        $word = trim( function_exists( 'mb_strtolower' ) ? mb_strtolower( $word ) : strtolower( $word ) );
        if ( '' !== $word ) {
            $words[] = $word;
        }
    }
    return array_values( array_unique( $words ) );
}

function cbio_alt_is_protected( $attachment_id ) {
    $words = cbio_alt_protected_words();
    if ( empty( $words ) ) {
        return false;
    }
    $alt = trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
    if ( '' === $alt ) {
        return false;
    }
    $alt = function_exists( 'mb_strtolower' ) ? mb_strtolower( $alt ) : strtolower( $alt );
    foreach ( $words as $word ) {
        if ( false !== strpos( $alt, $word ) ) {
            return true;
        }
    }
    return false;
}

function cbio_alt_coverage_stats() {
    $stats = get_transient( 'cbio_alt_coverage' );
    if ( is_array( $stats ) ) {
        return $stats;
    }
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $total = (int) $wpdb->get_var( "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%'" );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $with_alt = (int) $wpdb->get_var(
        "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt' AND TRIM(m.meta_value) <> '' WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%'"
    );
    $stats = array(
        'total'    => $total,
        'with_alt' => min( $with_alt, $total ),
        'percent'  => $total ? (int) floor( ( min( $with_alt, $total ) / $total ) * 100 ) : 100,
    );
    set_transient( 'cbio_alt_coverage', $stats, 10 * MINUTE_IN_SECONDS );
    return $stats;
}

function cbio_alt_coverage_flush( $meta_id = 0, $object_id = 0, $meta_key = '' ) {
    if ( '' === $meta_key || '_wp_attachment_image_alt' === $meta_key ) {
        delete_transient( 'cbio_alt_coverage' );
    }
}
add_action( 'added_post_meta', 'cbio_alt_coverage_flush', 10, 3 );
add_action( 'updated_post_meta', 'cbio_alt_coverage_flush', 10, 3 );
add_action( 'deleted_post_meta', 'cbio_alt_coverage_flush', 10, 3 );
add_action( 'add_attachment', 'cbio_alt_coverage_flush', 1, 0 );
add_action( 'delete_attachment', 'cbio_alt_coverage_flush', 1, 0 );

function cbio_save_generated_alt( $attachment_id, $alt ) {
    $alt = trim( wp_strip_all_tags( html_entity_decode( (string) $alt, ENT_QUOTES, 'UTF-8' ) ) );
    if ( '' === $alt ) {
        return;
    }
    update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );

    $fields = array();
    if ( '1' === get_option( 'cbio_alt_update_title', '0' ) ) {
        $fields['post_title'] = $alt;
    }
    if ( '1' === get_option( 'cbio_alt_update_caption', '0' ) ) {
        $fields['post_excerpt'] = $alt;
    }
    if ( '1' === get_option( 'cbio_alt_update_description', '0' ) ) {
        $fields['post_content'] = $alt;
    }
    if ( ! empty( $fields ) ) {
        $fields['ID'] = (int) $attachment_id;
        wp_update_post( wp_slash( $fields ) );
    }
}

add_action( 'restrict_manage_posts', 'cbio_media_alt_filter_dropdown' );
function cbio_media_alt_filter_dropdown( $post_type ) {
    if ( 'attachment' !== $post_type ) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $current = isset( $_GET['cbio_alt'] ) ? sanitize_key( wp_unslash( $_GET['cbio_alt'] ) ) : '';
    echo '<label for="cbio-alt-filter" class="screen-reader-text">' . esc_html__( 'Filter by alt text', 'coding-bunny-image-optimizer-lite' ) . '</label>';
    echo '<select id="cbio-alt-filter" name="cbio_alt">';
    echo '<option value="">' . esc_html__( 'Any alt text', 'coding-bunny-image-optimizer-lite' ) . '</option>';
    echo '<option value="missing"' . selected( $current, 'missing', false ) . '>' . esc_html__( 'Without alt text', 'coding-bunny-image-optimizer-lite' ) . '</option>';
    echo '</select>';
}

add_action( 'pre_get_posts', 'cbio_media_alt_filter_query' );
function cbio_media_alt_filter_query( $query ) {
    if ( ! is_admin() || ! $query->is_main_query() ) {
        return;
    }
    global $pagenow;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( 'upload.php' !== $pagenow || empty( $_GET['cbio_alt'] ) || 'missing' !== sanitize_key( wp_unslash( $_GET['cbio_alt'] ) ) ) {
        return;
    }
    $meta_query   = (array) $query->get( 'meta_query' );
    $meta_query[] = array(
        'relation' => 'OR',
        array(
            'key'     => '_wp_attachment_image_alt',
            'compare' => 'NOT EXISTS',
        ),
        array(
            'key'     => '_wp_attachment_image_alt',
            'value'   => '',
            'compare' => '=',
        ),
    );
    $query->set( 'meta_query', $meta_query );
    $query->set( 'post_mime_type', 'image' );
}

add_filter( 'bulk_actions-upload', 'cbio_add_alt_bulk_action' );
function cbio_add_alt_bulk_action( $actions ) {
    $actions['cbio_generate_alt'] = __( 'Generate alt text', 'coding-bunny-image-optimizer-lite' );
    return $actions;
}

add_filter( 'handle_bulk_actions-upload', 'cbio_handle_alt_bulk_action', 10, 3 );
function cbio_handle_alt_bulk_action( $redirect, $action, $ids ) {
    if ( 'cbio_generate_alt' !== $action || ! current_user_can( 'upload_files' ) ) {
        return $redirect;
    }
    $use_ai = function_exists( 'cbio_ai_is_enabled' ) && cbio_ai_is_enabled();
    $count  = 0;
    $delay  = 5;
    foreach ( (array) $ids as $id ) {
        $id = absint( $id );
        if ( ! $id || 0 !== strpos( (string) get_post_mime_type( $id ), 'image/' ) || cbio_alt_is_protected( $id ) ) {
            continue;
        }
        if ( $use_ai ) {
            update_post_meta( $id, '_cbio_alt_pending_ai', '1' );
            update_post_meta( $id, '_cbio_alt_force', '1' );
            wp_schedule_single_event( time() + $delay, 'cbio_ai_alt_for_attachment', array( $id ) );
            $delay += 2;
        } else {
            cbio_save_generated_alt( $id, cbio_generate_alt_text_with_template( $id, true ) );
        }
        $count++;
    }
    if ( $use_ai && $count ) {
        spawn_cron();
    }
    return add_query_arg(
        array(
            'cbio_alt_done' => $count,
            'cbio_alt_ai'   => $use_ai ? 1 : 0,
        ),
        remove_query_arg( array( 'cbio_alt_done', 'cbio_alt_ai' ), $redirect )
    );
}

add_action( 'admin_notices', 'cbio_alt_bulk_action_notice' );
function cbio_alt_bulk_action_notice() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( ! isset( $_GET['cbio_alt_done'] ) ) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $count = absint( $_GET['cbio_alt_done'] );
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $ai = ! empty( $_GET['cbio_alt_ai'] );
    if ( $ai ) {
        /* translators: %d: number of images queued for AI alt text generation. */
        $message = sprintf( _n( '%d image queued for AI alt text generation. Reload the page in a few moments to see the result.', '%d images queued for AI alt text generation. Reload the page in a few moments to see the result.', $count, 'coding-bunny-image-optimizer-lite' ), $count );
    } else {
        /* translators: %d: number of images updated. */
        $message = sprintf( _n( 'Alt text generated for %d image.', 'Alt text generated for %d images.', $count, 'coding-bunny-image-optimizer-lite' ), $count );
    }
    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
}

add_filter( 'the_content', 'cbio_sync_alt_text_in_content', 20 );
function cbio_sync_alt_text_in_content( $content ) {
    if ( is_admin() || '' === (string) $content || false === stripos( $content, '<img' ) ) {
        return $content;
    }
    if ( '1' !== get_option( 'cbio_alt_sync_content', '1' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
        return $content;
    }

    $tags    = new WP_HTML_Tag_Processor( $content );
    $changed = false;
    while ( $tags->next_tag( 'img' ) ) {
        $alt = $tags->get_attribute( 'alt' );
        if ( is_string( $alt ) && '' !== trim( $alt ) ) {
            continue;
        }
        $class = (string) $tags->get_attribute( 'class' );
        if ( ! preg_match( '/\bwp-image-(\d+)\b/', $class, $match ) ) {
            continue;
        }
        $attachment_alt = get_post_meta( (int) $match[1], '_wp_attachment_image_alt', true );
        if ( '' !== (string) $attachment_alt ) {
            $tags->set_attribute( 'alt', wp_strip_all_tags( $attachment_alt ) );
            $changed = true;
        }
    }

    return $changed ? $tags->get_updated_html() : $content;
}

add_action( 'wp_ajax_cbio_generate_bulk_alt_text', 'cbio_generate_bulk_alt_text_callback_batch' );
function cbio_generate_bulk_alt_text_callback_batch() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied', 'coding-bunny-image-optimizer-lite' ) ) );
    }
    check_ajax_referer( 'cbio_generate_bulk_alt_text', 'nonce' );

    $force_overwrite = '1' === get_option( 'cbio_force_overwrite_alt_text', '0' );
    $use_ai = function_exists( 'cbio_ai_is_enabled' ) && cbio_ai_is_enabled();

    $progress_key = 'cbio_bulk_alt_progress_' . get_current_user_id();
    $progress = get_transient($progress_key);

    if ( ! is_array($progress) || !isset($progress['batch_index']) ) {
        // Calculate (and cache) total images just once at the beginning
        $count_query = new WP_Query(array(
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'post_mime_type' => 'image',
            'fields'         => 'ids',
            'posts_per_page' => 1,
            'no_found_rows'  => false,
        ));
        $total_images = $count_query->found_posts;
        $progress = array(
            'batch_index' => 0,
            'updated'     => 0,
            'total'       => $total_images,
            'batch_size'  => $use_ai ? 2 : 50,
            'ai_errors'   => 0,
        );
    }

    $batch_size = isset( $progress['batch_size'] ) ? max( 1, intval( $progress['batch_size'] ) ) : 50;
    $ai_errors  = isset( $progress['ai_errors'] ) ? intval( $progress['ai_errors'] ) : 0;

    $batch_index = intval($progress['batch_index']);
    $updated = intval($progress['updated']);
    $total_images = intval($progress['total']);

    $args = array(
        'post_type'      => 'attachment',
        'post_status'    => 'inherit',
        'post_mime_type' => 'image',
        'fields'         => 'ids',
        'posts_per_page' => $batch_size,
        'offset'         => $batch_index * $batch_size,
        'no_found_rows'  => true,
    );
    $attachments = get_posts( $args );

    foreach ( $attachments as $attachment_id ) {
        $alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
        if ( ( $force_overwrite || empty( $alt ) ) && ! cbio_alt_is_protected( $attachment_id ) ) {
            $auto_alt = cbio_generate_alt_text( $attachment_id, false, $ai_error );
            if ( $ai_error ) {
                $ai_errors++;
            }
            if ( ! empty( $auto_alt ) ) {
                cbio_save_generated_alt( $attachment_id, $auto_alt );
                $updated++;
            }
        }
    }

    $progress['batch_index']++;
    $progress['updated'] = $updated;
    $progress['ai_errors'] = $ai_errors;

    $done = false;
    if ( count($attachments) < $batch_size || ( $progress['batch_index'] * $batch_size ) >= $total_images ) {
        $done = true;
        delete_transient($progress_key);
    } else {
        set_transient($progress_key, $progress, 30 * MINUTE_IN_SECONDS);
    }

    wp_send_json_success( array(
        'updated'    => $updated,
        'progress'   => $total_images ? min( 100, intval( round( ( ( $progress['batch_index'] * $batch_size ) / $total_images ) * 100 ) ) ) : 100,
        'completed'  => $done,
        'batch_total'=> $total_images,
        'ai_errors'  => $ai_errors,
    ));
}

add_action( 'wp_ajax_cbio_generate_alt_text_single', 'cbio_generate_alt_text_single_callback' );
function cbio_generate_alt_text_single_callback() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied', 'coding-bunny-image-optimizer-lite' ) ) );
    }
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'cbio_generate_alt_text_single' ) ) {
        wp_send_json_error( array( 'message' => __( 'Invalid nonce', 'coding-bunny-image-optimizer-lite' ) ) );
    }
    $attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
    if ( ! $attachment_id ) {
        wp_send_json_error( array( 'message' => __( 'No attachment ID', 'coding-bunny-image-optimizer-lite' ) ) );
    }
    if ( cbio_alt_is_protected( $attachment_id ) ) {
        wp_send_json_error( array( 'message' => __( 'The current alt text contains a protected word, so it was not replaced.', 'coding-bunny-image-optimizer-lite' ) ) );
    }
    $auto_alt = cbio_generate_alt_text( $attachment_id, true, $ai_error );
    cbio_save_generated_alt( $attachment_id, $auto_alt );
    wp_cache_delete( 'cbio_post_title_' . $attachment_id, 'cbio_alt_text' );
    $response = array( 'alt' => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
    if ( $ai_error ) {
        $response['warning'] = sprintf(
            /* translators: %s: error message returned by the AI service. */
            __( 'AI generation failed, the template was used instead: %s', 'coding-bunny-image-optimizer-lite' ),
            $ai_error->get_error_message()
        );
    }
    wp_send_json_success( $response );
}

add_action( 'add_attachment', 'cbio_generate_auto_alt_text_for_image' );
function cbio_generate_auto_alt_text_for_image( $post_ID ) {
    if ( defined('WP_CLI') && WP_CLI ) return;
    if ( function_exists('wp_doing_cron') && wp_doing_cron() ) return;

    $enable_auto_alt_text = get_option( 'cbio_enable_auto_alt_text', '0' );
    if ( '1' !== $enable_auto_alt_text ) return;
    $force_overwrite = '1' === get_option( 'cbio_force_overwrite_alt_text', '0' );
    $attachment = get_post( $post_ID );
    if ( ! $attachment || 'attachment' !== $attachment->post_type ) return;
    $mimetype = get_post_mime_type( $post_ID );
    if ( 0 !== strpos( $mimetype, 'image/' ) ) return;
    $alt = get_post_meta( $post_ID, '_wp_attachment_image_alt', true );
    if ( ! empty( $alt ) && ! $force_overwrite ) return;
    if ( function_exists( 'cbio_ai_is_enabled' ) && cbio_ai_is_enabled() ) {
        update_post_meta( $post_ID, '_cbio_alt_pending_ai', '1' );
        wp_schedule_single_event( time() + 10, 'cbio_ai_alt_for_attachment', array( (int) $post_ID ) );
        return;
    }
    $auto_alt = cbio_generate_alt_text_with_template( $post_ID, true );
    cbio_save_generated_alt( $post_ID, $auto_alt );
    wp_cache_delete( 'cbio_post_title_' . $post_ID, 'cbio_alt_text' );
}

add_filter( 'manage_upload_columns', 'cbio_add_alt_text_column' );
function cbio_add_alt_text_column( $columns ) {
    $columns['cbio_alt_text'] = __( 'Alt Text', 'coding-bunny-image-optimizer-lite' );
    return $columns;
}

add_action( 'manage_media_custom_column', 'cbio_display_alt_text_column', 10, 2 );
function cbio_display_alt_text_column( $column_name, $post_id ) {
    if ( 'cbio_alt_text' === $column_name ) {
        $alt = get_post_meta( $post_id, '_wp_attachment_image_alt', true );
        if ( ! $alt ) {
            $alt = '<em>' . __( '(not set)', 'coding-bunny-image-optimizer-lite' ) . '</em>';
        }
        echo '<button class="cbio-generate-alt-btn button-primary" type="button" data-attachment-id="' . esc_attr( $post_id ) . '" style="margin-bottom:4px;">'
            . esc_html__( 'Generate ALT TEXT', 'coding-bunny-image-optimizer-lite' ) . '</button><br/>';
        echo '<span class="cbio-alt-text-display" id="cbio-alt-text-' . esc_attr( $post_id ) . '">' . wp_kses_post( $alt ) . '</span>';
    }
}

add_action( 'admin_enqueue_scripts', 'cbio_enqueue_alt_text_generator_script' );
function cbio_enqueue_alt_text_generator_script( $hook ) {
    if ( 'upload.php' !== $hook && false === strpos( $hook, 'coding-bunny-image-optimizer' ) ) return;
    $js_path = plugin_dir_url( dirname( __FILE__ ) ) . 'assets/js/image-alt-generator.js';
    wp_enqueue_script( 'image-alt-generator', $js_path, array(), CBIO_VERSION, true );
    wp_localize_script(
        'image-alt-generator',
        'cbioAltColumn',
        array(
            'nonce'    => wp_create_nonce( 'cbio_generate_alt_text_single' ),
            'ajax_url' => admin_url( 'admin-ajax.php' ),
        )
    );
    wp_localize_script(
        'image-alt-generator',
        'cbioAltTextAjax',
        array(
            'nonce' => wp_create_nonce( 'cbio_generate_bulk_alt_text' ),
            'i18n' => array(
                'confirm'    => __('Generate alt text for all images that do not have it?', 'coding-bunny-image-optimizer-lite'),
                'generating' => __('Generating...', 'coding-bunny-image-optimizer-lite'),
                'generated'  => __('Alt text generated for', 'coding-bunny-image-optimizer-lite'),
                'images'     => __('images.', 'coding-bunny-image-optimizer-lite'),
                'error'      => __('Error generating alt text.', 'coding-bunny-image-optimizer-lite'),
                'confirmAi'  => __('Generate alt text with AI for all images that do not have it? Each image is a separate request billed by your AI provider.', 'coding-bunny-image-optimizer-lite'),
                'aiErrors'   => __('AI errors (template used instead):', 'coding-bunny-image-optimizer-lite'),
                'testing'    => __('Testing...', 'coding-bunny-image-optimizer-lite'),
                'testOk'     => __('Connection OK. Alt text generated for the latest image:', 'coding-bunny-image-optimizer-lite'),
                'loadingModels' => __('Loading models...', 'coding-bunny-image-optimizer-lite'),
                'modelsFound'   => __('models available. Click the Model field to choose.', 'coding-bunny-image-optimizer-lite'),
                'saveFirst'     => __('Save the settings with the new service and key first.', 'coding-bunny-image-optimizer-lite'),
            ),
            'useAi'     => function_exists( 'cbio_ai_is_enabled' ) && cbio_ai_is_enabled(),
            'testNonce' => wp_create_nonce( 'cbio_ai_test_connection' ),
        )
    );
}