<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

include_once plugin_dir_path(__DIR__) . 'includes/image-convert.php';
include_once plugin_dir_path(__DIR__) . 'includes/image-resize.php';
include_once plugin_dir_path(__DIR__) . 'includes/image-lazyload.php';

function cbio_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$enable_lcp_preload     = get_option('cbio_enable_lcp_preload', '0');
	$active_tab             = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : 'conversion';

	if ( isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' ) {
		check_admin_referer('coding_bunny_image_settings_update');
		$current_tab = isset($_POST['tab']) ? sanitize_text_field(wp_unslash($_POST['tab'])) : $active_tab;

		if ( $current_tab === 'conversion' ) {
			$convert_format     = isset( $_POST['convert_format'] ) ? sanitize_text_field( wp_unslash( $_POST['convert_format'] ) ) : 'webp';
			$enable_conversion  = isset( $_POST['enable_conversion'] ) ? '1' : '0';
			$delete_original    = isset( $_POST['delete_original'] ) ? '1' : '0';
			$convert_method     = isset( $_POST['convert_method'] ) ? sanitize_text_field( wp_unslash($_POST['convert_method']) ) : 'server';
			if ( ! in_array( $convert_method, array('server','browser'), true ) ) {
				$convert_method = 'server';
			}

			update_option( 'cbio_convert_format', $convert_format );
			update_option( 'cbio_enable_conversion', $enable_conversion );
			update_option( 'cbio_delete_original', $delete_original );
			update_option( 'cbio_convert_method', $convert_method );
		}
		elseif ( $current_tab === 'resizing' ) {
			$max_width                  = isset( $_POST['max_width'] ) ? absint( $_POST['max_width'] ) : 1000;
			$max_height                 = isset( $_POST['max_height'] ) ? absint( $_POST['max_height'] ) : 1000;
			$enable_resize              = isset( $_POST['enable_resize'] ) ? '1' : '0';
			$disable_big_image_threshold = isset( $_POST['disable_big_image_threshold'] ) ? '1' : '0';

			update_option( 'cbio_max_width', $max_width );
			update_option( 'cbio_max_height', $max_height );
			update_option( 'cbio_enable_resize', $enable_resize );
			update_option( 'cbio_disable_big_image_threshold', $disable_big_image_threshold );
		}
		elseif ( $current_tab === 'lazy' ) {
			$enable_lazyload    = isset( $_POST['enable_lazyload'] ) ? '1' : '0';
			$enable_lcp_preload = isset( $_POST['enable_lcp_preload'] ) ? '1' : '0';

			update_option( 'cbio_enable_lazyload', $enable_lazyload );
			update_option( 'cbio_enable_lcp_preload', $enable_lcp_preload );
		}
	}

	$max_width                = get_option( 'cbio_max_width', 1000 );
	$max_height               = get_option( 'cbio_max_height', 1000 );
	$convert_format           = get_option( 'cbio_convert_format', 'webp' );
	$enable_resize            = get_option( 'cbio_enable_resize', '1' );
	$enable_conversion        = get_option( 'cbio_enable_conversion', '1' );
	$using_gd                 = extension_loaded( 'gd' );
	$using_imagick            = extension_loaded( 'imagick' );
	$delete_original          = get_option( 'cbio_delete_original', '1' );
	$disable_big_image_threshold = get_option( 'cbio_disable_big_image_threshold', '0' );	
	$enable_lazyload          = get_option( 'cbio_enable_lazyload', '0' );
	$alt_text_template        = get_option('cbio_alt_text_template', '{filename}');
	$convert_method           = get_option('cbio_convert_method', 'server');

	?>
	<div class="wrap cbio-dashboard">
		<h1 class="screen-reader-text">CodingBunny Image Optimizer LITE</h1>
		<div class="cbio-header">
			<?php $logo_url = plugins_url( 'assets/images/cbio-logo.svg', dirname( __DIR__ ) . '/coding-bunny-image-optimizer-lite.php' ); ?>
			<div class="cbio-header-left">
				<img src="<?php echo esc_url( $logo_url ); ?>"
				alt="<?php echo esc_attr__( 'CodingBunny logo', 'coding-bunny-image-optimizer-lite' ); ?>"
				class="cbio-logo" />
				<div class="cbio-title">
					<p>
						<?php esc_html_e( 'CodingBunny Image Optimizer PRO', 'coding-bunny-image-optimizer-lite' ); ?>
						<span class="cbio-version">
							v<?php echo defined( 'CBIO_VERSION' ) ? esc_html( CBIO_VERSION ) : ''; ?>
						</span>
					</p>
				</div>
			</div>
			<div class="cbio-header-right">
				<p class="cbio-doc-block">
					<span class="cbio-doc-text">
						<?php esc_html_e( 'Need help or have questions?', 'coding-bunny-image-optimizer-lite' ); ?><br />
						<a class="cbio-doc-text" href="https://coding-bunny.com/doc-category/image-optimizer/" target="_blank">
							<?php esc_html_e( 'Check our documentation.', 'coding-bunny-image-optimizer-lite' ); ?>
						</a>
					</span>
				</p>
			</div>
		</div>
		<div class="cbio-ic-wrap">
			<nav class="cbio-ic-tabs" aria-label="<?php esc_attr_e('Image Optimizer tabs', 'coding-bunny-image-optimizer-lite'); ?>">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=coding-bunny-image-optimizer-lite&tab=conversion' ) ); ?>" 
					class="cbio-ic-tab<?php echo ($active_tab === 'conversion') ? ' cbio-ic-tab-active' : ''; ?>">
					<span class="dashicons dashicons-update"></span>
					<?php esc_html_e('Conversion', 'coding-bunny-image-optimizer-lite'); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=coding-bunny-image-optimizer-lite&tab=resizing' ) ); ?>" 
					class="cbio-ic-tab<?php echo ($active_tab === 'resizing') ? ' cbio-ic-tab-active' : ''; ?>">
					<span class="dashicons dashicons-editor-contract"></span>
					<?php esc_html_e('Resizing', 'coding-bunny-image-optimizer-lite'); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=coding-bunny-image-optimizer-lite&tab=lazy' ) ); ?>" 
					class="cbio-ic-tab<?php echo ($active_tab === 'lazy') ? ' cbio-ic-tab-active' : ''; ?>">
					<span class="dashicons dashicons-dashboard"></span>
					<?php esc_html_e('Lazy Load & Preload', 'coding-bunny-image-optimizer-lite'); ?>
				</a>
			</nav>
			<div class="cbio-ic-content">
				<form method="post" action="">
					<?php wp_nonce_field( 'coding_bunny_image_settings_update' ); ?>
					<input type="hidden" name="tab" value="<?php echo esc_attr($active_tab); ?>">

					<?php if ( $active_tab === 'conversion' ): ?>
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
									<label for="convert_method_server"><?php esc_html_e('Conversion Engine', 'coding-bunny-image-optimizer-lite'); ?></label>
								</th>
								<td>
									<div class="cbio-radio-button-wrapper">
										<input type="radio" id="convert_method_server" name="convert_method" value="server" <?php checked( $convert_method, 'server' ); ?> />
										<label for="convert_method_server" class="cbio-radio-label">
											<span class="dashicons dashicons-database"></span>
											<?php esc_html_e('Server', 'coding-bunny-image-optimizer-lite'); ?>
										</label>
									</div>
									<div class="cbio-radio-button-wrapper">
										<input type="radio" id="convert_method_browser" name="convert_method" value="browser" <?php checked( $convert_method, 'browser' ); ?> />
										<label for="convert_method_browser" class="cbio-radio-label">
											<span class="dashicons dashicons-admin-site-alt3"></span>
											<?php esc_html_e('Browser', 'coding-bunny-image-optimizer-lite'); ?>
										</label>
									</div>
									<p class="cbio-notes">
										<?php esc_html_e('Choose whether to automatically convert images via server or browser.', 'coding-bunny-image-optimizer-lite'); ?>
									</p>
								</td>													
							</tr>
							<tr valign="top">
								<td colspan="2">
									<div class="cbio-info">
										<?php esc_html_e('INFO: Browser mode reduces the load on the server, but requires that the browser supports conversion to WebP. Currently supported browsers are: Chrome, Firefox, Edge, and Opera.' , 'coding-bunny-image-optimizer-lite'); ?>
									</div>
									<div class="cbio-warning">
										<?php esc_html_e('WARNING: Browser conversion works only when you upload new images. To convert the ones already in your library, please use the server mode.' , 'coding-bunny-image-optimizer-lite'); ?>
									</div>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row">
									<label for="convert_format_webp"><?php esc_html_e( 'Conversion Format', 'coding-bunny-image-optimizer-lite' ); ?></label>
								</th>
								<td>
									<div class="cbio-radio-button-wrapper">
										<input type="radio" id="convert_format_webp" name="convert_format" value="webp" <?php checked( $convert_format, 'webp' ); ?> />
										<label for="convert_format_webp" class="cbio-radio-label"><?php esc_html_e( 'WebP', 'coding-bunny-image-optimizer-lite' ); ?></label>
									</div>
									<div class="cbio-radio-button-wrapper">
										<input type="radio" id="convert_format_avif" name="convert_format" value="avif" <?php checked( $convert_format, 'avif' ); ?> />
										<label for="convert_format_avif" class="cbio-radio-label"><?php esc_html_e( 'AVIF', 'coding-bunny-image-optimizer-lite' ); ?></label>
									</div>
									<p class="cbio-notes">
										<?php esc_html_e('Set the conversion format between WebP and AVIF. Only JPEG, PNG or GIF images will be converted.', 'coding-bunny-image-optimizer-lite'); ?>
									</p>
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
							<?php esc_html_e('WARNING: Before deleting any images, make sure you have made a complete backup of your site and files. Deletion is irreversible.', 'coding-bunny-image-optimizer-lite'); ?>
						</div>
						<?php submit_button( esc_html__('Save Settings', 'coding-bunny-image-optimizer-lite') ); ?>

					<?php elseif ( $active_tab === 'resizing' ): ?>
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
						<?php submit_button( esc_html__('Save Settings', 'coding-bunny-image-optimizer-lite') ); ?>

					<?php elseif ( $active_tab === 'sizes' ): ?>
						<div class="cbio-info">
							<?php esc_html_e('INFO: WordPress generates multiple thumbnails for each uploaded image. Choose which of these thumbnails you want to include when the images are optimized.', 'coding-bunny-image-optimizer-lite'); ?>
						</div>

					<?php elseif ( $active_tab === 'lazy' ): ?>
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><label for="enable_lazyload"><?php esc_html_e( 'Lazy Loading', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" id="enable_lazyload" name="enable_lazyload" value="1" <?php checked( $enable_lazyload, '1' ); ?> />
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
							<?php esc_html_e('INFO: Images that are "above the fold" (i.e., immediately visible when the page loads) will NOT be lazy loaded.', 'coding-bunny-image-optimizer-lite'); ?>
						</div>
						<?php submit_button( esc_html__('Save Settings', 'coding-bunny-image-optimizer-lite') ); ?>

					<?php endif; ?>
				</form>
			</div>
		</div>
	</div>
	<?php
}

