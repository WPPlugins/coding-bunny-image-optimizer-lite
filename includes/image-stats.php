<?php

if (!defined('ABSPATH')) {
    exit;
}

function cbio_get_image_stats() {
    $args = array(
        'post_type'      => 'attachment',
        'post_mime_type' => 'image',
        'post_status'    => 'inherit',
        'fields'         => 'ids',
        'posts_per_page' => -1,
        'no_found_rows'  => true,
        'update_post_term_cache' => false,
        'update_post_meta_cache' => false,
    );

    $attachment_ids = get_posts($args);
    $total_size = 0;
    $optimized_count = 0;
    $image_counts = array(
        'jpeg' => 0,
        'png'  => 0,
        'gif'  => 0,
        'webp' => 0,
        'avif' => 0,
        'svg'  => 0,
    );
    $traditional_size = 0;

    foreach ($attachment_ids as $attachment_id) {
        $file_path = get_attached_file($attachment_id);

        if ($file_path && file_exists($file_path)) {
            $file_size = filesize($file_path);
            $total_size += $file_size;

            $file_info = wp_check_filetype($file_path);
            $mime_type = $file_info['type'];
            cbio_process_image_mime_type($mime_type, $image_counts);

            if (in_array($mime_type, ['image/webp', 'image/avif', 'image/svg+xml'])) {
                $optimized_count++;
            }
            if (in_array($mime_type, ['image/jpeg', 'image/png', 'image/gif'])) {
                $traditional_size += $file_size;
            }

            $base_dir = dirname($file_path);
            $base_name = wp_basename($file_path);
            $base_name_no_ext = preg_replace('/\.[^.]+$/', '', $base_name);

            $dir_files = glob($base_dir . '/' . $base_name_no_ext . '*');
            foreach ($dir_files as $intermediate_file_path) {
                if ($intermediate_file_path === $file_path || !file_exists($intermediate_file_path)) {
                    continue;
                }
                $intermediate_file_size = filesize($intermediate_file_path);
                $total_size += $intermediate_file_size;

                $intermediate_file_info = wp_check_filetype($intermediate_file_path);
                $intermediate_mime_type = $intermediate_file_info['type'];

                cbio_process_image_mime_type($intermediate_mime_type, $image_counts);

                if (in_array($intermediate_mime_type, ['image/webp', 'image/avif', 'image/svg+xml'])) {
                    $optimized_count++;
                }
                if (in_array($intermediate_mime_type, ['image/jpeg', 'image/png', 'image/gif'])) {
                    $traditional_size += $intermediate_file_size;
                }
            }
        }
    }

    $total_count = array_sum($image_counts);
    $optimized_percentage = ($total_count > 0) ? ($optimized_count / $total_count) * 100 : 0;
    $estimated_optimized_size = $traditional_size * 0.4;
    $estimated_saving = ($traditional_size - $estimated_optimized_size) / (1024 * 1024);

    return array(
        'total_count'          => $total_count,
        'total_size'           => $total_size / (1024 * 1024),
        'image_counts'         => $image_counts,
        'optimized_percentage' => $optimized_percentage,
        'estimated_saving'     => $estimated_saving,
        'last_updated'         => time(),
    );
}

function cbio_update_image_stats() {
    $stats = cbio_get_image_stats();
    set_transient('cbio_image_stats', $stats, 365 * DAY_IN_SECONDS);
    return $stats;
}

function cbio_get_cached_image_stats() {
    $stats = get_transient('cbio_image_stats');
    return ($stats !== false) ? $stats : null;
}

function cbio_process_image_mime_type($mime_type, &$image_counts) {
    if (empty($mime_type) || strpos($mime_type, 'image/') !== 0) {
        return false;
    }
    $format_map = [
        'image/jpeg' => 'jpeg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
        'image/svg+xml' => 'svg'
    ];
    if (isset($format_map[$mime_type])) {
        $image_counts[$format_map[$mime_type]]++;
        return true;
    }
    return false;
}

function cbio_ajax_update_image_stats() {
    if (!current_user_can('manage_options') || !check_ajax_referer('cbio_update_image_stats', 'nonce', false)) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }
    ignore_user_abort(true);
    set_time_limit(0);
    $stats = cbio_update_image_stats();
    wp_send_json_success([
        'stats' => $stats,
        'message' => 'Image statistics updated successfully.',
    ]);
}
add_action('wp_ajax_cbio_update_image_stats', 'cbio_ajax_update_image_stats');