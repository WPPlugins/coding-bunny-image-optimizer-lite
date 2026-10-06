<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

include_once plugin_dir_path(__DIR__) . 'includes/image-convert.php';
include_once plugin_dir_path(__DIR__) . 'includes/image-resize.php';
include_once plugin_dir_path(__DIR__) . 'includes/image-thumbnail.php';
include_once plugin_dir_path(__DIR__) . 'includes/image-alt-generator.php';
include_once plugin_dir_path(__DIR__) . 'includes/image-alt-ai.php';
include_once plugin_dir_path(__DIR__) . 'includes/image-exif.php';
include_once plugin_dir_path(__DIR__) . 'includes/image-lazyload.php';
include_once plugin_dir_path(__DIR__) . 'includes/fix-attachments.php';

function cbio_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$active_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'conversion'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! array_key_exists( $active_tab, cbio_get_settings_tabs() ) ) {
		$active_tab = 'conversion';
	}

	if ( isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' ) {
		check_admin_referer('coding_bunny_image_settings_update');
		$current_tab = isset($_POST['tab']) ? sanitize_text_field(wp_unslash($_POST['tab'])) : $active_tab;

		if ( $current_tab === 'conversion' ) {
			$convert_format     = isset( $_POST['convert_format'] ) ? sanitize_text_field( wp_unslash( $_POST['convert_format'] ) ) : 'webp';
			$enable_conversion  = isset( $_POST['enable_conversion'] ) ? '1' : '0';
			$quality_webp       = isset( $_POST['quality_webp'] ) ? absint( $_POST['quality_webp'] ) : 80;
			$quality_avif       = isset( $_POST['quality_avif'] ) ? absint( $_POST['quality_avif'] ) : 80;
			$remove_metadata_in = isset( $_POST['remove_metadata'] ) ? '1' : '0';
			$delete_original    = isset( $_POST['delete_original'] ) ? '1' : '0';
			$convert_method     = isset( $_POST['convert_method'] ) ? sanitize_text_field( wp_unslash($_POST['convert_method']) ) : 'server';
			if ( ! in_array( $convert_method, array('server','browser'), true ) ) {
				$convert_method = 'server';
			}

			update_option( 'cbio_convert_format', $convert_format );
			update_option( 'cbio_enable_conversion', $enable_conversion );
			update_option( 'cbio_quality_webp', $quality_webp );
			update_option( 'cbio_quality_avif', $quality_avif );
			update_option( 'cbio_remove_metadata', $remove_metadata_in );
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
		elseif ( $current_tab === 'bulk' ) {
			$show_bulk_options_in = isset( $_POST['show_bulk_options'] ) ? '1' : '0';
			$batch_size_in        = isset( $_POST['batch_size'] ) ? absint( $_POST['batch_size'] ) : 5;
			$force_reoptimize = isset($_POST['cbio_force_reoptimize']) ? '1' : '0';

			update_option( 'cbio_show_bulk_options', $show_bulk_options_in );
			update_option( 'cbio_batch_size', $batch_size_in );
			update_option('cbio_force_reoptimize', $force_reoptimize);
		}
		elseif ( $current_tab === 'alttext' ) {
			$enable_auto_alt_text_in     = isset( $_POST['enable_auto_alt_text'] ) ? '1' : '0';
			$force_overwrite_alt_text_in = isset( $_POST['cbio_force_overwrite_alt_text'] ) ? '1' : '0';
			update_option( 'cbio_enable_auto_alt_text', $enable_auto_alt_text_in );
			update_option( 'cbio_force_overwrite_alt_text', $force_overwrite_alt_text_in );
			if ( isset($_POST['cbio_alt_text_template']) ) {
				$template = sanitize_text_field( wp_unslash($_POST['cbio_alt_text_template']) );
				update_option('cbio_alt_text_template', $template);
			}

			$alt_method = isset( $_POST['cbio_alt_method'] ) ? sanitize_key( wp_unslash( $_POST['cbio_alt_method'] ) ) : 'template';
			update_option( 'cbio_alt_method', in_array( $alt_method, array( 'template', 'ai' ), true ) ? $alt_method : 'template' );

			$ai_provider = isset( $_POST['cbio_ai_provider'] ) ? sanitize_key( wp_unslash( $_POST['cbio_ai_provider'] ) ) : 'openai';
			$previous_provider = get_option( 'cbio_ai_provider', 'openai' );
			if ( ! array_key_exists( $ai_provider, cbio_ai_providers() ) ) {
				$ai_provider = 'openai';
			}
			update_option( 'cbio_ai_provider', $ai_provider );

			$ai_model = isset( $_POST['cbio_ai_model'] ) ? sanitize_text_field( wp_unslash( $_POST['cbio_ai_model'] ) ) : '';
			if ( $previous_provider !== $ai_provider ) {
				$ai_model = '';
			}
			update_option( 'cbio_ai_model', $ai_model );

			$ai_language = isset( $_POST['cbio_ai_language'] ) ? sanitize_text_field( wp_unslash( $_POST['cbio_ai_language'] ) ) : '';
			update_option( 'cbio_ai_language', $ai_language );

			update_option( 'cbio_ai_instructions', isset( $_POST['cbio_ai_instructions'] ) ? sanitize_textarea_field( wp_unslash( $_POST['cbio_ai_instructions'] ) ) : '' );
			update_option( 'cbio_ai_prefix', isset( $_POST['cbio_ai_prefix'] ) ? sanitize_text_field( wp_unslash( $_POST['cbio_ai_prefix'] ) ) : '' );
			update_option( 'cbio_ai_suffix', isset( $_POST['cbio_ai_suffix'] ) ? sanitize_text_field( wp_unslash( $_POST['cbio_ai_suffix'] ) ) : '' );
			update_option( 'cbio_ai_use_keyphrase', isset( $_POST['cbio_ai_use_keyphrase'] ) ? '1' : '0' );
			update_option( 'cbio_alt_update_title', isset( $_POST['cbio_alt_update_title'] ) ? '1' : '0' );
			update_option( 'cbio_alt_update_caption', isset( $_POST['cbio_alt_update_caption'] ) ? '1' : '0' );
			update_option( 'cbio_alt_update_description', isset( $_POST['cbio_alt_update_description'] ) ? '1' : '0' );
			update_option( 'cbio_alt_sync_content', isset( $_POST['cbio_alt_sync_content'] ) ? '1' : '0' );
			update_option( 'cbio_alt_protected_words', isset( $_POST['cbio_alt_protected_words'] ) ? sanitize_text_field( wp_unslash( $_POST['cbio_alt_protected_words'] ) ) : '' );

			$ai_max_length = isset( $_POST['cbio_ai_max_length'] ) ? absint( $_POST['cbio_ai_max_length'] ) : 125;
			update_option( 'cbio_ai_max_length', max( 50, min( 250, $ai_max_length ) ) );

			if ( ! cbio_ai_key_from_constant() ) {
				if ( ! empty( $_POST['cbio_ai_remove_key'] ) ) {
					delete_option( 'cbio_ai_api_key' );
				} elseif ( ! empty( $_POST['cbio_ai_api_key'] ) ) {
					$api_key = trim( sanitize_text_field( wp_unslash( $_POST['cbio_ai_api_key'] ) ) );
					if ( '' !== $api_key ) {
						update_option( 'cbio_ai_api_key', $api_key, false );
						cbio_ai_clear_error();
					}
				}
			}
		}
		elseif ( $current_tab === 'sizes' ) {
			$enabled_image_sizes = isset( $_POST['enabled_image_sizes'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['enabled_image_sizes'] ) ) : [];
			update_option( 'cbio_enabled_image_sizes', $enabled_image_sizes );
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
	$intermediate_sizes       = cbio_image_sizes();
	$enabled_image_sizes      = get_option( 'cbio_enabled_image_sizes', false );
	$using_gd                 = extension_loaded( 'gd' );
	$using_imagick            = extension_loaded( 'imagick' );
	$delete_original          = get_option( 'cbio_delete_original', '1' );
	$disable_big_image_threshold = get_option( 'cbio_disable_big_image_threshold', '0' );	
	$batch_size               = get_option( 'cbio_batch_size', '5' );
	$enable_auto_alt_text     = get_option( 'cbio_enable_auto_alt_text', '0' );
	$force_overwrite_alt_text = get_option( 'cbio_force_overwrite_alt_text', '0' );
	$remove_metadata          = get_option( 'cbio_remove_metadata', '0' );
	$show_bulk_options        = get_option( 'cbio_show_bulk_options', '1' );
	$enable_lcp_preload       = get_option( 'cbio_enable_lcp_preload', '0' );
	$enable_lazyload          = get_option( 'cbio_enable_lazyload', '0' );
	$alt_text_template        = get_option('cbio_alt_text_template', '{filename}');
	$alt_method               = get_option( 'cbio_alt_method', 'template' );
	$ai_provider              = cbio_ai_get_provider();
	$ai_providers             = cbio_ai_providers();
	$ai_model                 = (string) get_option( 'cbio_ai_model', '' );
	$ai_language              = (string) get_option( 'cbio_ai_language', '' );
	$ai_max_length            = cbio_ai_get_max_length();
	$ai_key_constant          = cbio_ai_key_from_constant();
	$ai_has_key               = '' !== cbio_ai_get_api_key();
	$ai_last_error            = get_option( 'cbio_ai_last_error', array() );
	$ai_instructions          = (string) get_option( 'cbio_ai_instructions', '' );
	$ai_prefix                = (string) get_option( 'cbio_ai_prefix', '' );
	$ai_suffix                = (string) get_option( 'cbio_ai_suffix', '' );
	$ai_use_keyphrase         = get_option( 'cbio_ai_use_keyphrase', '1' );
	$alt_update_title         = get_option( 'cbio_alt_update_title', '0' );
	$alt_update_caption       = get_option( 'cbio_alt_update_caption', '0' );
	$alt_update_description   = get_option( 'cbio_alt_update_description', '0' );
	$alt_sync_content         = get_option( 'cbio_alt_sync_content', '1' );
	$alt_protected_words      = (string) get_option( 'cbio_alt_protected_words', '' );
	$convert_method           = get_option('cbio_convert_method', 'server');

	if ( ! is_array( $enabled_image_sizes ) ) {
		$enabled_image_sizes = array_keys( $intermediate_sizes );
	}
	?>
<div class="wrap cbio-wrap cbio-dashboard">
	<?php cbio_render_admin_header(); ?>
		<div class="cbio-layout">
			<?php cbio_render_sidebar( $active_tab ); ?>
			<div class="cbio-main">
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
								<th scope="row"><label for="quality_webp"><?php esc_html_e( 'WEBP Quality', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<?php $quality_webp = get_option('cbio_quality_webp', 80); ?>
									<input type="radio" id="quality_webp_lossy" name="quality_webp_preset" value="60" class="cbio-quality-checkbox" <?php checked( $quality_webp, 60 ); ?> />
									<label for="quality_webp_lossy" class="cbio-radio-label"><?php esc_html_e( 'Lossy', 'coding-bunny-image-optimizer-lite' ); ?></label>

									<input type="radio" id="quality_webp_glossy" name="quality_webp_preset" value="80" class="cbio-quality-checkbox" <?php checked( $quality_webp, 80 ); ?> />
									<label for="quality_webp_glossy" class="cbio-radio-label"><?php esc_html_e( 'Glossy', 'coding-bunny-image-optimizer-lite' ); ?></label>

									<input type="radio" id="quality_webp_lossless" name="quality_webp_preset" value="100" class="cbio-quality-checkbox" <?php checked( $quality_webp, 100 ); ?> />
									<label for="quality_webp_lossless" class="cbio-radio-label"><?php esc_html_e( 'Lossless', 'coding-bunny-image-optimizer-lite' ); ?></label>

									<input type="number" id="quality_webp" name="quality_webp" min="10" max="100"
       value="<?php echo esc_attr( $quality_webp ); ?>" />
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><label for="quality_avif"><?php esc_html_e( 'AVIF Quality', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<?php $quality_avif = get_option('cbio_quality_avif', 60); ?>
									<input type="radio" id="quality_avif_lossy" name="quality_avif_preset" value="60" class="cbio-quality-checkbox" <?php checked( $quality_avif, 60 ); ?> />
									<label for="quality_avif_lossy" class="cbio-radio-label"><?php esc_html_e( 'Lossy', 'coding-bunny-image-optimizer-lite' ); ?></label>

									<input type="radio" id="quality_avif_glossy" name="quality_avif_preset" value="80" class="cbio-quality-checkbox" <?php checked( $quality_avif, 80 ); ?> />
									<label for="quality_avif_glossy" class="cbio-radio-label"><?php esc_html_e( 'Glossy', 'coding-bunny-image-optimizer-lite' ); ?></label>

									<input type="radio" id="quality_avif_lossless" name="quality_avif_preset" value="100" class="cbio-quality-checkbox" <?php checked( $quality_avif, 100 ); ?> />
									<label for="quality_avif_lossless" class="cbio-radio-label"><?php esc_html_e( 'Lossless', 'coding-bunny-image-optimizer-lite' ); ?></label>

									<input type="number" id="quality_avif" name="quality_avif" min="10" max="100"
       value="<?php echo esc_attr( $quality_avif ); ?>" />
									<p class="cbio-notes"><?php esc_html_e('Choose the level of compression that suits your needs. ', 'coding-bunny-image-optimizer-lite'); ?></p>
								</td>							
							</tr>
							<tr valign="top">
								<th scope="row"><label for="remove_metadata"><?php esc_html_e( 'Remove Metadata', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<label class="cbio-toggle-label <?php echo ( ! $using_imagick ) ? 'cbio-disabled-label' : ''; ?>">
										<input type="checkbox" class="cbio-toggle" id="remove_metadata" name="remove_metadata" value="1"
										<?php checked( $remove_metadata, '1' ); ?>
										<?php disabled( ! $using_imagick ); ?>
										/>
										<span class="cbio-slider"></span>
										<?php esc_html_e( 'Automatically remove unnecessary metadata from images (Requires Imagick).', 'coding-bunny-image-optimizer-lite' ); ?>
									</label>
									<p class="cbio-notes">
										<?php esc_html_e('This data adds to the size of the image. While this information might be important to photographers, it’s unnecessary for most users and safe to remove.', 'coding-bunny-image-optimizer-lite'); ?>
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
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><?php esc_html_e( 'Image Sizes', 'coding-bunny-image-optimizer-lite' ); ?></th>
								<td>
									<?php
									foreach ( $intermediate_sizes as $size => $data ) {
										$width  = isset( $data['width'] ) ? $data['width'] : '';
										$height = isset( $data['height'] ) ? $data['height'] : '';
										?>
										<label class="cbio-toggle-label">
											<input type="checkbox" name="enabled_image_sizes[]" value="<?php echo esc_attr( $size ); ?>"
											<?php checked( in_array( $size, $enabled_image_sizes, true ), true ); ?>
											class="cbio-toggle" />
											<span class="cbio-slider"></span>
											<span class="cbio-toggle-label"><?php echo esc_html( $size ); ?> (<?php echo esc_html( $width . ' x ' . $height . ' px' ); ?>)</span>
										</label>
										<br>
										<?php
									}
									?>
								</td>
							</tr>
						</table>
						<?php submit_button( esc_html__('Save Settings', 'coding-bunny-image-optimizer-lite') ); ?>

					<?php elseif ( $active_tab === 'bulk' ): ?>
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><label for="show_bulk_toolbar"><?php esc_html_e( 'Bulk Action', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" id="show_bulk_options" name="show_bulk_options" value="1"
										<?php checked( $show_bulk_options, '1' ); ?> />
										<span class="cbio-slider"></span>
										<?php esc_html_e( 'Enable "Optimize Selected Images" in the media library bulk actions menu.', 'coding-bunny-image-optimizer-lite' ); ?>
									</label>
									<p class="cbio-notes"><?php esc_html_e('This option allows you to optimize several selected images in the media library at the same time.', 'coding-bunny-image-optimizer-lite'); ?></p>
								</td>
							</tr>
							<tr valign="top">
    <th scope="row">
        <label for="cbio_force_reoptimize"><?php esc_html_e('Force Re-Optimization', 'coding-bunny-image-optimizer-lite'); ?></label>
    </th>
    <td>
        <label class="cbio-toggle-label">
            <input type="checkbox" class="cbio-toggle" id="cbio_force_reoptimize" name="cbio_force_reoptimize" value="1" <?php checked(get_option('cbio_force_reoptimize', '0'), '1'); ?> />
            <span class="cbio-slider"></span>
            <?php esc_html_e('Optimize images even if already in WebP or AVIF format', 'coding-bunny-image-optimizer-lite'); ?>
        </label>
        <p class="cbio-notes"><?php esc_html_e('If checked, bulk optimization will convert also images that have already been optimized.', 'coding-bunny-image-optimizer-lite'); ?></p>
    </td>
</tr>
							<tr valign="top">
								<th scope="row"><label for="batch_size"><?php esc_html_e( 'Images Batch Size', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<div class="cbio-field-group">
	<input type="number" id="batch_size" name="batch_size" min="1" max="100" step="1"
	       value="<?php echo esc_attr( (int) $batch_size ); ?>" />
										<p class="cbio-notes"><?php esc_html_e('Number of images to process at once when optimizing images. Lower values are safer but slower, higher values are faster but may cause timeouts on limited hosting.', 'coding-bunny-image-optimizer-lite'); ?></p>
									</div>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row">
									<label for="cbio_optimize_all_images">
										<?php esc_html_e('Bulk Image Optimization', 'coding-bunny-image-optimizer-lite'); ?>
									</label>
								</th>
								<td>
									<button type="button" id="cbio_optimize_all_images" 
									class="button button-primary">
									<?php esc_html_e('Optimize All Images', 'coding-bunny-image-optimizer-lite'); ?>
								</button>
								<span id="cbio_optimize_all_images_status" class="cbio-status-text"></span>
								<div id="cbio_optimize_progress" class="cbio-progress">
									<div class="cbio-progress-track">
										<div id="cbio_optimize_progress_bar" class="cbio-progress-bar"></div>
									</div>
									<p id="cbio_optimize_progress_text" class="cbio-progress-text"></p>
								</div>
								<p class="cbio-notes">
									<?php esc_html_e('Click to optimize all images in the media library. This process may take some time depending on the number of images.', 'coding-bunny-image-optimizer-lite'); ?>
								</p>
							</td>
						</tr>
						<tr valign="top">
							<th scope="row">
								<label for="cbio_fix_attachments">
									<?php esc_html_e('Fix Image Attachments', 'coding-bunny-image-optimizer-lite'); ?>
								</label>
							</th>
							<td>
								<button type="button" id="cbio_fix_attachments"
								class="button button-primary">
								<?php esc_html_e('Fix Image Attachments', 'coding-bunny-image-optimizer-lite'); ?>
							</button>
							<span id="cbio_fix_attachments_result" class="cbio-status-text"></span>
							<div id="cbio_fix_attachments_progress" class="cbio-progress">
									<div class="cbio-progress-track">
										<div id="cbio_fix_attachments_progress_bar" class="cbio-progress-bar"></div>
									</div>
									<p id="cbio_fix_attachments_progress_text" class="cbio-progress-text"></p>
								</div>

							<p class="cbio-notes">
								<?php esc_html_e('Click to fix all image attachments in the media library. This process may take some time depending on the number of images.', 'coding-bunny-image-optimizer-lite'); ?>
							</p>
						</td>
					</tr>
				</table>
				<?php submit_button( esc_html__('Save Settings', 'coding-bunny-image-optimizer-lite') ); ?>

			<?php elseif ( $active_tab === 'alttext' ): ?>
				<table class="cbio-form-table">
					<tr valign="top">
						<th scope="row">
							<label for="cbio_alt_method_template"><?php esc_html_e( 'Generation Method', 'coding-bunny-image-optimizer-lite' ); ?></label>
						</th>
						<td>
							<div class="cbio-radio-button-wrapper">
								<input type="radio" id="cbio_alt_method_template" name="cbio_alt_method" value="template" <?php checked( $alt_method, 'template' ); ?> />
								<label for="cbio_alt_method_template" class="cbio-radio-label">
									<span class="dashicons dashicons-editor-code"></span>
									<?php esc_html_e( 'Template', 'coding-bunny-image-optimizer-lite' ); ?>
								</label>
							</div>
							<div class="cbio-radio-button-wrapper">
								<input type="radio" id="cbio_alt_method_ai" name="cbio_alt_method" value="ai" <?php checked( $alt_method, 'ai' ); ?> />
								<label for="cbio_alt_method_ai" class="cbio-radio-label">
									<span class="dashicons dashicons-superhero-alt"></span>
									<?php esc_html_e( 'AI', 'coding-bunny-image-optimizer-lite' ); ?>
									<span class="cbio-beta-badge"><?php esc_html_e( 'Beta', 'coding-bunny-image-optimizer-lite' ); ?></span>
								</label>
							</div>
							<p class="cbio-notes">
								<?php esc_html_e( 'With AI, the image is analyzed by the selected service, which describes what it actually shows. The template is used as a fallback if the AI request fails.', 'coding-bunny-image-optimizer-lite' ); ?>
								<?php esc_html_e( 'AI generation is in beta: check the first results and report any problem.', 'coding-bunny-image-optimizer-lite' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<div id="cbio-ai-settings"<?php echo 'ai' === $alt_method ? '' : ' hidden'; ?>>
					<?php if ( ! empty( $ai_last_error['message'] ) ) : ?>
						<?php $ai_is_notice = isset( $ai_last_error['code'] ) && 'cbio_ai_model_switched' === $ai_last_error['code']; ?>
						<div class="<?php echo $ai_is_notice ? 'cbio-info' : 'cbio-important'; ?>">
							<?php
							printf(
								/* translators: 1: date and time of the event, 2: message. */
								$ai_is_notice ? esc_html__( 'Note (%1$s): %2$s', 'coding-bunny-image-optimizer-lite' ) : esc_html__( 'Last AI error (%1$s): %2$s', 'coding-bunny-image-optimizer-lite' ),
								esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $ai_last_error['time'] ) ),
								esc_html( $ai_last_error['message'] )
							);
							?>
						</div>
					<?php endif; ?>
					<table class="cbio-form-table">
						<tr valign="top">
							<th scope="row">
								<label for="cbio_ai_provider"><?php esc_html_e( 'AI Service', 'coding-bunny-image-optimizer-lite' ); ?></label>
							</th>
							<td>
								<select id="cbio_ai_provider" name="cbio_ai_provider">
									<?php foreach ( $ai_providers as $provider_slug => $provider ) : ?>
										<option value="<?php echo esc_attr( $provider_slug ); ?>" data-model="<?php echo esc_attr( $provider['default_model'] ); ?>" data-keys-url="<?php echo esc_url( $provider['keys_url'] ); ?>" <?php selected( $ai_provider, $provider_slug ); ?>><?php echo esc_html( $provider['label'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr valign="top">
							<th scope="row">
								<label for="cbio_ai_api_key"><?php esc_html_e( 'API Key', 'coding-bunny-image-optimizer-lite' ); ?></label>
							</th>
							<td>
								<?php if ( $ai_key_constant ) : ?>
									<p class="cbio-notes"><?php esc_html_e( 'The API key is defined in wp-config.php with the CBIO_AI_API_KEY constant.', 'coding-bunny-image-optimizer-lite' ); ?></p>
								<?php else : ?>
									<input type="password" class="cbio-input-wide" id="cbio_ai_api_key" name="cbio_ai_api_key" value="" autocomplete="new-password"
										placeholder="<?php echo $ai_has_key ? esc_attr__( 'Saved. Enter a new key to replace it.', 'coding-bunny-image-optimizer-lite' ) : ''; ?>" />
									<?php if ( $ai_has_key ) : ?>
										<label class="cbio-remove-key">
											<input type="checkbox" name="cbio_ai_remove_key" value="1" />
											<?php esc_html_e( 'Remove the saved key', 'coding-bunny-image-optimizer-lite' ); ?>
										</label>
									<?php endif; ?>
									<p class="cbio-notes">
										<?php esc_html_e( 'Get your key from the provider dashboard:', 'coding-bunny-image-optimizer-lite' ); ?>
										<a id="cbio_ai_keys_link" href="<?php echo esc_url( $ai_providers[ $ai_provider ]['keys_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $ai_providers[ $ai_provider ]['keys_url'] ); ?></a>.
										<?php esc_html_e( 'You can also define it in wp-config.php as CBIO_AI_API_KEY.', 'coding-bunny-image-optimizer-lite' ); ?>
									</p>
								<?php endif; ?>
							</td>
						</tr>
						<tr valign="top">
							<th scope="row">
								<label for="cbio_ai_model"><?php esc_html_e( 'Model', 'coding-bunny-image-optimizer-lite' ); ?></label>
							</th>
							<td>
								<input type="text" class="cbio-input-wide" id="cbio_ai_model" name="cbio_ai_model" value="<?php echo esc_attr( $ai_model ); ?>" list="cbio_ai_models_list" autocomplete="off"
									data-saved-provider="<?php echo esc_attr( $ai_provider ); ?>"
									placeholder="<?php echo esc_attr( $ai_providers[ $ai_provider ]['default_model'] ); ?>" />
								<datalist id="cbio_ai_models_list"></datalist>
								<button type="button" id="cbio_ai_refresh_models" class="button button-secondary"<?php disabled( ! $ai_has_key ); ?>>
									<span class="dashicons dashicons-update"></span>
									<?php esc_html_e( 'Load Models', 'coding-bunny-image-optimizer-lite' ); ?>
								</button>
								<span id="cbio_ai_models_status" class="cbio-status-text"></span>
								<p class="cbio-notes"><?php esc_html_e( 'Leave empty to use the suggested model, or pick one of the models available with your key. If the chosen model is retired, the plugin switches to an available one automatically.', 'coding-bunny-image-optimizer-lite' ); ?></p>
							</td>
						</tr>
						<tr valign="top">
							<th scope="row">
								<label for="cbio_ai_language"><?php esc_html_e( 'Language', 'coding-bunny-image-optimizer-lite' ); ?></label>
							</th>
							<td>
								<input type="text" id="cbio_ai_language" name="cbio_ai_language" value="<?php echo esc_attr( $ai_language ); ?>"
									placeholder="<?php echo esc_attr( cbio_ai_default_language() ); ?>" />
								<p class="cbio-notes"><?php esc_html_e( 'Language of the generated alt text. Leave empty to use the site language.', 'coding-bunny-image-optimizer-lite' ); ?></p>
							</td>
						</tr>
						<tr valign="top">
							<th scope="row">
								<label for="cbio_ai_max_length"><?php esc_html_e( 'Maximum Length', 'coding-bunny-image-optimizer-lite' ); ?></label>
							</th>
							<td>
								<input type="number" id="cbio_ai_max_length" name="cbio_ai_max_length" min="50" max="250" value="<?php echo esc_attr( $ai_max_length ); ?>" />
								<?php esc_html_e( 'characters', 'coding-bunny-image-optimizer-lite' ); ?>
							</td>
						</tr>
						<tr valign="top">
							<th scope="row">
								<label for="cbio_ai_use_keyphrase"><?php esc_html_e( 'SEO Keyphrase', 'coding-bunny-image-optimizer-lite' ); ?></label>
							</th>
							<td>
								<label class="cbio-toggle-label">
									<input type="checkbox" class="cbio-toggle" id="cbio_ai_use_keyphrase" name="cbio_ai_use_keyphrase" value="1" <?php checked( $ai_use_keyphrase, '1' ); ?> />
									<span class="cbio-slider"></span>
									<?php esc_html_e( 'Use the focus keyphrase of the page when it fits the image.', 'coding-bunny-image-optimizer-lite' ); ?>
								</label>
								<p class="cbio-notes"><?php esc_html_e( 'Supports Yoast SEO, Rank Math, SEOPress and All in One SEO. For WooCommerce products, the product name and brand are always included.', 'coding-bunny-image-optimizer-lite' ); ?></p>
							</td>
						</tr>
						<tr valign="top">
							<th scope="row">
								<label for="cbio_ai_instructions"><?php esc_html_e( 'Additional Instructions', 'coding-bunny-image-optimizer-lite' ); ?></label>
							</th>
							<td>
								<textarea id="cbio_ai_instructions" name="cbio_ai_instructions" rows="3" class="cbio-input-wide cbio-textarea"><?php echo esc_textarea( $ai_instructions ); ?></textarea>
								<p class="cbio-notes"><?php esc_html_e( 'Optional. For example: "Use an informal tone" or "Always mention that the photos were taken in Forlì".', 'coding-bunny-image-optimizer-lite' ); ?></p>
							</td>
						</tr>
						<tr valign="top">
							<th scope="row">
								<label for="cbio_ai_prefix"><?php esc_html_e( 'Prefix and Suffix', 'coding-bunny-image-optimizer-lite' ); ?></label>
							</th>
							<td>
								<input type="text" id="cbio_ai_prefix" name="cbio_ai_prefix" value="<?php echo esc_attr( $ai_prefix ); ?>" placeholder="<?php esc_attr_e( 'Prefix', 'coding-bunny-image-optimizer-lite' ); ?>" />
								<input type="text" id="cbio_ai_suffix" name="cbio_ai_suffix" value="<?php echo esc_attr( $ai_suffix ); ?>" placeholder="<?php esc_attr_e( 'Suffix', 'coding-bunny-image-optimizer-lite' ); ?>" />
								<p class="cbio-notes"><?php esc_html_e( 'Optional text added before or after every AI alt text, for example your brand name.', 'coding-bunny-image-optimizer-lite' ); ?></p>
							</td>
						</tr>
						<tr valign="top">
							<th scope="row">
								<label for="cbio_ai_test"><?php esc_html_e( 'Test', 'coding-bunny-image-optimizer-lite' ); ?></label>
							</th>
							<td>
								<button type="button" id="cbio_ai_test" class="button button-secondary"<?php disabled( ! $ai_has_key ); ?>>
									<span class="dashicons dashicons-yes-alt"></span>
									<?php esc_html_e( 'Test Connection', 'coding-bunny-image-optimizer-lite' ); ?>
								</button>
								<span id="cbio_ai_test_result" class="cbio-status-text"></span>
								<p class="cbio-notes"><?php esc_html_e( 'Generates the alt text for the latest image in the media library without saving it. Save the settings before testing.', 'coding-bunny-image-optimizer-lite' ); ?></p>
							</td>
						</tr>
					</table>
					<div class="cbio-warning">
						<?php esc_html_e( 'PRIVACY: With AI enabled, each image (resized to max 1024px) is sent to the selected provider together with its context: page or product title, brand, SEO keyphrase, site name, file name and your additional instructions. Each image is a separate request billed by the provider on your account.', 'coding-bunny-image-optimizer-lite' ); ?>
					</div>
				</div>

				<div class="cbio-info">
					<?php esc_html_e('The alt text is generated based on a customizable template. You can use the following tags:', 'coding-bunny-image-optimizer-lite'); ?>
					<ul class="cbio-tag-list">
						<li><code>{post_title}</code> – <?php esc_html_e('Title of the post/page/product where the image is inserted or attached', 'coding-bunny-image-optimizer-lite'); ?></li>
						<li><code>{title}</code> – <?php esc_html_e('Image title', 'coding-bunny-image-optimizer-lite'); ?></li>
						<li><code>{caption}</code> – <?php esc_html_e('Image caption', 'coding-bunny-image-optimizer-lite'); ?></li>
						<li><code>{filename}</code> – <?php esc_html_e('Formatted file name', 'coding-bunny-image-optimizer-lite'); ?></li>
						<li><code>{site_title}</code> – <?php esc_html_e('Site name', 'coding-bunny-image-optimizer-lite'); ?></li>
						<li><code>{sku}</code> – <?php esc_html_e('Product SKU (WooCommerce required)', 'coding-bunny-image-optimizer-lite'); ?></li>
					</ul>
					<?php esc_html_e('Example: Photo of {post_title} - {site_title}', 'coding-bunny-image-optimizer-lite'); ?>
				</div>

				<table class="cbio-form-table">
					<tr valign="top">
						<th scope="row">
							<label for="cbio_alt_text_template"><?php esc_html_e('Alt Text Template', 'coding-bunny-image-optimizer-lite'); ?></label>
						</th>
						<td>
							<input type="text" class="cbio-input-wide" id="cbio_alt_text_template" name="cbio_alt_text_template"
							value="<?php echo esc_attr($alt_text_template); ?>" />
							<p class="cbio-notes">
								<?php esc_html_e('Customize the alt text template using the tags above.', 'coding-bunny-image-optimizer-lite'); ?>
							</p>
						</td>
					</tr>
					<tr valign="top">
						<th scope="row">
							<label for="enable_auto_alt_text"><?php esc_html_e('Auto-generate Alt Text on Upload', 'coding-bunny-image-optimizer-lite'); ?></label>
						</th>
						<td>
							<label class="cbio-toggle-label">
								<input type="checkbox" class="cbio-toggle" id="enable_auto_alt_text" name="enable_auto_alt_text" value="1"
								<?php checked( $enable_auto_alt_text, '1' ); ?> />
								<span class="cbio-slider"></span>
								<?php esc_html_e("Automatically generate alt text when uploading new images.", 'coding-bunny-image-optimizer-lite'); ?>
							</label>
						</td>
					</tr>
					<tr valign="top">
						<th scope="row">
							<label for="cbio_alt_update_title"><?php esc_html_e( 'Also Update', 'coding-bunny-image-optimizer-lite' ); ?></label>
						</th>
						<td>
							<div class="cbio-toggle-group">
								<label class="cbio-toggle-label">
									<input type="checkbox" class="cbio-toggle" id="cbio_alt_update_title" name="cbio_alt_update_title" value="1" <?php checked( $alt_update_title, '1' ); ?> />
									<span class="cbio-slider"></span>
									<?php esc_html_e( 'Title', 'coding-bunny-image-optimizer-lite' ); ?>
								</label>
								<label class="cbio-toggle-label">
									<input type="checkbox" class="cbio-toggle" id="cbio_alt_update_caption" name="cbio_alt_update_caption" value="1" <?php checked( $alt_update_caption, '1' ); ?> />
									<span class="cbio-slider"></span>
									<?php esc_html_e( 'Caption', 'coding-bunny-image-optimizer-lite' ); ?>
								</label>
								<label class="cbio-toggle-label">
									<input type="checkbox" class="cbio-toggle" id="cbio_alt_update_description" name="cbio_alt_update_description" value="1" <?php checked( $alt_update_description, '1' ); ?> />
									<span class="cbio-slider"></span>
									<?php esc_html_e( 'Description', 'coding-bunny-image-optimizer-lite' ); ?>
								</label>
							</div>
							<p class="cbio-notes"><?php esc_html_e( 'Copy the generated alt text into these image fields too. The caption may be shown under the image on the site.', 'coding-bunny-image-optimizer-lite' ); ?></p>
						</td>
					</tr>
					<tr valign="top">
						<th scope="row">
							<label for="cbio_alt_sync_content"><?php esc_html_e( 'Fill Empty Alt in Content', 'coding-bunny-image-optimizer-lite' ); ?></label>
						</th>
						<td>
							<label class="cbio-toggle-label">
								<input type="checkbox" class="cbio-toggle" id="cbio_alt_sync_content" name="cbio_alt_sync_content" value="1" <?php checked( $alt_sync_content, '1' ); ?> />
								<span class="cbio-slider"></span>
								<?php esc_html_e( 'Show the Media Library alt text on images already inserted in posts and pages with an empty alt.', 'coding-bunny-image-optimizer-lite' ); ?>
							</label>
							<p class="cbio-notes"><?php esc_html_e( 'The block editor saves the alt text inside the post when the image is inserted, so alt texts generated later would not appear without this option. Content is not modified in the database.', 'coding-bunny-image-optimizer-lite' ); ?></p>
						</td>
					</tr>
					<tr valign="top">
						<th scope="row">
							<label for="cbio_alt_protected_words"><?php esc_html_e( 'Protected Words', 'coding-bunny-image-optimizer-lite' ); ?></label>
						</th>
						<td>
							<input type="text" class="cbio-input-wide" id="cbio_alt_protected_words" name="cbio_alt_protected_words" value="<?php echo esc_attr( $alt_protected_words ); ?>" />
							<p class="cbio-notes"><?php esc_html_e( 'Comma-separated words. If the current alt text of an image contains one of them, it is never replaced, not even with "Force Overwrite". Useful for alt texts written by hand, with brand or people names.', 'coding-bunny-image-optimizer-lite' ); ?></p>
						</td>
					</tr>
					<tr valign="top">
						<th scope="row">
							<label for="cbio_force_overwrite_alt_text"><?php esc_html_e('Force Overwrite Existing Alt Text', 'coding-bunny-image-optimizer-lite'); ?></label>
						</th>
						<td>
							<label class="cbio-toggle-label">
								<input type="checkbox" class="cbio-toggle" id="cbio_force_overwrite_alt_text" name="cbio_force_overwrite_alt_text" value="1"
								<?php checked( $force_overwrite_alt_text, '1' ); ?> />
								<span class="cbio-slider"></span>
								<?php esc_html_e("If enabled, existing alt texts will always be overwritten by the generator.", 'coding-bunny-image-optimizer-lite'); ?>
							</label>
							<p class="cbio-notes">
								<?php esc_html_e('Warning: This will replace current alt texts for all processed images.', 'coding-bunny-image-optimizer-lite'); ?>
							</p>
						</td>
					</tr>
					<tr valign="top">
						<th scope="row">
							<label for="cbio_generate_bulk_alt_text">
								<?php esc_html_e('Bulk Alt Text Generation', 'coding-bunny-image-optimizer-lite'); ?>
							</label>
						</th>
						<td>
							<button type="button" id="cbio_generate_bulk_alt_text"
							class="button button-primary">
							<?php esc_html_e('Generate Alt Text', 'coding-bunny-image-optimizer-lite'); ?>
						</button>
						<span id="cbio_generate_bulk_alt_text_status" class="cbio-status-text"></span>
						<div id="cbio_generate_bulk_alt_text_progress" class="cbio-progress">
									<div class="cbio-progress-track">
										<div id="cbio_generate_bulk_alt_text_progress_bar" class="cbio-progress-bar"></div>
									</div>
									<p id="cbio_generate_bulk_alt_text_progress_text" class="cbio-progress-text"></p>
								</div>
						<p class="cbio-notes">
							<?php esc_html_e('Generate alt text for all images without it, using the selected method.', 'coding-bunny-image-optimizer-lite'); ?>
						</p>
					</td>
				</tr>
			</table>
			<?php submit_button( esc_html__('Save Settings', 'coding-bunny-image-optimizer-lite') ); ?>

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
$cbio_page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ('coding-bunny-image-optimizer' === $cbio_page) {
wp_enqueue_script(
'cbio-scripts',
plugin_dir_url(__DIR__) . 'assets/js/cbio-scripts.js',
[],
'1.0',
true
);
wp_enqueue_script(
'cbio-fix-attachments-js',
plugin_dir_url(__DIR__) . 'assets/js/fix-attachments.js',
[],
'1.0',
true
);

$show_bulk_options = get_option('cbio_show_bulk_options', '1') === '1';

wp_localize_script('cbio-scripts', 'cb_bulk_options_data', [
'ajax_url'             => admin_url('admin-ajax.php'),
'nonce'                => wp_create_nonce('convert_webp_nonce'),
'batch_size'           => (int) get_option('cbio_batch_size', 5),
'convert_format'       => get_option('cbio_convert_format', 'webp'),
'delete_original'      => get_option('cbio_delete_original', '0'),
'enable_auto_alt_text' => get_option('cbio_enable_auto_alt_text', '0') === '1',
'show_bulk_options'    => $show_bulk_options,
'optimize_label'       => __('Optimize Selected Images', 'coding-bunny-image-optimizer-lite'),
]);

wp_localize_script('cbio-fix-attachments-js', 'cbioFixAttachments', [
'ajax_url' => admin_url('admin-ajax.php'),
'nonce'    => wp_create_nonce('cbio_fix_attachments')
]);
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