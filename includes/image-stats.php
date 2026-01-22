<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $cbio_image_stats_group;
$cbio_image_stats_group = 'cbio_optimizer';

function cbio_get_image_stats( $include_sizes_from_disk = false ) {
	global $cbio_image_stats_group;

	$cache_key = $include_sizes_from_disk ? 'cbio_image_stats_full' : 'cbio_image_stats_light';

	$cached = wp_cache_get( $cache_key, $cbio_image_stats_group );
	if ( false !== $cached && is_array( $cached ) ) {
		return $cached;
	}

	$cached = get_transient( $cache_key );
	if ( false !== $cached && is_array( $cached ) ) {
		wp_cache_set( $cache_key, $cached, $cbio_image_stats_group, $include_sizes_from_disk ? DAY_IN_SECONDS : HOUR_IN_SECONDS );
		return $cached;
	}

	$persist_key = $include_sizes_from_disk ? 'cbio_image_stats_persistent' : 'cbio_image_stats_persistent_light';
	$persist     = get_option( $persist_key, false );
	if ( false !== $persist && is_array( $persist ) ) {
		wp_cache_set( $cache_key, $persist, $cbio_image_stats_group, HOUR_IN_SECONDS );
		set_transient( $cache_key, $persist, HOUR_IN_SECONDS );
		return $persist;
	}

	$stats = cbio_compute_image_stats( $include_sizes_from_disk );

	wp_cache_set( $cache_key, $stats, $cbio_image_stats_group, $include_sizes_from_disk ? DAY_IN_SECONDS : HOUR_IN_SECONDS );
	set_transient( $cache_key, $stats, $include_sizes_from_disk ? DAY_IN_SECONDS : HOUR_IN_SECONDS );

	return $stats;
}

function cbio_compute_image_stats( $include_sizes_from_disk = false ) {
	global $wpdb;

	$cache_group        = 'cbio_optimizer';
	$counts_cache_key   = 'cbio_image_stats_db_counts';
	$counts_cache_ttl   = HOUR_IN_SECONDS;
	
	$counts = wp_cache_get( $counts_cache_key, $cache_group );
	if ( false === $counts ) {
		$counts = get_transient( $counts_cache_key );
		if ( false === $counts ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$total_count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(ID) FROM {$wpdb->posts}
					 WHERE post_type = %s
					   AND post_status = %s
					   AND post_mime_type LIKE %s",
					'attachment',
					'inherit',
					'image/%'
				)
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$optimized_count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(DISTINCT p.ID)
					 FROM {$wpdb->posts} p
					 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
					 WHERE p.post_type = %s
					   AND p.post_status = %s
					   AND p.post_mime_type LIKE %s
					   AND pm.meta_key = %s
					   AND pm.meta_value = %s",
					'attachment',
					'inherit',
					'image/%',
					'_cbio_optimized',
					'yes'
				)
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$svg_count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(ID) FROM {$wpdb->posts}
					 WHERE post_type = %s
					   AND post_status = %s
					   AND post_mime_type = %s",
					'attachment',
					'inherit',
					'image/svg+xml'
				)
			);

			$counts = array(
				'total_count'       => $total_count,
				'optimized_count'   => $optimized_count + $svg_count,
				'svg_count'         => $svg_count,
			);

			set_transient( $counts_cache_key, $counts, $counts_cache_ttl );
			wp_cache_set( $counts_cache_key, $counts, $cache_group, $counts_cache_ttl );
		} else {
			wp_cache_set( $counts_cache_key, $counts, $cache_group, $counts_cache_ttl );
		}
	}
	$total_count       = (int) $counts['total_count'];
	$optimized_count   = (int) $counts['optimized_count'];

	$optimized_percentage = ( $total_count > 0 ) ? ( $optimized_count / $total_count ) * 100 : 0;

	$total_size_mb       = null;
	$optimizable_size_mb = null;
	if ( $include_sizes_from_disk ) {
		$total_size       = cbio_calculate_all_uploads_images_size();
		$optimizable_size = cbio_calculate_unoptimized_traditional_images_size();

		$total_size_mb       = (float) round( $total_size / ( 1024 * 1024 ), 2 );
		$optimizable_size_mb = (float) round( $optimizable_size / ( 1024 * 1024 ), 2 );
	}

	return array(
		'total_count'            => $total_count,
		'total_size_mb'          => $total_size_mb,
		'optimized_count'        => $optimized_count,
		'optimized_percentage'   => (float) round( $optimized_percentage, 2 ),
		'optimizable_size_mb'    => $optimizable_size_mb,
	);
}

