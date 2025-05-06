<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function cbio_menu() {
	add_menu_page(
		esc_html__( 'CodingBunny Image Optimizer', 'coding-bunny-image-optimizer-lite' ),
		esc_html__( 'Image Optimizer', 'coding-bunny-image-optimizer-lite' ),
		'manage_options',
		'coding-bunny-image-optimizer-lite',
		'cbio_settings_page',
		'data:image/svg+xml;base64,' . base64_encode(file_get_contents(plugin_dir_path(__FILE__) . '../assets/images/cbio-icon.svg')),
		11
	);
	
	add_submenu_page(
		'coding-bunny-image-optimizer-lite',
		esc_html__( 'Settings', 'coding-bunny-image-optimizer-lite' ),
		esc_html__( 'Settings', 'coding-bunny-image-optimizer-lite' ),
		'manage_options',
		'coding-bunny-image-optimizer-lite',
		'cbio_settings_page'
	);
	
	add_submenu_page(
		'coding-bunny-image-optimizer-lite',
		esc_html__( 'Image Optimizer Logs', 'coding-bunny-image-optimizer-lite' ),
		esc_html__( 'Logs', 'coding-bunny-image-optimizer-lite' ),
		'manage_options',
		'cbio-image-log',
		'cbio_render_image_log_page'
	);
	
	add_submenu_page(
		'coding-bunny-image-optimizer-lite',
		esc_html__( 'System Information', 'coding-bunny-image-optimizer-lite' ),
		esc_html__( 'System Information', 'coding-bunny-image-optimizer-lite' ),
		'manage_options',
		'cbio-system-info',
		'cbio_system_info_page'
	);
}
add_action( 'admin_menu', 'cbio_menu' );