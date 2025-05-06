<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Retrieves statistics about the images in the WordPress Media Library.
 * Calculates the total number of images, total size, counts by format type (e.g., JPEG, PNG), 
 * and the percentage of optimized images (e.g., WebP, AVIF, SVG).
 *
 * @return array An associative array containing statistics: 
 *               'total_count', 'total_size' (in MB), 'image_counts' (by format), and 'optimized_percentage'.
 */

function cbio_get_image_stats() {
    $args = array(
        'post_type'      => 'attachment',
        'post_mime_type' => 'image',
        'post_status'    => 'inherit',
        'posts_per_page' => -1,
    );

    $query = new WP_Query($args);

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

    foreach ($query->posts as $attachment) {
        $file_path = get_attached_file($attachment->ID);

        if (file_exists($file_path)) {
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
        'total_count' => $total_count,
        'total_size'  => $total_size / (1024 * 1024),
        'image_counts' => $image_counts,
        'optimized_percentage' => $optimized_percentage,
        'estimated_saving' => $estimated_saving,
    );
}

/**
 * Processes the MIME type of an image and increments the appropriate format counter.
 * Updates the provided image counts array based on the MIME type.
 *
 * @param string $mime_type The MIME type of the image (e.g., 'image/jpeg').
 * @param array  &$image_counts A reference to the image counts array to update.
 * @return bool True if the MIME type is valid and processed, false otherwise.
 */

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

/**
 * Retrieves cached image statistics if available.
 * If no cached statistics are found, regenerates the statistics and caches them for 12 hours.
 *
 * @return array An associative array of image statistics.
 */

function cbio_get_cached_image_stats() {
    $stats = get_transient('cbio_image_stats');

    if (false === $stats) {
        $stats = cbio_get_image_stats();
        set_transient('cbio_image_stats', $stats, 12 * HOUR_IN_SECONDS);
    }

    return $stats;
}

/**
 * Updates the image statistics by recalculating them.
 * Saves the updated statistics in a transient cache for 12 hours.
 */

function cbio_update_image_stats() {
    $stats = cbio_get_image_stats();
    set_transient('cbio_image_stats', $stats, 12 * HOUR_IN_SECONDS);
}

/**
 * Updates image statistics incrementally when a new attachment is added.
 * This is triggered by the 'add_attachment' WordPress action.
 *
 * @param int $attachment_id The ID of the newly added attachment.
 */

function cbio_incremental_update_image_stats($attachment_id) {
    cbio_update_image_stats();
}

if (!wp_next_scheduled('cbio_update_image_stats')) {
    wp_schedule_event(time(), 'twicedaily', 'cbio_update_image_stats');
}

add_action('cbio_update_image_stats', 'cbio_update_image_stats');
add_action('add_attachment', 'cbio_incremental_update_image_stats');