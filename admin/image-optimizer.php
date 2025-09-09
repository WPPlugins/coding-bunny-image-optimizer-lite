<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

include_once plugin_dir_path(__DIR__) . 'includes/image-convert.php';
include_once plugin_dir_path(__DIR__) . 'includes/image-resize.php';
include_once plugin_dir_path(__DIR__) . 'includes/image-exif.php';
include_once plugin_dir_path(__DIR__) . 'includes/image-lazyload.php';
include_once plugin_dir_path(__DIR__) . 'includes/image-preload.php';

function cbio_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$enable_lcp_preload = get_option('cbio_enable_lcp_preload', '0');
	$batch_size = get_option('cbio_batch_size', '5');
	$active_tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : 'conversion';

	if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
		check_admin_referer('coding_bunny_image_settings_update');
		$current_tab = isset($_POST['tab']) ? sanitize_text_field(wp_unslash($_POST['tab'])) : $active_tab;

		if ($current_tab === 'conversion') {
		    $convert_format           = isset( $_POST['convert_format'] ) ? sanitize_text_field( wp_unslash( $_POST['convert_format'] ) ) : 'webp';
		    $enable_conversion        = isset( $_POST['enable_conversion'] ) ? '1' : '0';
		    $delete_original          = isset( $_POST['delete_original'] ) ? '1' : '0';
		    $convert_method           = isset( $_POST['convert_method'] ) ? sanitize_text_field( wp_unslash( $_POST['convert_method'] ) ) : 'server';

		    if ( ! $licence_active ) {
		        $remove_metadata   = '0';
		    }

		    update_option( 'cbio_convert_format', $convert_format );
		    update_option( 'cbio_enable_conversion', $enable_conversion );
		    update_option( 'cbio_delete_original', $delete_original );
		    update_option( 'cbio_convert_method', $convert_method );
		}
		elseif ($current_tab === 'resizing') {
			$max_width                = isset( $_POST['max_width'] ) ? absint( $_POST['max_width'] ) : 1000;
			$max_height               = isset( $_POST['max_height'] ) ? absint( $_POST['max_height'] ) : 1000;
			$enable_resize            = isset( $_POST['enable_resize'] ) ? '1' : '0';
			$disable_big_image_threshold = isset( $_POST['disable_big_image_threshold'] ) ? '1' : '0';

			update_option( 'cbio_max_width', $max_width );
			update_option( 'cbio_max_height', $max_height );
			update_option( 'cbio_enable_resize', $enable_resize );
			update_option( 'cbio_disable_big_image_threshold', $disable_big_image_threshold );
		}
		elseif ($current_tab === 'lazy') {
			$enable_lazyload 		  = isset( $_POST['enable_lazyload'] ) ? '1' : '0';
			$enable_lcp_preload = isset($_POST['enable_lcp_preload']) ? '1' : '0';

			update_option( 'cbio_enable_lazyload', $enable_lazyload );
			update_option( 'cbio_enable_lcp_preload', $enable_lcp_preload );
		}
	}

	$max_width                = get_option( 'cbio_max_width', 1000 );
	$max_height               = get_option( 'cbio_max_height', 1000 );
	$convert_format           = get_option( 'cbio_convert_format', 'webp' );
	$enable_resize            = get_option( 'cbio_enable_resize', '1' );
	$enable_conversion        = get_option( 'cbio_enable_conversion', '1' );
	$enabled_image_sizes      = get_option( 'cbio_enabled_image_sizes', array() );
	$using_gd                 = extension_loaded( 'gd' );
	$using_imagick            = extension_loaded( 'imagick' );
	$delete_original          = get_option( 'cbio_delete_original', '1' );
	$disable_big_image_threshold = get_option( 'cbio_disable_big_image_threshold', '0' );	
	$enable_lazyload          = get_option( 'cbio_enable_lazyload', '0' );

	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'CodingBunny Image Optimizer LITE', 'coding-bunny-image-optimizer-lite' ); ?> 
			<span>v<?php echo esc_html( defined('CBIO_LITE_VERSION') ? CBIO_LITE_VERSION : '2.1.0' ); ?></span>
		</h1>
		<div class="cbio-ic-wrap">
			<nav class="cbio-ic-tabs" aria-label="<?php esc_attr_e('Image Optimizer tabs', 'coding-bunny-image-optimizer-lite'); ?>">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=coding-bunny-image-optimizer-lite&tab=conversion' ) ); ?>" 
					class="cbio-ic-tab<?php echo ($active_tab === 'conversion') ? ' cbio-ic-tab-active' : ''; ?>">
					<?php esc_html_e('Conversion', 'coding-bunny-image-optimizer-lite'); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=coding-bunny-image-optimizer-lite&tab=resizing' ) ); ?>" 
					class="cbio-ic-tab<?php echo ($active_tab === 'resizing') ? ' cbio-ic-tab-active' : ''; ?>">
					<?php esc_html_e('Resizing', 'coding-bunny-image-optimizer-lite'); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=coding-bunny-image-optimizer-lite&tab=lazy' ) ); ?>" 
					class="cbio-ic-tab<?php echo ($active_tab === 'lazy') ? ' cbio-ic-tab-active' : ''; ?>">
					<?php esc_html_e('Lazy Load & Preload', 'coding-bunny-image-optimizer-lite'); ?>
				</a>
			</nav>
			<div class="cbio-ic-content">
				<form method="post" action="">
					<?php wp_nonce_field( 'coding_bunny_image_settings_update' ); ?>
					<input type="hidden" name="tab" value="<?php echo esc_attr($active_tab); ?>">
					<?php if ($active_tab === 'conversion'): ?>
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><label for="enable_conversion"><?php esc_html_e( 'Automatic Conversion', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" id="enable_conversion" name="enable_conversion" value="1" <?php checked( $enable_conversion, '1' ); ?> />
										<span class="cbio-slider"></span>
										<?php esc_html_e( 'Images uploaded to your site are automatically converted to the WebP or AVIF format.', 'coding-bunny-image-optimizer-lite' ); ?>
									</label>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row">
									<label for="convert_method_server"><?php esc_html_e('Conversion Engine', 'coding-bunny-image-optimizer'); ?></label>
								</th>
								<td>
									<div class="cbio-radio-button-wrapper">
										<input type="radio" id="convert_method_server" name="convert_method" value="server" <?php checked( $convert_method, 'server' ); ?> />
										<label for="convert_method_server" class="cbio-radio-label">
											<?php esc_html_e('Server', 'coding-bunny-image-optimizer'); ?>
										</label>
									</div>
									<div class="cbio-radio-button-wrapper">
										<input type="radio" id="convert_method_browser" name="convert_method" value="browser" <?php checked( $convert_method, 'browser' ); ?> />
										<label for="convert_method_browser" class="cbio-radio-label">
											<?php esc_html_e('Browser', 'coding-bunny-image-optimizer'); ?>
										</label>
									</div>
									<p class="cbio-notes">
										<?php esc_html_e('Choose whether to automatically convert images via server or browser.', 'coding-bunny-image-optimizer'); ?>
									</p>
								</td>													
							</tr>
							<tr valign="top">
								<td colspan="2">
									<div class="cbio-info">
										<strong><?php esc_html_e('INFO:', 'coding-bunny-image-optimizer'); ?></strong>
										<?php esc_html_e('Browser mode reduces the load on the server, but requires that the browser supports conversion to WebP. Currently supported browsers are: Chrome, Firefox, Edge, and Opera.' , 'coding-bunny-image-optimizer'); ?>
									</div>
									<div class="cbio-warning">
										<strong><?php esc_html_e('WARNING:', 'coding-bunny-image-optimizer'); ?></strong>
										<?php esc_html_e('Browser conversion works only when you upload new images. To convert the ones already in your library, please use the server mode.' , 'coding-bunny-image-optimizer'); ?>
									</div>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><label for="convert_format"><?php esc_html_e( 'Conversion Format', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<div class="cbio-radio-button-wrapper">
										<input type="radio" id="convert_format_webp" name="convert_format" value="webp" <?php checked( $convert_format, 'webp' ); ?> />
										<label for="convert_format_webp" class="cbio-radio-label"><?php esc_html_e( 'WebP', 'coding-bunny-image-optimizer-lite' ); ?></label>
									</div>
									<div class="cbio-radio-button-wrapper">
										<input type="radio" id="convert_format_avif" name="convert_format" value="avif" <?php checked( $convert_format, 'avif' ); ?> />
										<label for="convert_format_avif" class="cbio-radio-label"><?php esc_html_e( 'AVIF', 'coding-bunny-image-optimizer-lite' ); ?></label>
									</div>
									<p class="cbio-notes"><?php esc_html_e('Set the conversion format between WebP and AVIF. Only JPEG, PNG or GIF images will be converted.', 'coding-bunny-image-optimizer-lite'); ?></p>
								</td>
							</tr>	
							<tr valign="top">
								<th scope="row"><label for="delete_original"><?php esc_html_e('Delete Original Images', 'coding-bunny-image-optimizer-lite'); ?></label></th>												
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" id="delete_original" name="delete_original" value="1" <?php checked( $delete_original, '1' ); ?> />
										<span class="cbio-slider"></span>
										<?php esc_html_e('Delete the original images after conversion.', 'coding-bunny-image-optimizer-lite'); ?>
									</label>
									<p class="cbio-notes"><?php esc_html_e('Disable this option to keep a copy of the original images so that you can restore them at any time. Note: Keeping a copy of the original images can significantly increase disk usage.', 'coding-bunny-image-optimizer-lite'); ?></p>
								</td>
							</tr>
						</table>
						<div class="cbio-warning">
							<strong><?php esc_html_e('WARNING:', 'coding-bunny-image-optimizer-lite'); ?></strong>
							<?php esc_html_e('Before deleting any images, make sure you have made a complete backup of your site and files. Deletion is irreversible.', 'coding-bunny-image-optimizer-lite'); ?>
						</div>
						<?php submit_button(esc_html__('Save Settings', 'coding-bunny-image-optimizer-lite')); ?>
					<?php elseif ($active_tab === 'resizing'): ?>
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><label for="enable_resize"><?php esc_html_e( 'Automatic Resizing', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" id="enable_resize" name="enable_resize" value="1" <?php checked( $enable_resize, '1' ); ?> />
										<span class="cbio-slider"></span>
										<?php esc_html_e( 'Images uploaded to your site are automatically resized.', 'coding-bunny-image-optimizer-lite' ); ?>
									</label>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row">
									<label for="max_width"><?php esc_html_e( 'Max. width (px)', 'coding-bunny-image-optimizer-lite' ); ?></label>
								</th>
								<td>
									<input type="number" id="max_width" name="max_width" value="<?php echo esc_attr( $max_width ); ?>" min="0" />
								</td>							
							</tr>
							<tr valign="top">
								<th scope="row">
									<label for="max_height"><?php esc_html_e( 'Max. height (px)', 'coding-bunny-image-optimizer-lite' ); ?></label>
								</th>
								<td>
									<input type="number" id="max_height" name="max_height" value="<?php echo esc_attr( $max_height ); ?>" min="0" />
									<p class="cbio-notes"><?php esc_html_e('Set maximum dimensions for height and width of your images.', 'coding-bunny-image-optimizer-lite'); ?></p>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><label for="disable_big_image_threshold"><?php esc_html_e('Disable Big Image Threshold', 'coding-bunny-image-optimizer-lite'); ?></label></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" id="disable_big_image_threshold" name="disable_big_image_threshold" value="1" <?php checked($disable_big_image_threshold, '1'); ?> />
										<span class="cbio-slider"></span>
										<?php esc_html_e('As of WordPress 5.3, large uploaded images are resized to a maximum width and height of 2560px. If larger images are desired, enable this setting.', 'coding-bunny-image-optimizer-lite'); ?>
									</label>
								</td>
							</tr>
						</table>
						<?php submit_button(esc_html__('Save Settings', 'coding-bunny-image-optimizer-lite')); ?>
					<?php elseif ($active_tab === 'lazy'): ?>
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><label for="enable_lazyload"><?php esc_html_e( 'Lazy Loading', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" id="enable_lazyload" name="enable_lazyload" value="1" <?php checked( get_option('cbio_enable_lazyload', '0'), '1' ); ?> />
										<span class="cbio-slider"></span>
										<?php esc_html_e( 'Your images load only when they are visible to the user.', 'coding-bunny-image-optimizer-lite' ); ?>										
									</label>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><label for="enable_lcp_preload"><?php esc_html_e('Preload Critical Images', 'coding-bunny-image-optimizer-lite'); ?></label></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" id="enable_lcp_preload" name="enable_lcp_preload" value="1" <?php checked($enable_lcp_preload, '1'); ?> />
										<span class="cbio-slider"></span>
										<?php esc_html_e('Preload the main image for better LCP and Core Web Vitals scores.', 'coding-bunny-image-optimizer-lite'); ?>
									</label>
								</td>
							</tr>											
						</table>
						<div class="cbio-info">
							<strong><?php esc_html_e('INFO:', 'coding-bunny-image-optimizer-lite'); ?></strong>
							<?php esc_html_e('Images that are "above the fold" (i.e., immediately visible when the page loads) will NOT be lazy loaded.', 'coding-bunny-image-optimizer-lite'); ?>
						</div>
						<?php submit_button(esc_html__('Save Settings', 'coding-bunny-image-optimizer-lite')); ?>
					<?php endif; ?>
				</form>
			</div>
		</div>
		<p>
			© <?php echo esc_html(gmdate('Y')); ?> - 
			<?php esc_html_e('Powered by CodingBunny', 'coding-bunny-image-optimizer-lite'); ?> |
			<a href="https://coding-bunny.com/support/" target="_blank" rel="noopener"><?php esc_html_e('Support', 'coding-bunny-image-optimizer-lite'); ?></a> |
			<a href="https://coding-bunny.com/documentation/image-optimizer-doc/" target="_blank" rel="noopener"><?php esc_html_e('Documentation', 'coding-bunny-image-optimizer-lite'); ?></a> |
			<a href="https://coding-bunny.com/changelog/" target="_blank" rel="noopener"><?php esc_html_e('Changelog', 'coding-bunny-image-optimizer-lite'); ?></a> |
			<a href="https://coding-bunny.com/image-optimizer/" target="_blank" rel="noopener" style="font-weight: bold; color: red;"><?php esc_html_e('Upgrade to PRO', 'coding-bunny-image-optimizer-lite'); ?></a>			
		</p>
	</div>
	<?php
}

add_action('admin_enqueue_scripts', function($hook) {
	if (strpos($hook, 'coding-bunny-image-optimizer-lite') !== false) {
		wp_enqueue_script('cbio-scripts', plugin_dir_url(__DIR__) . 'assets/js/scripts.js', array(), '1.0', true);

		wp_localize_script('cbio-scripts', 'cbio_vars', [
			'ajax_url'            => admin_url('admin-ajax.php'),
			'nonce'               => wp_create_nonce('convert_webp_nonce'),
			'convert_format'      => get_option('cbio_convert_format', 'webp'),
			'delete_original'     => get_option('cbio_delete_original', '0'),
			]);
		}
	});
	
	add_action('admin_enqueue_scripts', function($hook){
		$convert_method = get_option('cbio_convert_method', 'server');
		if ( $convert_method !== 'browser' ) {
			return;
		}

		$allowed = array('upload.php','media-new.php','post.php','post-new.php');
		if ( ! in_array($hook, $allowed, true) ) {
			return;
		}

		$plugin_dir = plugin_dir_path(__DIR__);
		$js_file_path = $plugin_dir . 'assets/js/browser-convert.js';

		if ( ! file_exists($js_file_path) ) {
			error_log('[CBIO] browser-convert.js non trovato in: ' . $js_file_path);
			return;
		}

		$js_file_url = plugin_dir_url(__DIR__) . 'assets/js/browser-convert.js';

		wp_enqueue_script(
		'cbio-browser-convert',
		$js_file_url,
		array('jquery', 'plupload-all', 'media-views'),
		filemtime($js_file_path),
		true
	);

	$format            = get_option('cbio_convert_format', 'webp');
	$quality_webp      = (int) get_option('cbio_quality_webp', 80);
	$quality_avif      = (int) get_option('cbio_quality_avif', 80);
	$enable_conversion = get_option('cbio_enable_conversion', '1');

	wp_localize_script('cbio-browser-convert', 'cbioBrowserConvertData', array(
		'method'            => $convert_method,
		'format'            => $format,
		'quality_webp'      => $quality_webp,
		'quality_avif'      => $quality_avif,
		'enable_conversion' => $enable_conversion,
		'fallback_server'   => true,
		'i18n'              => array(
			'preparing'   => __('Preparing images...', 'coding-bunny-image-optimizer'),
			'converted'   => __('Converted in browser', 'coding-bunny-image-optimizer'),
			'skipped'     => __('Skipped (not convertible)', 'coding-bunny-image-optimizer'),
			'failed'      => __('Browser conversion failed, using original.', 'coding-bunny-image-optimizer'),
			'unsupported' => __('Format not supported in this browser, using original.', 'coding-bunny-image-optimizer'),
		),
	));
	});