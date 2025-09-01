<?php

if (get_option('cbio_convert_method', 'server') !== 'browser') {
	return;
}

// Gutenberg
add_action('enqueue_block_editor_assets', 'cbio_enqueue_browser_convert_script');
add_action('enqueue_block_assets', 'cbio_enqueue_browser_convert_script');

// Elementor
add_action('elementor/editor/before_enqueue_scripts', 'cbio_enqueue_browser_convert_script');
add_action('elementor/preview/enqueue_styles', 'cbio_enqueue_browser_convert_script');
add_action('elementor/frontend/after_enqueue_styles', 'cbio_enqueue_browser_convert_script');

// Oxygen Builder
add_action('oxygen_enqueue_ui_scripts', 'cbio_enqueue_browser_convert_script');

// Media Library
add_action('admin_enqueue_scripts', 'cbio_enqueue_browser_convert_admin');

// Bricks Builder
add_action('bricks/setup', 'cbio_enqueue_browser_convert_bricks');
add_action('bricks/builder/enqueue_scripts', 'cbio_enqueue_browser_convert_script');

// Beaver Builder
add_action('fl_builder_ui_enqueue_scripts', 'cbio_enqueue_browser_convert_script');

// Divi Builder
add_action('et_builder_ready', 'cbio_enqueue_browser_convert_script');

// WPBakery
add_action('vc_backend_editor_enqueue_js_css', 'cbio_enqueue_browser_convert_script');
add_action('vc_frontend_editor_enqueue_js_css', 'cbio_enqueue_browser_convert_script');

// Thrive Architect
add_action('tve_editor_enqueue_scripts', 'cbio_enqueue_browser_convert_script');

// Cornerstone (X Theme)
add_action('cornerstone_enqueue_custom_admin_scripts', 'cbio_enqueue_browser_convert_script');

// Fusion Builder (Avada)
add_action('fusion_builder_enqueue_live_scripts', 'cbio_enqueue_browser_convert_script');

// Live Composer
add_action('dslc_hook_register_modules', 'cbio_enqueue_browser_convert_script');

// Customizer
add_action('customize_controls_enqueue_scripts', 'cbio_enqueue_browser_convert_script');

add_action('wp_enqueue_scripts', 'cbio_enqueue_browser_convert_frontend');

add_action('wp_ajax_upload-attachment', 'cbio_setup_ajax_scripts', 1);
add_action('wp_ajax_nopriv_upload-attachment', 'cbio_setup_ajax_scripts', 1);

add_action('init', 'cbio_detect_page_builders');

// Form
add_action('wpcf7_enqueue_scripts', 'cbio_enqueue_for_forms');
add_action('gform_enqueue_scripts', 'cbio_enqueue_for_forms');
add_action('wpforms_wp_footer_end', 'cbio_enqueue_for_forms');

// Fix MIME type
add_action('wp_loaded', 'cbio_fix_js_mime_type');

