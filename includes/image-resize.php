<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main function to resize uploaded images according to plugin settings.
 *
 * @param array $file The uploaded file array containing file details.
 * @return array The modified file array after resizing.
 */
function cbio_resize_image( $file ) {
	static $options_cache = null;
	static $image_extensions = array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif' );

	$options_cache = $options_cache ?? cbio_get_resize_options();

	if ( ! cbio_should_resize( $file, $options_cache, $image_extensions ) ) {
		return $file;
	}

	$image_info = cbio_get_image_info( $file );

	if ( ! $image_info || cbio_image_within_limits( $image_info, $options_cache ) ) {
		return $file;
	}

	$resized_file = cbio_resize_and_save_image( $file, $image_info, $options_cache );

	return $resized_file ?? $file;
}

/**
 * Retrieve and cache plugin resize options.
 *
 * @return array The options for resizing images.
 */
function cbio_get_resize_options() {
	$options = array(
		'enable_resize' => get_option( 'cbio_enable_resize', '1' ),
		'max_width'     => (int) get_option( 'cbio_max_width', 1000 ),
		'max_height'    => (int) get_option( 'cbio_max_height', 1000 ),
	);

	return apply_filters( 'cbio_resize_options_cache', $options );
}

/**
 * Check if the file should be resized.
 *
 * @param array $file Uploaded file details.
 * @param array $options_cache Cached resize options.
 * @param array $image_extensions Supported image extensions.
 * @return bool True if resize is needed, false otherwise.
 */
function cbio_should_resize( $file, $options_cache, $image_extensions ) {
	if ( $options_cache['enable_resize'] !== '1' || ! file_exists( $file['file'] ) ) {
		return false;
	}

	$file_ext = strtolower( pathinfo( $file['file'], PATHINFO_EXTENSION ) );
	return in_array( $file_ext, $image_extensions, true );
}

/**
 * Retrieve image information.
 *
 * @param array $file Uploaded file details.
 * @return array|false Image information or false on failure.
 */
function cbio_get_image_info( $file ) {
	static $file_info_cache = array();

	$file_path = $file['file'];
	$file_name = basename( $file_path );
	$file_hash = md5( $file_path );

	if ( isset( $file_info_cache[ $file_hash ] ) ) {
		return $file_info_cache[ $file_hash ];
	}

	$image_size = @getimagesize( $file_path );

	if ( !$image_size ) {
		cbio_add_log_entry( sprintf( 'Unable to get dimensions for file: %s', $file_name ) );
		$file_info_cache[ $file_hash ] = false;
		return false;
	}

	$file_info_cache[ $file_hash ] = array(
		'width'  => $image_size[0],
		'height' => $image_size[1],
	);

	if ( count( $file_info_cache ) > 50 ) {
		array_shift( $file_info_cache );
	}

	return $file_info_cache[ $file_hash ];
}

/**
 * Check if the image is within the resize limits.
 *
 * @param array $image_info Image details.
 * @param array $options_cache Cached options.
 * @return bool True if within limits, false otherwise.
 */
function cbio_image_within_limits( $image_info, $options_cache ) {
	return $image_info['width'] <= $options_cache['max_width'] && $image_info['height'] <= $options_cache['max_height'];
}

/**
 * Resize and save the image.
 *
 * @param array $file Uploaded file details.
 * @param array $image_info Image details.
 * @param array $options_cache Cached options.
 * @return array|false Modified file array or false on failure.
 */
function cbio_resize_and_save_image( $file, $image_info, $options_cache ) {
	$new_dimensions = cbio_calculate_new_dimensions( $image_info, $options_cache );
	$file_path = $file['file'];
	$file_name = basename( $file_path );

	$image_editor = wp_get_image_editor( $file_path );
	if ( is_wp_error( $image_editor ) ) {
		cbio_add_log_entry( sprintf( 'Unable to create editor for file: %s', $file_name ) );
		return false;
	}

	$result = $image_editor->resize( $new_dimensions['width'], $new_dimensions['height'], false );

	if ( is_wp_error( $result ) ) {
		cbio_add_log_entry( sprintf( 'Failed to resize image: %s', $file_name ) );
		return false;
	}

	$saved = $image_editor->save( $file_path );

	if ( is_wp_error( $saved ) ) {
		cbio_add_log_entry( sprintf( 'Failed to save resized image: %s', $file_name ) );
		return false;
	}

	cbio_add_log_entry( sprintf( 'Image %s successfully resized to %dx%d pixels.', $file_name, $new_dimensions['width'], $new_dimensions['height'] ) );

	return $file;
}

/**
 * Calculate new dimensions for the image.
 *
 * @param array $image_info Image dimensions.
 * @param array $options_cache Cached options.
 * @return array New width and height.
 */
function cbio_calculate_new_dimensions( $image_info, $options_cache ) {
	$original_width = $image_info['width'];
	$original_height = $image_info['height'];
	$ratio = $original_width / $original_height;

	$new_width = $original_width > $options_cache['max_width'] ? $options_cache['max_width'] : $original_width;
	$new_height = $new_width / $ratio;

	if ( $new_height > $options_cache['max_height'] ) {
		$new_height = $options_cache['max_height'];
		$new_width = $new_height * $ratio;
	}

	return array(
		'width'  => (int) round( $new_width ),
		'height' => (int) round( $new_height ),
	);
}

add_filter( 'wp_handle_upload', 'cbio_resize_image' );

/**
 * Adds a custom admin notice to the WordPress dashboard.
 *
 * @param string $message The message to display.
 * @param string $type The type of notice (error, success, warning, info).
 */
function cbio_add_admin_notice( $message, $type = 'error' ) {
	static $notices = array();

	$message_hash = md5( $message );
	if ( in_array( $message_hash, $notices, true ) ) {
		return;
	}

	$notices[] = $message_hash;

	add_action( 'admin_notices', function() use ( $message, $type ) {
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $type ), wp_kses_post( $message ) );
	});
}

add_filter( 'wp_handle_upload', 'cbio_resize_image' );

/**
 * Conditionally disable WordPress big image size threshold.
 *
 * @param int|false $threshold The threshold value in pixels or false to disable resizing.
 * @return int|false Modified threshold value.
 */
function cbio_disable_big_image_threshold( $threshold ) {
    $disable_big_image_threshold = get_option( 'cbio_disable_big_image_threshold', '0' );

    if ( $disable_big_image_threshold === '1' ) {
        return false;
    }

    return $threshold;
}

add_filter( 'big_image_size_threshold', 'cbio_disable_big_image_threshold' );