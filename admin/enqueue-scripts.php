<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function cbio_lite_styles() {
	if ( isset( $_GET['page'] ) ) {
		$page = sanitize_text_field( wp_unslash( $_GET['page'] ) );
		if ( $page === 'coding-bunny-image-optimizer-lite' ) {

			$css_file = plugin_dir_path( __FILE__ ) . '../assets/css/styles.css';
			if ( file_exists( $css_file ) ) {
				$version = '1.0.0';
				wp_enqueue_style( 'coding-bunny-admin-styles', plugin_dir_url( __FILE__ ) . '../assets/css/styles.css', [], $version );
			}
		}
	}
}
add_action( 'admin_enqueue_scripts', 'cbio_lite_styles' );