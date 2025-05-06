<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues CSS and JavaScript files for the plugin's admin pages.
 * Ensures the styles and scripts are only loaded on specific plugin-related admin pages.
 */

function cbio_styles() {
	$screen = get_current_screen();

	if ( ! $screen ) {
		return;
	}
	$page = isset( $_GET['page'] ) ? sanitize_text_field( $_GET['page'] ) : '';

	$allowed_pages = [
		'coding-bunny-image-optimizer-lite',
		'cbio-image-log',
		'cbio-system-info',
	];

	$allowed_screens = [
		'upload', // Media Library
	];

	if ( in_array( $page, $allowed_pages, true ) || in_array( $screen->id, $allowed_screens, true ) ) {

		$css_file = plugin_dir_path( __FILE__ ) . '../assets/css/styles.css';
		if ( file_exists( $css_file ) ) {
			$version = filemtime( $css_file );
			wp_enqueue_style( 'coding-bunny-admin-styles', plugin_dir_url( __FILE__ ) . '../assets/css/styles.css', [], $version );
		}

		$js_file = plugin_dir_path( __FILE__ ) . '../assets/js/scripts.js';
		if ( file_exists( $js_file ) ) {
			wp_enqueue_script( 'coding-bunny-admin-script', plugin_dir_url( __FILE__ ) . '../assets/js/scripts.js', [ 'jquery' ], '1.0.0', true );
		}
	}
}
add_action( 'admin_enqueue_scripts', 'cbio_styles' );


/**
 * Enqueues JavaScript for the frontend to disable right-click functionality
 * if the corresponding option is enabled in the plugin settings.
 */

function cbio_frontend_styles() {
	$disable_right_click = get_option('cbio_disable_right_click', '0');
	if ( '1' === $disable_right_click ) {
		$right_click_js_file = plugin_dir_path( __FILE__ ) . '../assets/js/right-click.js';
		if ( file_exists( $right_click_js_file ) ) {
			$version = '1.0.0';
			wp_enqueue_script( 'coding-bunny-right-click-script', plugin_dir_url( __FILE__ ) . '../assets/js/right-click.js', ['jquery'], $version, true );
		}
	}
}
add_action( 'wp_enqueue_scripts', 'cbio_frontend_styles' );