function cbio_enqueue_browser_convert_script() {
	if (get_option('cbio_convert_method', 'server') !== 'browser') {
		return;
	}

	if (wp_script_is('cbio-browser-convert', 'enqueued')) {
		return;
	}

	$plugin_dir = plugin_dir_path(__FILE__);
	$js_file_path = '';
	$js_file_url = '';

	$possible_paths = [
		'assets/js/browser-convert.js',
		'../assets/js/browser-convert.js',
		'js/browser-convert.js',
		'../js/browser-convert.js'
	];

	foreach ($possible_paths as $path) {
		$full_path = $plugin_dir . $path;
		if (file_exists($full_path)) {
			$js_file_path = $full_path;
			$js_file_url = plugin_dir_url(__FILE__) . $path;
			break;
		}
	}

	if (empty($js_file_path)) {
		$plugin_root = dirname($plugin_dir);
		$root_js_path = $plugin_root . '/assets/js/browser-convert.js';
		if (file_exists($root_js_path)) {
			$js_file_path = $root_js_path;
			$js_file_url = plugin_dir_url(dirname(__FILE__)) . 'assets/js/browser-convert.js';
		}
	}

	if (empty($js_file_path) || !file_exists($js_file_path)) {
		return;
	}

	wp_enqueue_script(
	'cbio-browser-convert',
	$js_file_url,
	array('jquery'),
	filemtime($js_file_path),
	true
);

wp_localize_script('cbio-browser-convert', 'cbioBrowserConvertData', array(
	'method' => 'browser',
	'format' => get_option('cbio_convert_format', 'webp'),
	'quality_webp' => (int) get_option('cbio_quality_webp', 80),
	'quality_avif' => (int) get_option('cbio_quality_avif', 60),
	'enable_conversion' => get_option('cbio_enable_conversion', '1'),
	'nonce' => wp_create_nonce('cbio_convert_nonce'),
	'fallback_server' => true,
	'i18n' => array(
		'preparing'   => __('Preparing images...', 'coding-bunny-image-optimizer'),
		'converted'   => __('Converted in browser', 'coding-bunny-image-optimizer'),
		'skipped'     => __('Skipped (not convertible)', 'coding-bunny-image-optimizer'),
		'failed'      => __('Browser conversion failed, using original.', 'coding-bunny-image-optimizer'),
		'unsupported' => __('Format not supported in this browser, using original.', 'coding-bunny-image-optimizer'),
		)
	));
}

function cbio_enqueue_browser_convert_admin($hook) {
	$allowed_pages = array(
		'upload.php',
		'media-new.php',
		'post.php',
		'post-new.php',
		'edit.php',
		'media.php'
	);

	if (in_array($hook, $allowed_pages) || 
		strpos($hook, 'page_') !== false || 
			strpos($hook, 'elementor') !== false ||
				strpos($hook, 'oxygen') !== false ||
	strpos($hook, 'bricks') !== false) {
		cbio_enqueue_browser_convert_script();
	}
}

function cbio_enqueue_browser_convert_bricks() {
	if (function_exists('bricks_is_builder') && bricks_is_builder()) {
		cbio_enqueue_browser_convert_script();
	} elseif (isset($_GET['bricks']) || isset($_GET['bricks-preview'])) {
		cbio_enqueue_browser_convert_script();
	}
}

function cbio_enqueue_browser_convert_frontend() {
	if ((is_user_logged_in() && current_user_can('upload_files')) || 
	cbio_is_page_builder_active()) {
		cbio_enqueue_browser_convert_script();
	}
}

function cbio_is_page_builder_active() {
	return (
	(isset($_GET['elementor-preview']) || isset($_GET['elementor_library'])) ||
		(isset($_GET['ct_builder']) || isset($_GET['oxygen_iframe'])) ||
			(isset($_GET['bricks']) || isset($_GET['bricks-preview'])) ||
				(isset($_GET['fl_builder']) || isset($_GET['fl_builder_ui'])) ||
					(isset($_GET['et_fb']) || isset($_GET['et_pb_preview'])) ||
						(isset($_GET['vc_editable']) || isset($_GET['vc_action'])) ||
							(isset($_GET['tve']) || isset($_GET['tve_preview']))
);
}

function cbio_detect_page_builders() {
if (cbio_is_page_builder_active()) {
	add_action('wp_enqueue_scripts', 'cbio_enqueue_browser_convert_script', 1);
	add_action('admin_enqueue_scripts', 'cbio_enqueue_browser_convert_script', 1);
}
}

function cbio_setup_ajax_scripts() {
cbio_enqueue_browser_convert_script();
}

function cbio_enqueue_for_forms() {
if (is_admin() || cbio_is_page_builder_active()) {
	cbio_enqueue_browser_convert_script();
}
}

function cbio_fix_js_mime_type() {
if (isset($_SERVER['REQUEST_URI']) && 
	strpos($_SERVER['REQUEST_URI'], 'browser-convert.js') !== false && 
!headers_sent()) {
	header('Content-Type: application/javascript; charset=utf-8');
}
}