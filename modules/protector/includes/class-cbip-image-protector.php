<?php

defined('ABSPATH') || exit;

class CBIP_Image_Protector {
	public $protected_image_detected = false;
	public $page_ids = array();
	public $js_disabled = false;

	public function __construct() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['no-script']) && '43534534' === sanitize_text_field( wp_unslash( $_GET['no-script'] ) ) ) {
			$this->js_disabled = true;
		}
		add_action('send_headers', [$this, 'protect_image']);
		$this->prevent_caching_issues();
		add_filter('body_class', [$this, 'body_class']);
		add_filter('wp_body_open', [$this, 'remove_body_class']);
		add_filter('the_content', [$this, 'filter_content'], PHP_INT_MAX );
		add_filter('the_content', [$this, 'filter_background_images'], PHP_INT_MAX );
		add_filter('elementor/frontend/the_content', [$this, 'filter_background_images'], PHP_INT_MAX );
		add_filter('wp_footer', [$this, 'remove_body_class']);
		add_filter('elementor/frontend/print_css', [$this, 'filter_external_css'], PHP_INT_MAX );
		add_filter('style_loader_tag', [$this, 'filter_css_link_tag'], 10, 4);
		if( is_admin() ) {
			add_action( 'attachment_fields_to_edit', [$this, 'add_media_library_checkbox'], 10, 2 );
			add_filter( 'attachment_fields_to_save', [$this, 'save_attachment_fields'], 10 , 2);
			add_filter('manage_upload_columns', [$this, 'cbip_add_protected_column']);
			add_action('manage_media_custom_column', [$this, 'cbip_show_protected_column'], 10, 2);
			add_filter('bulk_actions-upload', [$this, 'cbip_register_bulk_actions']);
			add_filter('handle_bulk_actions-upload', [$this, 'cbip_handle_bulk_actions'], 10, 3);
			add_action('admin_notices', [$this, 'cbip_bulk_admin_notices']);
			add_action('admin_head-upload.php', [$this, 'print_admin_column_styles']);
		}
		add_action('add_attachment', [$this, 'maybe_auto_protect']);
		if ( ! is_admin() || $this->is_frontend_ajax() ) {
			add_action('init', [$this, 'register_frontend_hooks'], 0);
		}
	}

	public function maybe_auto_protect($attachment_id) {
		$settings = cbio_cbip_get_settings();
		if ( empty( $settings['auto_protect'] ) || ! wp_attachment_is_image( $attachment_id ) ) {
			return;
		}
		update_post_meta( $attachment_id, '_cbio_cbip_protection', 1 );
		wp_cache_delete('cbip_protected_ids', 'cbip');
		wp_cache_delete('cbip_has_protected', 'cbip');
	}

	public function register_frontend_hooks() {
		$settings = cbio_cbip_get_settings();
		if ( $this->is_bypassed() ) {
			return;
		}
		$referer       = isset( $_SERVER['HTTP_REFERER'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$frontend_ajax = $this->is_frontend_ajax();
		if ( false === strpos( $referer, 'wp-admin/post.php' ) && ( ! wp_doing_ajax() || $frontend_ajax ) ) {
			if ( ! wp_doing_ajax() ) {
				add_action('wp_footer', [$this, 'inject_detection_script']);
			}
			add_filter( 'wp_get_attachment_image_src', [$this, 'filter_image_src'], 10, 4 );
			add_filter( 'wp_get_attachment_url', [$this, 'filter_image_url'], 10, 2 );
			add_filter( 'wp_get_attachment_image_attributes', [$this, 'filter_image_attrs'], 10, 3 );
			add_filter( 'wp_calculate_image_srcset', [$this, 'filter_image_srcset'], 10, 5 );
		}
	}

	private function is_frontend_ajax() {
		if ( ! wp_doing_ajax() ) {
			return false;
		}
		$referer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		if ( '' === $referer || 0 !== strpos( $referer, home_url() ) ) {
			return false;
		}
		$admin_path = (string) wp_parse_url( admin_url(), PHP_URL_PATH );
		$path       = (string) wp_parse_url( $referer, PHP_URL_PATH );
		return '' === $admin_path || 0 !== strpos( $path, $admin_path );
	}

	private function is_bypassed() {
		static $bypassed = null;
		if ( ! did_action( 'init' ) ) {
			return false;
		}
		if ( null === $bypassed ) {
			$settings = cbio_cbip_get_settings();
			$bypassed = ! empty( $settings['exclude_editors'] ) && current_user_can( 'upload_files' );
		}
		return $bypassed;
	}

	public function cbip_add_protected_column($columns) {
		$columns['cbip_protected'] = esc_html__('Protected', 'coding-bunny-image-optimizer-lite');
		return $columns;
	}

	public function cbip_show_protected_column($column_name, $post_id) {
		if ($column_name !== 'cbip_protected') {
			return;
		}
		if (get_post_meta($post_id, '_cbio_cbip_protection', true)) {
			echo '<span class="cbip-badge cbip-badge--on"><span class="dashicons dashicons-lock" aria-hidden="true"></span>' . esc_html__('Protected', 'coding-bunny-image-optimizer-lite') . '</span>';
		} else {
			echo '<span class="cbip-badge cbip-badge--off">' . esc_html__('Not protected', 'coding-bunny-image-optimizer-lite') . '</span>';
		}
	}

	public function print_admin_column_styles() {
		?>
		<style>
			.column-cbip_protected { width: 120px; }
			.cbip-badge { display: inline-flex; align-items: center; gap: 2px; padding: 1px 5px; border-radius: 2px; font-size: 10px; font-weight: 600; letter-spacing: .02em; line-height: 1.6; text-transform: uppercase; white-space: nowrap; }
			.cbip-badge .dashicons { width: 12px; height: 12px; font-size: 12px; }
			.cbip-badge--on { background: #0a875a; color: #fff; }
			.cbip-badge--off { background: #e3e8ef; color: #2b3337; }
		</style>
		<?php
	}

	public function cbip_register_bulk_actions($bulk_actions) {
		$bulk_actions['cbip_protect'] = esc_html__('Protect images', 'coding-bunny-image-optimizer-lite');
		$bulk_actions['cbip_unprotect'] = esc_html__('Remove protection', 'coding-bunny-image-optimizer-lite');
		return $bulk_actions;
	}

	public function cbip_handle_bulk_actions($redirect_to, $doaction, $post_ids) {
		if (!in_array($doaction, array('cbip_protect', 'cbip_unprotect'), true)) {
			return $redirect_to;
		}
		$post_ids = array_values(array_filter(array_map('intval', (array) $post_ids), function ($post_id) {
			return 'attachment' === get_post_type($post_id) && current_user_can('edit_post', $post_id);
		}));
		wp_cache_delete('cbip_protected_ids', 'cbip');
		wp_cache_delete('cbip_has_protected', 'cbip');
		if ($doaction === 'cbip_protect') {
			foreach ($post_ids as $post_id) {
				update_post_meta($post_id, '_cbio_cbip_protection', 1);
			}
			$redirect_to = add_query_arg(array('cbip_bulk_protected' => count($post_ids), '_cbip_bulk_nonce' => wp_create_nonce('cbip_bulk_action')), $redirect_to);
		}
		if ($doaction === 'cbip_unprotect') {
			foreach ($post_ids as $post_id) {
				delete_post_meta($post_id, '_cbio_cbip_protection');
			}
			$redirect_to = add_query_arg(array('cbip_bulk_unprotected' => count($post_ids), '_cbip_bulk_nonce' => wp_create_nonce('cbip_bulk_action')), $redirect_to);
		}
		return $redirect_to;
	}

	public function cbip_bulk_admin_notices() {
		if (
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		( !empty($_REQUEST['cbip_bulk_protected']) || !empty($_REQUEST['cbip_bulk_unprotected']) ) &&
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
		( !isset($_REQUEST['_cbip_bulk_nonce']) || 
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		!wp_verify_nonce(wp_unslash($_REQUEST['_cbip_bulk_nonce']), 'cbip_bulk_action') )
		) {
			wp_die('Unauthorized action.');
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if (!empty($_REQUEST['cbip_bulk_protected'])) {
			$bulk_protected = absint(wp_unslash($_REQUEST['cbip_bulk_protected']));
			printf(
			'<div id="message" class="updated notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html(sprintf(
			// translators: %s is the number of images that are protected.
			_n('%s image protected.', '%s images protected.', $bulk_protected, 'coding-bunny-image-optimizer-lite'),
			number_format_i18n($bulk_protected)
				))
		);
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if (!empty($_REQUEST['cbip_bulk_unprotected'])) {
		$bulk_unprotected = absint(wp_unslash($_REQUEST['cbip_bulk_unprotected']));
		printf(
		'<div id="message" class="updated notice notice-success is-dismissible"><p>%s</p></div>',
		esc_html(sprintf(
		// translators: %s is the number of images that are unprotected.
		_n('%s image unprotected.', '%s images unprotected.', $bulk_unprotected, 'coding-bunny-image-optimizer-lite'),
		number_format_i18n($bulk_unprotected)
			))
	);
}
}

public function protect_image() {
	// phpcs:ignore
	if ( ! isset( $_GET['cbip-prot'] ) || $_GET['cbip-prot'] !== '1' || ! isset( $_GET['id'] ) ) {
		return;
	}
	require_once( CBIP_PLUGIN_DIR . '/includes/protect-image.php' );
	exit;
}

public function filter_image_attrs( $attr, $attachment, $size ) {
	if ( get_post_meta( $attachment->ID, '_cbio_cbip_protection', true ) ) {
		$this->protected_image_detected = true;
		$attr['data-protected'] = '1';
		$attr['draggable'] = 'false';
		$attr['crossorigin'] = 'anonymous';
		$attr['data-cbip-placeholder'] = cbio_cbip_get_placeholder( $attachment->ID, $size );
		unset( $attr['srcset'], $attr['sizes'] );
		if ( isset( $attr['src'] ) ) {
			$attr['src'] = $this->filter_image_url( $attr['src'], $attachment->ID, $size );
		}
	}
	return $attr;
}

public function filter_content( $content ) {
	if ( $this->is_bypassed() ) {
		return $content;
	}
	preg_match_all('/<img[^>]+src=[\'"]([^\'"]+)[\'"]/i', $content, $matches);
	$srcs = $matches[1];
	foreach( $srcs as $src ) {
		if ( preg_match( '/-(\d+x\d+)(?=\.(jpg|jpeg|png|gif|webp|avif|svg)$)/i', $src, $matches ) ) {
			$size_slug = $matches && isset( $matches[0] ) ? $matches[0] : '';
			$image_src = str_replace( $size_slug, '', $src );
		}
		else{
			$image_src = $src;
		}
		$attachment_id = attachment_url_to_postid( $image_src );
		if( $attachment_id && get_post_meta( $attachment_id, '_cbio_cbip_protection', true ) ) {
			$image_size = cbio_cbip_get_image_size_by_id( $attachment_id, $src );
			$protected_src = $this->filter_image_url( $src, $attachment_id, $image_size );
			$placeholder = cbio_cbip_get_placeholder( $attachment_id, $image_size );
			$content = str_replace( $src, $protected_src, $content );
			$content = str_replace( 'src="' . $protected_src . '"', 'src="' . $protected_src . '" draggable="false" data-protected="1" crossorigin="anonymous" data-cbip-placeholder="' . esc_attr( $placeholder ) . '"', $content );
		}
	}
	if( false !== strpos( $content, 'cbip-prot=1' ) ) {
		$this->protected_image_detected = true;
	}
	return $content;
}

public function filter_background_images($content) {
	if ( $this->is_bypassed() ) {
		return $content;
	}
	if (preg_match_all('/style\s*=\s*["\'][^"\']*background-image\s*:\s*url\(([^)]+)\)[^"\']*["\']/i', $content, $matches)) {
		foreach ($matches[1] as $bg_url) {
			$clean_url = trim($bg_url, '\'"');
			$attachment_id = attachment_url_to_postid($clean_url);
			if ($attachment_id && get_post_meta($attachment_id, '_cbio_cbip_protection', true)) {
				$protected_url = $this->filter_image_url($clean_url, $attachment_id, cbio_cbip_get_image_size_by_id($attachment_id, $clean_url));
				$content = str_replace($bg_url, $protected_url, $content);
				$content = preg_replace(
				'/(<[^>]+style\s*=\s*["\'][^"\']*background-image\s*:\s*url\(' . preg_quote($protected_url, '/') . '\)[^"\']*["\'])/i',
				'$1 class="cbip-protected-background"',
				$content
			);
			$this->protected_image_detected = true;
		}
	}
}
return $content;
}

public function filter_external_css($css) {
	if ( $this->is_bypassed() ) {
		return $css;
	}
	if (preg_match_all('/url\((["\']?)([^"\')]+)\1\)/i', $css, $matches)) {
		foreach ($matches[2] as $key => $css_url) {
			$attachment_id = attachment_url_to_postid($css_url);
			if ($attachment_id && get_post_meta($attachment_id, '_cbio_cbip_protection', true)) {
				$protected_url = $this->filter_image_url($css_url, $attachment_id, cbio_cbip_get_image_size_by_id($attachment_id, $css_url));
				$css = str_replace($css_url, $protected_url, $css);
			}
		}
	}
	return $css;
}

private function read_local_upload_file($url) {
	$upload = wp_get_upload_dir();
	$path   = strtok((string) $url, '?');
	$base   = set_url_scheme($upload['baseurl']);
	$path   = set_url_scheme($path);
	if (0 !== strpos($path, $base)) {
		return false;
	}
	$file = realpath($upload['basedir'] . '/' . ltrim(substr($path, strlen($base)), '/'));
	$root = realpath($upload['basedir']);
	if (!$file || !$root || 0 !== strpos($file, $root) || '.css' !== substr($file, -4) || !is_readable($file)) {
		return false;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	return file_get_contents($file);
}

public function filter_css_link_tag($html, $handle, $href, $media) {
	if ( $this->is_bypassed() ) {
		return $html;
	}
	if (strpos($href, '/elementor/css/') !== false || strpos($href, '/uploads/elementor/css/') !== false) {
		$css = $this->read_local_upload_file($href);
		if ($css !== false && preg_match_all('/url\((["\']?)([^"\')]+)\1\)/i', $css, $matches)) {
			foreach ($matches[2] as $css_url) {
				$attachment_id = attachment_url_to_postid($css_url);
				if ($attachment_id && get_post_meta($attachment_id, '_cbio_cbip_protection', true)) {
					$protected_url = $this->filter_image_url($css_url, $attachment_id, cbio_cbip_get_image_size_by_id($attachment_id, $css_url));
					$css = str_replace($css_url, $protected_url, $css);
				}
			}
			$html = '<style type="text/css" media="' . esc_attr($media) . '">' . $css . '</style>';
		}
	}
	return $html;
}

public function filter_image_srcset( $sources, $size_array, $image_src, $image_meta, $attachment_id ) {
	if ( $attachment_id && get_post_meta( $attachment_id, '_cbio_cbip_protection', true ) ) {
		return array();
	}
	return $sources;
}

public function filter_image_src( $image, $attachment_id, $size, $icon ) {
	if ( get_post_meta( $attachment_id, '_cbio_cbip_protection', true ) ) {
		$image[0] = $this->filter_image_url( $image[0], $attachment_id, $size );
	}
	return $image;
}

private function is_backend_context() {
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		return true;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'upload_files' ) ) {
		return true;
	}
	return doing_filter( 'wp_generate_attachment_metadata' ) || doing_filter( 'wp_handle_upload' );
}

public function filter_image_url( $url, $post_id = null, $size = null ) {
	if ( $this->is_backend_context() ) {
		return $url;
	}
	if ( $post_id && get_post_meta( $post_id, '_cbio_cbip_protection', true ) ) {
		$this->page_ids[ (int) $post_id ] = true;
		$this->protected_image_detected = true;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['cbipt'] ) || $this->js_disabled ) {
			return cbio_cbip_get_placeholder( $post_id, null === $size ? 'full' : $size );
		}
		$args = array(
			'cbip-prot' => '1',
			't' => time(),
			'id' => $post_id,
			'size' => isset( $size ) ? $size : 'full',
			'key' => cbio_cbip_image_key( $post_id ),
		);
		$url = add_query_arg(
		$args,
		get_home_url() . '/protect-image/' . time()
	);
}
return $url;
}

public function add_media_library_checkbox( $form_fields, $post) {
	$checkbox_field = (bool) get_post_meta( $post->ID,'_cbio_cbip_protection', true );
	$form_fields['cbio_cbip_prot'] = array(
		'label' => esc_html__( 'Protect image','coding-bunny-image-optimizer-lite' ),
		'input' => 'html',
		'html' => '<div style="margin-top:8px"><input style="margin-top:0" type="checkbox" id="attachments-' . esc_attr( $post->ID ) . '-cbio_cbip-prot" name="attachments['.esc_attr( $post->ID ).'][cbio_cbip_prot]" value="1" '.checked( $checkbox_field, true, false ).'> <label for="attachments-' . esc_attr( $post->ID ) . '-cbio_cbip-prot">' . esc_html__( 'Protect this image','coding-bunny-image-optimizer-lite' ) . '</label></div>',
		'helps' => '',
	);
	return $form_fields;
}

public function save_attachment_fields( $post, $attachment ) {
	wp_cache_delete('cbip_protected_ids', 'cbip');
	wp_cache_delete('cbip_has_protected', 'cbip');
	if ( ! isset( $attachment['cbio_cbip_prot'] ) ) {
		delete_post_meta( absint( $post['ID'] ), '_cbio_cbip_protection' );
	}
	if( isset( $attachment['cbio_cbip_prot'] ) && $attachment['cbio_cbip_prot'] ){
		update_post_meta( absint( $post['ID'] ), '_cbio_cbip_protection', 1 );
	}
	return $post;
}

public function body_class( $classes ) {
	if ( $this->is_bypassed() ) {
		return $classes;
	}
	$classes[] = 'image-protector-no-script';
	$classes[] = 'coding-bunny-image-protector';
	return $classes;
}

public function exit_on_no_script() {
	if (
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	isset($_GET['no-script']) &&
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	'43534534' === sanitize_text_field(wp_unslash($_GET['no-script']))
	) {
		exit;
	}
}

public function remove_body_class() {
	echo "<script>document.body.classList.remove('image-protector-no-script');</script>\n";
}

public function inject_detection_script() {
	if( $this->protected_image_detected && ! $this->js_disabled ) {
		global $wp;
		$redirect_url = esc_url(add_query_arg('no-script', '43534534', home_url($wp->request)));

		$css_file = CBIP_PLUGIN_DIR . '/includes/inline-css.php';
		$css_version = file_exists($css_file) ? filemtime($css_file) : CBIP_VERSION;

		wp_register_style( 'cbio-image-protector', '', array(), $css_version );
		wp_enqueue_style( 'cbio-image-protector' );
		ob_start();
		require_once $css_file;
		$inline_css = ob_get_clean();
		wp_add_inline_style( 'cbio-image-protector', $inline_css );

		?>
		<noscript>
			<meta http-equiv="refresh" content="0;url=<?php echo esc_url( $redirect_url ); ?>">
		</noscript>
		<?php
	}

	if ( ! $this->protected_image_detected && ! $this->has_protected_images() ) {
		return;
	}

	$js_file = $this->js_disabled ? CBIP_PLUGIN_DIR . '/includes/inline-js-noscript.php' : CBIP_PLUGIN_DIR . '/includes/inline-js.php';
	$js_version = file_exists($js_file) ? filemtime($js_file) : CBIP_VERSION;

	wp_register_script(
	'cbio-image-protector',
	'',
	array(),
	$js_version,
	true
);
wp_enqueue_script('cbio-image-protector');
ob_start();
require_once $js_file;
$inline_js = ob_get_clean();
wp_add_inline_script( 'cbio-image-protector', $inline_js );
}

private function has_protected_images() {
	$has = wp_cache_get('cbip_has_protected', 'cbip');
	if (false === $has) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$has = $wpdb->get_var("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_cbio_cbip_protection' AND meta_value = '1' LIMIT 1") ? 'yes' : 'no';
		wp_cache_set('cbip_has_protected', $has, 'cbip', HOUR_IN_SECONDS);
	}
	return 'yes' === $has;
}

public function get_image_size_slug( $resized_filename, $original_filename ) {
	$resized_filename_without_ext = pathinfo($resized_filename, PATHINFO_FILENAME);
	$original_filename_without_ext = pathinfo($original_filename, PATHINFO_FILENAME);
	$first_diff_pos = 0;
	while (isset($resized_filename_without_ext[$first_diff_pos]) && isset($original_filename_without_ext[$first_diff_pos]) && $resized_filename_without_ext[$first_diff_pos] === $original_filename_without_ext[$first_diff_pos]) {
		$first_diff_pos++;
	}
	if (isset($resized_filename_without_ext[$first_diff_pos])) {
		return substr($resized_filename_without_ext, $first_diff_pos);
	}
	return '';
}

public function prevent_caching_issues() {
	require_once( CBIP_PLUGIN_DIR . '/includes/prevent-caching.php' );
}
}
