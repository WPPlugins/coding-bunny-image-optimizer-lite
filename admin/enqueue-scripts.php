<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function cbio_styles() {
	$screen = get_current_screen();

	if ( ! $screen ) {
		return;
	}
	$page = isset( $_GET['page'] ) ? sanitize_text_field( $_GET['page'] ) : '';

	$allowed_pages = [
		'coding-bunny-image-optimizer-lite',
		'cbio-system-info',
	];

	if ( in_array( $page, $allowed_pages, true ) ) {

		$css_file = plugin_dir_path( __FILE__ ) . '../assets/css/styles.css';
		if ( file_exists( $css_file ) ) {
			$version = filemtime( $css_file );
			wp_enqueue_style( 'coding-bunny-admin-styles', plugin_dir_url( __FILE__ ) . '../assets/css/styles.css', [], $version );
		}

		$js_file = plugin_dir_path( __FILE__ ) . '../assets/js/scripts.js';
		if ( file_exists( $js_file ) ) {
			$version = filemtime( $js_file );
			wp_enqueue_script( 'coding-bunny-admin-script', plugin_dir_url( __FILE__ ) . '../assets/js/scripts.js', [], $version, true );
		}
		
		$watermark_js = plugin_dir_path( __FILE__ ) . '../assets/js/watermark.js';
		if ( file_exists( $watermark_js ) ) {
			$version = filemtime( $watermark_js );
			wp_enqueue_script( 'coding-bunny-watermark-script', plugin_dir_url( __FILE__ ) . '../assets/js/watermark.js', [ 'jquery' ], $version, true );
		}
	}
}
add_action( 'admin_enqueue_scripts', 'cbio_styles' );