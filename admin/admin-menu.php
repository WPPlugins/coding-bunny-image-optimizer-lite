<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function cbio_lite_menu() {
	add_menu_page(
	esc_html__( 'CodingBunny Image Optimizer', 'coding-bunny-image-optimizer-lite' ),
	esc_html__( 'Image Optimizer', 'coding-bunny-image-optimizer-lite' ),
	'manage_options',
	'coding-bunny-image-optimizer-lite',
	'cbio_lite_settings_page',
	'data:image/svg+xml;base64,' . base64_encode(file_get_contents(plugin_dir_path(__FILE__) . '../assets/images/cbio-icon.svg')),
	11
);
}
add_action( 'admin_menu', 'cbio_lite_menu' );