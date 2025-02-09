<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function cbio_lite_get_image_stats() {
	$args = array(
		'post_type'      => 'attachment',
		'post_mime_type' => 'image',
		'post_status'    => 'inherit',
		'posts_per_page' => -1,
	);

	$query = new WP_Query( $args );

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

	foreach ( $query->posts as $attachment ) {
		$file_path = get_attached_file( $attachment->ID );

		if ( file_exists( $file_path ) ) {
			$file_size = filesize( $file_path );
			$total_size += $file_size;

			$mime_type = mime_content_type( $file_path );
			switch ( $mime_type ) {
				case 'image/jpeg':
				$image_counts['jpeg']++;
				break;
				case 'image/png':
				$image_counts['png']++;
				break;
				case 'image/gif':
				$image_counts['gif']++;
				break;
				case 'image/webp':
				$image_counts['webp']++;
				break;
				case 'image/avif':
				$image_counts['avif']++;
				break;
				case 'image/svg+xml':
				$image_counts['svg']++;
				break;
			}

			if ( in_array( $mime_type, ['image/webp', 'image/avif', 'image/svg+xml'] ) ) {
				$optimized_count++;
			}

			$meta_data = wp_get_attachment_metadata( $attachment->ID );
			if ( isset( $meta_data['sizes'] ) && is_array( $meta_data['sizes'] ) ) {
				foreach ( $meta_data['sizes'] as $size ) {
					$intermediate_file_path = path_join( dirname( $file_path ), $size['file'] );
					if ( file_exists( $intermediate_file_path ) ) {
						$intermediate_file_size = filesize( $intermediate_file_path );
						$total_size += $intermediate_file_size;

						$intermediate_mime_type = mime_content_type( $intermediate_file_path );
						switch ( $intermediate_mime_type ) {
							case 'image/jpeg':
							$image_counts['jpeg']++;
							break;
							case 'image/png':
							$image_counts['png']++;
							break;
							case 'image/gif':
							$image_counts['gif']++;
							break;
							case 'image/webp':
							$image_counts['webp']++;
							break;
							case 'image/avif':
							$image_counts['avif']++;
							break;
							case 'image/svg+xml':
							$image_counts['svg']++;
							break;
						}
					}
				}
			}
		}
	}

	$optimized_percentage = ( $query->found_posts > 0 ) ? ( $optimized_count / $query->found_posts ) * 100 : 0;

	return array(
		'total_count' => array_sum($image_counts),
		'total_size'  => $total_size / ( 1024 * 1024 ),
		'image_counts' => $image_counts,
		'optimized_percentage' => $optimized_percentage,
	);
}

function cbio_lite_get_cached_image_stats() {
	$stats = get_transient('cbio_lite_image_stats');

	if (false === $stats) {
		$stats = cbio_lite_get_image_stats();

		set_transient('cbio_lite_image_stats', $stats, 12 * HOUR_IN_SECONDS);
	}

	return $stats;
}

function cbio_lite_update_image_stats() {
	$stats = cbio_lite_get_image_stats();
	set_transient('cbio_lite_image_stats', $stats, 12 * HOUR_IN_SECONDS);
}

if (!wp_next_scheduled('cbio_lite_update_image_stats')) {
	wp_schedule_event(time(), 'twicedaily', 'cbio_lite_update_image_stats');
}

add_action('cbio_lite_update_image_stats', 'cbio_lite_update_image_stats');