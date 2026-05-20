<?php

if (!defined('ABSPATH')) {
    exit();
}

function cbio_convert_images($file_path, $output_path, $format)
{
    try {
        if (!file_exists($file_path) || !is_readable($file_path)) {
            return false;
        }

        $quality_webp = (int) get_option('cbio_quality_webp', 80);
        $quality_avif = (int) get_option('cbio_quality_avif', 80);
        $quality_webp_png = (int) get_option('cbio_quality_webp_png', 85);
        $quality_avif_png = (int) get_option('cbio_quality_avif_png', 65);

        $image_info = getimagesize($file_path);
        $is_transparent = false;

        if ($image_info[2] === IMAGETYPE_PNG) {
            $img = @imagecreatefrompng($file_path);
            if ($img !== false) {
                $is_transparent = (bool) imagecolortransparent($img);
                imagedestroy($img);
            }
        }

        if (extension_loaded('gd')) {
            $image = null;
            switch ($image_info[2]) {
                case IMAGETYPE_JPEG:
                    $image = imagecreatefromjpeg($file_path);
                    break;
                case IMAGETYPE_PNG:
                    $image = imagecreatefrompng($file_path);
                    break;
                case IMAGETYPE_GIF:
                    $image = imagecreatefromgif($file_path);
                    break;
                default:
                    return false;
            }

            if (!$image) {
                return false;
            }

            $quality = $is_transparent ? ($format === 'webp' ? $quality_webp_png : $quality_avif_png) : ($format === 'webp' ? $quality_webp : $quality_avif);

            $result = false;
            if ($format === 'webp' && function_exists('imagewebp')) {
                $result = imagewebp($image, $output_path, $quality);
            } elseif ($format === 'avif' && function_exists('imageavif')) {
                $result = imageavif($image, $output_path, $quality);
            }

            imagedestroy($image);

            if ($result && get_option('cbio_remove_metadata', '0') === '1') {
                cbio_remove_image_metadata($output_path);
            }

            return $result;
        }

        if (extension_loaded('imagick')) {
            $imagick = new Imagick($file_path);
            $quality = $is_transparent ? ($format === 'webp' ? $quality_webp_png : $quality_avif_png) : ($format === 'webp' ? $quality_webp : $quality_avif);

            if ($format === 'webp') {
                $imagick->setOption('webp:method', '6');
                $imagick->setOption('webp:low-memory', 'true');
                $imagick->setOption('webp:alpha-compression', '1');
                $imagick->setImageCompressionQuality($quality);
            } elseif ($format === 'avif') {
                $imagick->setCompressionQuality($quality);
            }

            $imagick->setImageFormat($format);
            $result = $imagick->writeImage($output_path);
            $imagick->clear();
            $imagick->destroy();

            if ($result && get_option('cbio_remove_metadata', '0') === '1') {
                cbio_remove_image_metadata($output_path);
            }

            return $result;
        }

        return false;
    } catch (Exception $e) {
        return false;
    }
}

function cbio_convert_image($upload)
{
    $enable_conversion = get_option('cbio_enable_conversion', '1');
    if ($enable_conversion !== '1') {
        return $upload;
    }

    $convert_method = get_option('cbio_convert_method', 'server');
    if ($convert_method === 'browser') {
        return $upload;
    }

    $convert_format = get_option('cbio_convert_format', 'webp');
    $delete_original = get_option('cbio_delete_original', '0');
    $supported_types = ['image/jpeg', 'image/png', 'image/gif', 'image/heic', 'image/webp', 'image/avif'];

    if (!isset($upload['type']) || !in_array($upload['type'], $supported_types)) {
        return $upload;
    }

    $attachment_id = attachment_url_to_postid($upload['url']);

    if ($attachment_id && get_post_meta($attachment_id, '_cbio_optimized', true) === 'yes') {
        return $upload;
    }

    $file_path = $upload['file'];
    $extension = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));

    if ($extension === $convert_format && !in_array($extension, ['webp', 'avif'])) {
        if ($attachment_id) {
            update_post_meta($attachment_id, '_cbio_optimized', 'yes');
        }
        return $upload;
    }

    $dirname = pathinfo($file_path, PATHINFO_DIRNAME);
    $filename = pathinfo($file_path, PATHINFO_FILENAME);

    if (extension_loaded('imagick') || extension_loaded('gd')) {
        $unique_filename = wp_unique_filename($dirname, $filename . '.' . $convert_format);
        $output_path = $dirname . '/' . $unique_filename;
        $conversion_result = cbio_convert_images($file_path, $output_path, $convert_format);

        if ($conversion_result && file_exists($output_path) && filesize($output_path) > 0) {
            $upload['file'] = $output_path;
            $upload['url'] = str_replace(basename($upload['url']), basename($output_path), $upload['url']);
            $upload['type'] = 'image/' . $convert_format;

            if ($delete_original === '1' && file_exists($file_path)) {
                wp_delete_file($file_path);
            }

            $new_attachment_id = attachment_url_to_postid($upload['url']);
            if ($new_attachment_id) {
                update_post_meta($new_attachment_id, '_cbio_optimized', 'yes');
            }
        }
    }

    return $upload;
}
add_filter('wp_handle_upload', 'cbio_convert_image');

add_action('wp_ajax_get_all_image_ids', function () {
    check_ajax_referer('convert_webp_nonce', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Unauthorized', 'coding-bunny-image-optimizer-lite')]);
    }

    $args = [
        'post_type' => 'attachment',
        'post_status' => 'inherit',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'post_mime_type' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
    ];
    $ids = get_posts($args);

    wp_send_json_success(is_array($ids) ? $ids : []);
});

add_action('add_attachment', function ($post_ID) {
    if (get_post_type($post_ID) !== 'attachment') {
        return;
    }

    $file = get_attached_file($post_ID);
    if (!$file || !file_exists($file)) {
        return;
    }

    $accepted_exts = ['webp', 'avif'];
    $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if (in_array($extension, $accepted_exts)) {
        update_post_meta($post_ID, '_cbio_optimized', 'yes');
    }
});

add_filter('manage_upload_columns', function ($columns) {
    $columns['cbio_optimized'] = __('Status', 'coding-bunny-image-optimizer-lite');
    return $columns;
});

add_action(
    'manage_media_custom_column',
    function ($column_name, $post_id) {
        if ($column_name === 'cbio_optimized') {
            $is_optimized = get_post_meta($post_id, '_cbio_optimized', true);
            if ($is_optimized === 'yes') {
                echo '<span style="color:#34A853;">' . esc_html__('Optimized', 'coding-bunny-image-optimizer-lite') . '</span>';
            } else {
                echo '<span style="color:#EA4335;">' . esc_html__('Not Optimized', 'coding-bunny-image-optimizer-lite') . '</span>';
            }
        }
    },
    10,
    2
);

add_filter('manage_upload_sortable_columns', function ($columns) {
    $columns['cbio_optimized'] = 'cbio_optimized';
    return $columns;
});

add_action('pre_get_posts', function ($query) {
    if (!is_admin() || !$query->is_main_query()) {
        return;
    }
    if ($query->get('post_type') === 'attachment' && $query->get('orderby') === 'cbio_optimized') {
        $query->set('meta_key', '_cbio_optimized');
        $query->set('orderby', 'meta_value');
    }
});