function cbio_calculate_all_uploads_images_size() {
	$cache_key = 'cbio_all_images_size';
	$cached    = wp_cache_get( $cache_key, 'cbio_optimizer' );
	if ( false !== $cached && is_numeric( $cached ) ) {
		return (int) $cached;
	}

	$trans = get_transient( $cache_key );
	if ( false !== $trans && is_numeric( $trans ) ) {
		wp_cache_set( $cache_key, (int) $trans, 'cbio_optimizer', DAY_IN_SECONDS );
		return (int) $trans;
	}

	$upload_dir   = wp_get_upload_dir();
	$uploads_path = $upload_dir['basedir'];

	$total_size = 0;
	if ( ! is_dir( $uploads_path ) ) {
		return 0;
	}

	$allowed_exts = array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg' );

	$rii = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $uploads_path, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $rii as $file ) {
		if ( $file->isDir() ) {
			continue;
		}
		$ext = strtolower( $file->getExtension() );
		if ( in_array( $ext, $allowed_exts, true ) ) {
			$total_size += $file->getSize();
		}
	}

	set_transient( $cache_key, $total_size, DAY_IN_SECONDS );
	wp_cache_set( $cache_key, $total_size, 'cbio_optimizer', DAY_IN_SECONDS );

	return $total_size;
}

function cbio_calculate_unoptimized_traditional_images_size() {
	global $wpdb;

	$cache_key = 'cbio_optimizable_images_size';
	$cached    = wp_cache_get( $cache_key, 'cbio_optimizer' );
	if ( false !== $cached && is_numeric( $cached ) ) {
		return (int) $cached;
	}

	$trans = get_transient( $cache_key );
	if ( false !== $trans && is_numeric( $trans ) ) {
		wp_cache_set( $cache_key, (int) $trans, 'cbio_optimizer', DAY_IN_SECONDS );
		return (int) $trans;
	}

	$upload_dir   = wp_get_upload_dir();
	$uploads_path = $upload_dir['basedir'];
	$total_size   = 0;

	if ( ! is_dir( $uploads_path ) ) {
		return 0;
	}

	$optimized_ids_cache_key = 'cbio_optimized_ids';
	$optimized_ids = wp_cache_get( $optimized_ids_cache_key, 'cbio_optimizer' );
	if ( false === $optimized_ids ) {
		$optimized_ids = get_transient( $optimized_ids_cache_key );
		if ( false === $optimized_ids ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$optimized_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT post_id
					 FROM {$wpdb->postmeta}
					 WHERE meta_key = %s AND meta_value = %s",
					'_cbio_optimized',
					'yes'
				)
			);
			if ( ! is_array( $optimized_ids ) ) {
				$optimized_ids = array();
			}
			$optimized_ids = array_map( 'intval', $optimized_ids );
			set_transient( $optimized_ids_cache_key, $optimized_ids, DAY_IN_SECONDS );
			wp_cache_set( $optimized_ids_cache_key, $optimized_ids, 'cbio_optimizer', DAY_IN_SECONDS );
		} else {
			wp_cache_set( $optimized_ids_cache_key, $optimized_ids, 'cbio_optimizer', DAY_IN_SECONDS );
		}
	}

	$attached_map_cache_key = 'cbio_attached_file_map';
	$attached_map = wp_cache_get( $attached_map_cache_key, 'cbio_optimizer' );
	if ( false === $attached_map ) {
		$attached_map = get_transient( $attached_map_cache_key );
		if ( false === $attached_map ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s",
					'_wp_attached_file'
				),
				ARRAY_A
			);

			$attached_map = array();
			if ( $rows ) {
				foreach ( $rows as $r ) {
					$val = (string) $r['meta_value'];
					$key = ltrim( str_replace( '\\', '/', $val ), '/\\' );
					$attached_map[ $key ] = (int) $r['post_id'];
				}
			}

			set_transient( $attached_map_cache_key, $attached_map, DAY_IN_SECONDS );
			wp_cache_set( $attached_map_cache_key, $attached_map, 'cbio_optimizer', DAY_IN_SECONDS );
		} else {
			wp_cache_set( $attached_map_cache_key, $attached_map, 'cbio_optimizer', DAY_IN_SECONDS );
		}
	}

	$allowed_exts = array( 'jpg', 'jpeg', 'png', 'gif' );

	$rii = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $uploads_path, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $rii as $file ) {
		if ( $file->isDir() ) {
			continue;
		}
		$ext = strtolower( $file->getExtension() );
		if ( ! in_array( $ext, $allowed_exts, true ) ) {
			continue;
		}

		$rel_path = ltrim( str_replace( $uploads_path, '', $file->getPathname() ), '/\\' );
		$rel_path = str_replace( '\\', '/', $rel_path );

		$id = 0;
		if ( isset( $attached_map[ $rel_path ] ) ) {
			$id = (int) $attached_map[ $rel_path ];
		}

		if ( $id && in_array( $id, $optimized_ids, true ) ) {
			continue;
		}

		$total_size += $file->getSize();
	}

	set_transient( $cache_key, $total_size, DAY_IN_SECONDS );
	wp_cache_set( $cache_key, $total_size, 'cbio_optimizer', DAY_IN_SECONDS );

	return $total_size;
}