add_action('admin_enqueue_scripts', function($hook) {
	if (strpos($hook, 'coding-bunny-image-optimizer-lite') !== false) {
		wp_enqueue_script(
		'cbio-scripts',
		plugin_dir_url(__DIR__) . 'assets/js/cbio-scripts.js',
		[],
		'1.0',
		true
	);
}

$convert_method = get_option('cbio_convert_method', 'server');
if ($convert_method === 'browser') {
	$allowed = ['upload.php', 'media-new.php', 'post.php', 'post-new.php'];
	if (in_array($hook, $allowed, true)) {
		$js_file_path = plugin_dir_path(__DIR__) . 'assets/js/browser-convert.js';
		if (file_exists($js_file_path)) {
			$js_file_url = plugin_dir_url(__DIR__) . 'assets/js/browser-convert.js';
			wp_enqueue_script(
			'cbio-browser-convert',
			$js_file_url,
			['jquery', 'plupload-all', 'media-views'],
			filemtime($js_file_path),
			true
		);

		wp_localize_script('cbio-browser-convert', 'cbioBrowserConvertData', [
			'method'            => $convert_method,
			'format'            => get_option('cbio_convert_format', 'webp'),
			'quality_webp'      => (int) get_option('cbio_quality_webp', 80),
			'quality_avif'      => (int) get_option('cbio_quality_avif', 80),
			'enable_conversion' => get_option('cbio_enable_conversion', '1'),
			'force_reoptimize' => get_option('cbio_force_reoptimize', '0') === '1',
			'fallback_server'   => true,
			'i18n'              => [
			'preparing'   => __('Preparing images...', 'coding-bunny-image-optimizer-lite'),
			'converted'   => __('Converted in browser', 'coding-bunny-image-optimizer-lite'),
			'skipped'     => __('Skipped (not convertible)', 'coding-bunny-image-optimizer-lite'),
			'failed'      => __('Browser conversion failed, using original.', 'coding-bunny-image-optimizer-lite'),
			'unsupported' => __('Format not supported in this browser, using original.', 'coding-bunny-image-optimizer-lite'),
		],
		]);
	}
}
}
});