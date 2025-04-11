<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

include_once plugin_dir_path(__DIR__) . '/includes/image-stats.php';
include_once plugin_dir_path(__DIR__) . '/includes/image-convert.php';
include_once plugin_dir_path(__DIR__) . '/includes/image-resize.php';

function cbio_lite_settings_page() {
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
		$delete_original = isset( $_POST['delete_original'] ) ? '1' : '0';
		$disable_big_image_threshold = isset( $_POST['disable_big_image_threshold'] ) ? '1' : '0';
		$disable_right_click = isset( $_POST['disable_right_click'] ) ? '1' : '0';

		update_option( 'cbio_max_width', $max_width );
		update_option( 'cbio_max_height', $max_height );
		update_option( 'cbio_convert_format', $convert_format );
		update_option( 'cbio_enable_resize', $enable_resize );
		update_option( 'cbio_enable_conversion', $enable_conversion );
		update_option( 'cbio_delete_original', $delete_original );
		update_option( 'cbio_disable_big_image_threshold', $disable_big_image_threshold );
		update_option( 'cbio_disable_right_click', $disable_right_click );
	}

	$max_width = get_option( 'cbio_max_width', 1000 );
	$max_height = get_option( 'cbio_max_height', 1000 );
	$convert_format = get_option( 'cbio_convert_format', 'webp' );
	$enable_resize = get_option( 'cbio_enable_resize', '1' );
	$enable_conversion = get_option( 'cbio_enable_conversion', '1' );
	$using_gd = extension_loaded( 'gd' );
	$using_imagick = extension_loaded( 'imagick' );
	$gd_class = $using_gd ? 'cbio-enabled-lib' : 'cbio-disabled-lib';
	$imagick_class = $using_imagick ? 'cbio-enabled-lib' : 'cbio-disabled-lib';
	$image_stats = cbio_lite_get_image_stats();
	$delete_original = get_option( 'cbio_delete_original', '1' );
	$disable_big_image_threshold = get_option( 'cbio_disable_big_image_threshold', '0' );

	?>

	<div class="wrap">
		<h1><?php esc_html_e( 'CodingBunny Image Optimizer Lite', 'coding-bunny-image-optimizer-lite' ); ?> 
			<span>v<?php echo esc_html( CBIO_LITE_VERSION ); ?></span></h1>
			<form method="post" action="">
				<?php wp_nonce_field( 'coding_bunny_image_settings_update' ); ?>
				<div class="cbio-content">
					<div class="cbio-section">
						<div class="cbio-header-section">
							<h3>
								<span class="cbio-header-icon">
									<img src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . '../assets/images/cb-convert.svg' ); ?>" alt="<?php esc_attr_e( 'Automatic Conversion', 'coding-bunny-image-optimizer-lite' ); ?>" />
								</span>
								<?php esc_html_e( 'Automatic Conversion', 'coding-bunny-image-optimizer-lite' ); ?>
							</h3>
							<p>
								<?php esc_html_e( 'When you upload images to the site, they are automatically converted to WebP.', 'coding-bunny-image-optimizer-lite' ); ?>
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
						<div class="cbio-header-section">
							<h3>
								<span class="cbio-header-icon">
									<img src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . '../assets/images/cb-resize.svg' ); ?>" alt="<?php esc_attr_e( 'Automatic Resizing', 'coding-bunny-image-optimizer-lite' ); ?>" />
								</span>
								<?php esc_html_e( 'Automatic Resizing', 'coding-bunny-image-optimizer-lite' ); ?>
							</h3>
							<p>
								<?php esc_html_e( 'When you upload images to your site, they will be resized automatically.', 'coding-bunny-image-optimizer-lite' ); ?>
							</p>
						</div>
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
							<tr valign="top">
								<th scope="row"><label for="disable_right_click"><?php esc_html_e( 'Image Protection', 'coding-bunny-image-optimizer' ); ?></label></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" id="disable_right_click" name="disable_right_click" value="1" <?php checked( $disable_right_click, '1' ); ?> />
										<span class="cbio-slider"></span>
										<?php esc_html_e( 'Disable right-click context menu on images.', 'coding-bunny-image-optimizer' ); ?>
									</label>
									<p class="cbio-notes"><?php esc_html_e('This option prevents context menu (right-click) and dragging images onto the page.', 'coding-bunny-image-optimizer'); ?></p>
								</td>
							</tr>
						</table>					
						<?php submit_button(esc_html__('Save Settings', 'coding-bunny-image-optimizer-lite')); ?>
					</div>
					<div class="cbio-section">
						<div class="cbio-header-section">
							<h3>
								<span class="cbio-header-icon">
									<img src="<?php echo esc_url(plugin_dir_url(__FILE__) . '../assets/images/cb-info.svg'); ?>" alt="<?php esc_attr_e('System Info', 'coding-bunny-image-optimizer-lite'); ?>" />
								</span>
								<?php esc_html_e('System Info', 'coding-bunny-image-optimizer-lite'); ?>
							</h3>
							<p><?php esc_html_e('Shows installed PHP modules and statistics on library images.', 'coding-bunny-image-optimizer-lite'); ?></p>
						</div>
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><label for="php-modules"><?php esc_html_e('PHP Modules:', 'coding-bunny-image-optimizer-lite'); ?></label></th>
								<td>
									<span class="cbio-php-module-label <?php echo esc_attr($gd_class); ?>">GD</span>
									<span class="cbio-php-module-label <?php echo esc_attr($imagick_class); ?>">Imagick</span>
								</td>
							</tr>
						</table>
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><?php esc_html_e('Images Optimised:', 'coding-bunny-image-optimizer-lite'); ?></th>
								<td><?php echo esc_html(number_format($image_stats['optimized_percentage'], 2)); ?>%</td>
								<th scope="row"><?php esc_html_e('Total Images:', 'coding-bunny-image-optimizer-lite'); ?></th>
								<td><?php echo esc_html($image_stats['total_count']); ?></td>
								<th scope="row"><?php esc_html_e('Total Size:', 'coding-bunny-image-optimizer-lite'); ?></th>
								<td><?php echo esc_html(number_format($image_stats['total_size'], 2)); ?> MB</td>
							</tr>
							<tr valign="top">
								<th scope="row"><?php esc_html_e('JPEG Images:', 'coding-bunny-image-optimizer-lite'); ?></th>
								<td><?php echo esc_html($image_stats['image_counts']['jpeg']); ?></td>
								<th scope="row"><?php esc_html_e('PNG Images:', 'coding-bunny-image-optimizer-lite'); ?></th>
								<td><?php echo esc_html($image_stats['image_counts']['png']); ?></td>
								<th scope="row"><?php esc_html_e('GIF Images:', 'coding-bunny-image-optimizer-lite'); ?></th>
								<td><?php echo esc_html($image_stats['image_counts']['gif']); ?></td>
							</tr>
							<tr valign="top">
								<th scope="row"><?php esc_html_e('SVG Images:', 'coding-bunny-image-optimizer-lite'); ?></th>
								<td><?php echo esc_html($image_stats['image_counts']['svg']); ?></td>
								<th scope="row"><?php esc_html_e('WEBP Images:', 'coding-bunny-image-optimizer-lite'); ?></th>
								<td><?php echo esc_html($image_stats['image_counts']['webp']); ?></td>
								<th scope="row"><?php esc_html_e('AVIF Images:', 'coding-bunny-image-optimizer-lite'); ?></th>
								<td><?php echo esc_html($image_stats['image_counts']['avif']); ?></td>
							</tr>
						</table>
						<p>
							<a href="<?php echo esc_url(admin_url('upload.php')); ?>" class="button-primary"><?php esc_html_e('Go to Media Library', 'coding-bunny-image-optimizer-lite'); ?></a>
						</p>	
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