function cbio_update_image_stats() {
	$lock_key      = 'cbio_image_stats_lock';
	$lock_ttl      = 15 * MINUTE_IN_SECONDS;
	$cache_group   = 'cbio_optimizer';
	$transient_ttl = DAY_IN_SECONDS;

	if ( get_transient( $lock_key ) ) {
		$cached = get_transient( 'cbio_image_stats_light' );
		if ( $cached !== false && is_array( $cached ) ) {
			$cached['scan_skipped_due_to_lock'] = true;
			return $cached;
		}
		$light = cbio_compute_image_stats( false );
		$light['scan_skipped_due_to_lock'] = true;
		return $light;
	}

	set_transient( $lock_key, time(), $lock_ttl );

	try {
		$stats = cbio_compute_image_stats( true );

		wp_cache_set( 'cbio_image_stats_full', $stats, $cache_group, $transient_ttl );
		set_transient( 'cbio_image_stats_full', $stats, $transient_ttl );

		wp_cache_set( 'cbio_image_stats_light', $stats, $cache_group, HOUR_IN_SECONDS );
		set_transient( 'cbio_image_stats_light', $stats, HOUR_IN_SECONDS );

		update_option( 'cbio_image_stats_persistent', $stats );
		update_option( 'cbio_total_images_persistent', (int) $stats['total_count'] );
		update_option( 'cbio_stats_last_updated', time() );

		update_option( 'cbio_image_stats_persistent_light', $stats );
	} finally {
		delete_transient( $lock_key );
	}

	return $stats;
}

function cbio_get_cached_image_stats() {
	$stats = get_transient( 'cbio_image_stats_light' );
	if ( $stats !== false && is_array( $stats ) ) {
		return $stats;
	}

	$persist = get_option( 'cbio_image_stats_persistent', false );
	if ( false !== $persist && is_array( $persist ) ) {
		return $persist;
	}

	$light = cbio_compute_image_stats( false );

	if ( is_array( $light ) ) {
		set_transient( 'cbio_image_stats_light', $light, HOUR_IN_SECONDS );
		wp_cache_set( 'cbio_image_stats_light', $light, 'cbio_optimizer', HOUR_IN_SECONDS );
		update_option( 'cbio_image_stats_persistent_light', $light );
	}

	return $light;
}

function cbio_ajax_update_image_stats() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
	}

	if ( ! check_ajax_referer( 'cbio_update_image_stats', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => 'Invalid nonce' ), 403 );
	}

	ignore_user_abort( true );

	$stats = cbio_update_image_stats();

	$message = __( 'Image statistics updated successfully.', 'coding-bunny-image-optimizer-lite' );
	if ( isset( $stats['scan_skipped_due_to_lock'] ) && $stats['scan_skipped_due_to_lock'] ) {
		$message = __( 'Another scan is already running. Returned cached (or lightweight) statistics.', 'coding-bunny-image-optimizer-lite' );
	}

	wp_send_json_success(
		array(
			'stats'   => $stats,
			'message' => $message,
		)
	);
}
add_action( 'wp_ajax_cbio_update_image_stats', 'cbio_ajax_update_image_stats' );

function cbio_invalidate_image_stats_cache() {
	$keys = array(
		'cbio_all_images_size',
		'cbio_optimizable_images_size',
		'cbio_image_stats_light',
		'cbio_image_stats_full',
		'cbio_optimized_ids',
		'cbio_attached_file_map',
		'cbio_image_stats_db_counts',
	);

	foreach ( $keys as $k ) {
		delete_transient( $k );
		wp_cache_delete( $k, 'cbio_optimizer' );
	}

	delete_option( 'cbio_image_stats_persistent' );
	delete_option( 'cbio_image_stats_persistent_light' );
	delete_option( 'cbio_total_images_persistent' );
}
add_action( 'add_attachment', 'cbio_invalidate_image_stats_cache' );
add_action( 'delete_attachment', 'cbio_invalidate_image_stats_cache' );
add_action( 'edit_attachment', 'cbio_invalidate_image_stats_cache' );

function cbio_postmeta_change_invalidate( $meta_id, $object_id, $meta_key, $_meta_value = null ) {
	$relevant = array(
		'_wp_attached_file',
		'_cbio_optimized',
		'_cbio_watermarked',
		'_cbio_cbip_protection',
		'_wp_attachment_image_alt',
	);

	if ( in_array( $meta_key, $relevant, true ) ) {
		cbio_invalidate_image_stats_cache();
	}
}
add_action( 'added_post_meta', 'cbio_postmeta_change_invalidate', 10, 4 );
add_action( 'updated_post_meta', 'cbio_postmeta_change_invalidate', 10, 4 );
add_action( 'deleted_post_meta', 'cbio_postmeta_change_invalidate', 10, 4 );