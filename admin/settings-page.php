<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

include_once plugin_dir_path(__DIR__) . '/includes/image-convert.php';
include_once plugin_dir_path(__DIR__) . '/includes/image-resize.php';

function cbio_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$disable_right_click = get_option('cbio_disable_right_click', '0');

	if ( isset( $_POST['submit'] ) ) {
		check_admin_referer( 'coding_bunny_image_settings_update' );

		$max_width = isset( $_POST['max_width'] ) ? absint( $_POST['max_width'] ) : 1000;
		$max_height = isset( $_POST['max_height'] ) ? absint( $_POST['max_height'] ) : 1000;
		$convert_format = isset( $_POST['convert_format'] ) ? sanitize_text_field( wp_unslash( $_POST['convert_format'] ) ) : 'webp';
		$enable_resize = isset( $_POST['enable_resize'] ) ? '1' : '0';
		$enable_conversion = isset( $_POST['enable_conversion'] ) ? '1' : '0';
		$enabled_image_sizes = isset( $_POST['enabled_image_sizes'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['enabled_image_sizes'] ) ) : [];
		$delete_original = isset( $_POST['delete_original'] ) ? '1' : '0';
		$disable_big_image_threshold = isset( $_POST['disable_big_image_threshold'] ) ? '1' : '0';
		$disable_right_click = isset( $_POST['disable_right_click'] ) ? '1' : '0';

		update_option( 'cbio_max_width', $max_width );
		update_option( 'cbio_max_height', $max_height );
		update_option( 'cbio_convert_format', $convert_format );
		update_option( 'cbio_enable_resize', $enable_resize );
		update_option( 'cbio_enable_conversion', $enable_conversion );
		update_option( 'cbio_enabled_image_sizes', $enabled_image_sizes );
		update_option( 'cbio_delete_original', $delete_original );
		update_option( 'cbio_disable_big_image_threshold', $disable_big_image_threshold );
		update_option( 'cbio_disable_right_click', $disable_right_click );
	}

	$max_width = get_option( 'cbio_max_width', 1000 );
	$max_height = get_option( 'cbio_max_height', 1000 );
	$convert_format = get_option( 'cbio_convert_format', 'webp' );
	$enable_resize = get_option( 'cbio_enable_resize', '1' );
	$enable_conversion = get_option( 'cbio_enable_conversion', '1' );
	$enabled_image_sizes = get_option( 'cbio_enabled_image_sizes', array() );
	$using_gd = extension_loaded( 'gd' );
	$using_imagick = extension_loaded( 'imagick' );
	$delete_original = get_option( 'cbio_delete_original', '1' );
	$disable_big_image_threshold = get_option( 'cbio_disable_big_image_threshold', '0' );	

	?>

	<div class="wrap">
		<h1><?php esc_html_e( 'CodingBunny Image Optimizer LITE', 'coding-bunny-image-optimizer-lite' ); ?> 
			<span>v<?php echo esc_html( CBIO_VERSION ); ?></span></h1>
			<form method="post" action="">
				<?php wp_nonce_field( 'coding_bunny_image_settings_update' ); ?>
				<div class="cbio-content">
					<div class="cbio-section">
						<div class="cbio-header-section">
							<h3><?php esc_html_e( 'Automatic Conversion', 'coding-bunny-image-optimizer-lite' ); ?></h3>
							<p>
								<?php esc_html_e( 'When you upload images to the site, they are automatically converted to WebP or AVIF.', 'coding-bunny-image-optimizer-lite' ); ?>
							</p>
						</div>
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><label for="enable_conversion"><?php esc_html_e( 'Enable Conversion', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" id="enable_conversion" name="enable_conversion" value="1" <?php checked( $enable_conversion, '1' ); ?> />
										<span class="cbio-slider"></span>
										<?php esc_html_e( 'Convert images to the selected format.', 'coding-bunny-image-optimizer-lite' ); ?>
									</label>
									<p class="cbio-notes"><?php esc_html_e('Set the conversion format between WebP and AVIF. Only JPEG, PNG, GIF or HEIC images will be converted.', 'coding-bunny-image-optimizer-lite'); ?></p>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><label for="convert_format"><?php esc_html_e( 'Conversion Format', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<div class="cbio-radio-button-wrapper">
										<input type="radio" id="convert_format_webp" name="convert_format" value="webp" <?php checked( $convert_format, 'webp' ); ?> />
										<label for="convert_format_webp" class="cbio-radio-label"><?php esc_html_e( 'WebP', 'coding-bunny-image-optimizer-lite' ); ?></label>
										<input type="radio" id="convert_format_webp" name="convert_format" value="webp"/>
										<label for="convert_format_webp" class="cbio-radio-label"><?php esc_html_e( 'AVIF', 'coding-bunny-image-optimizer-lite' ); ?></label>
										<span class="cbio-pro-label">Only PRO</span>
									</div>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><label for="quality_webp"><?php esc_html_e( 'WEBP Quality', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<p class="cbio-pro-label">Only PRO</p>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><label for="quality_avif"><?php esc_html_e( 'AVIF Quality', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<p class="cbio-pro-label">Only PRO</p>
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
									<p class="cbio-notes"><?php esc_html_e('Disable this option to keep a copy of the original images so that you can restore them at any time. Note: Keeping a copy of the original images can significantly increase the size of the uploads folder.', 'coding-bunny-image-optimizer-lite'); ?></p>
								</td>
							</tr>
						</table>						
						<?php submit_button(esc_html__('Save Settings', 'coding-bunny-image-optimizer-lite')); ?>
					</div>
					<div class="cbio-section">
						<h3><?php esc_html_e( 'Automatic Resizing', 'coding-bunny-image-optimizer-lite' ); ?></h3>
						<p>
							<?php esc_html_e( 'When you upload images to your site, they will be resized automatically.', 'coding-bunny-image-optimizer-lite' ); ?>
						</p>
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><label for="enable_resize"><?php esc_html_e( 'Enable Resizing', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" id="enable_resize" name="enable_resize" value="1" <?php checked( $enable_resize, '1' ); ?> />
										<span class="cbio-slider"></span>
										<?php esc_html_e( 'Resizes images to the size below.', 'coding-bunny-image-optimizer-lite' ); ?>
									</label>
									<p class="cbio-notes"><?php esc_html_e('Set maximum dimensions for height and width of your images.', 'coding-bunny-image-optimizer-lite'); ?></p>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><label for="max_width"><?php esc_html_e( 'Max. width (px)', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td><input type="number" id="max_width" name="max_width" value="<?php echo esc_attr( $max_width ); ?>" min="0" /></td>							
							</tr>
							<tr valign="top">
								<th scope="row"><label for="max_height"><?php esc_html_e( 'Max. height (px)', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td><input type="number" id="max_height" name="max_height" value="<?php echo esc_attr( $max_height ); ?>" min="0" /></td>
							</tr>
							<tr valign="top">
								<th scope="row"><label for="disable_big_image_threshold"><?php esc_html_e('Big Image Threshold', 'coding-bunny-image-optimizer-lite'); ?></label></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" id="disable_big_image_threshold" name="disable_big_image_threshold" value="1" <?php checked($disable_big_image_threshold, '1'); ?> />
										<span class="cbio-slider"></span>
										<?php esc_html_e('Disable default big image threshold.', 'coding-bunny-image-optimizer-lite'); ?>
									</label>
									<p class="cbio-notes"><?php esc_html_e('As of WordPress 5.3, large uploaded images are resized to a maximum width and height of 2560px. If larger images are desired, enable this setting.', 'coding-bunny-image-optimizer-lite'); ?></p>
								</td>
							</tr>
						</table>					
						<?php submit_button(esc_html__('Save Settings', 'coding-bunny-image-optimizer-lite')); ?>
					</div>
					<div class="cbio-section">
						<h3><?php esc_html_e( 'Default Image Sizes', 'coding-bunny-image-optimizer-lite' ); ?></h3>
						<p>
							<?php esc_html_e( 'WordPress generates multiple thumbnails for each uploaded image. Choose which of these thumbnails you want to include when the images are optimized.', 'coding-bunny-image-optimizer-lite' ); ?>
						</p>
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><?php esc_html_e( 'Image size', 'coding-bunny-image-optimizer-lite' ); ?></th>
								<td>
									<p class="cbio-pro-label">Only PRO</p>
								</td>
							</tr>
						</table>
						<?php submit_button(esc_html__('Save Settings', 'coding-bunny-image-optimizer-lite')); ?>
					</div>
					<div class="cbio-section">
						<h3><?php esc_html_e( 'More Options', 'coding-bunny-image-optimizer-lite' ); ?></h3>
						<p>
							<?php esc_html_e( 'Enable more options.', 'coding-bunny-image-optimizer-lite' ); ?>
						</p>
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><label for="show_bulk_toolbar"><?php esc_html_e( 'Bulk Image Optimization', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<p class="cbio-pro-label">Only PRO</p>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><label for="batch_size"><?php esc_html_e( 'Images Batch Size', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<p class="cbio-pro-label">Only PRO</p>
								</td>
							</tr>			
							<tr valign="top">
								<th scope="row"><label for="disable_right_click"><?php esc_html_e( 'Image Protection', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" id="disable_right_click" name="disable_right_click" value="1" <?php checked( $disable_right_click, '1' ); ?> />
										<span class="cbio-slider"></span>
										<?php esc_html_e( 'Disable right-click context menu on images.', 'coding-bunny-image-optimizer-lite' ); ?>
									</label>
									<p class="cbio-notes"><?php esc_html_e('This option prevents context menu (right-click) and dragging images onto the page.', 'coding-bunny-image-optimizer-lite'); ?></p>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><label for="watermark"><?php esc_html_e( 'Watermark', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<p class="cbio-pro-label">Only PRO</p>
								</td>
							</tr>					
							<tr valign="top">
								<th scope="row"><label for="toggle-unused-images"><?php esc_html_e( 'Unused Images Finder', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<p class="cbio-pro-label">Only PRO</p>
								</td>
							</tr>
						</table>
						<?php submit_button(esc_html__('Save Settings', 'coding-bunny-image-optimizer-lite')); ?>
					</div>		
				</div>
			</form>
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