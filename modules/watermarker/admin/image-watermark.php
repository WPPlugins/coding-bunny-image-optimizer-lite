<?php
if (!defined('ABSPATH')) exit;
include_once plugin_dir_path(__DIR__) . 'includes/watermark-functions.php';

class CBIO_Watermarker {
	const OPTION_KEY = 'watermark_options';
	const META_WATERMARKED = '_cbio_watermarked';
	const LOCK_TTL = 90;
	const LOCK_PREFIX = 'cbio_wm_lock_';

	private $options = array();

	private static $DEFAULTS = array(
		'enable_auto_watermark' => '0',
		'enable_bulk_actions'   => '0',
		'watermark_type'        => 'image',
		'watermark_text'        => '',
		'watermark_text_size'   => 50,
		'watermark_text_font'   => 'montserrat',
		'watermark_text_color'  => '#000000',
		'watermark_text_pattern'=> 'single',
		'watermark_text_angle'  => 30,
		'watermark_text_gap_x'  => 10,
		'watermark_text_gap_y'  => 6,
		'watermark_image_id'    => '',
		'watermark_position'    => 'bottom-right',
		'watermark_size'        => 20,
		'watermark_opacity'     => 100,
		'watermark_padding'     => 10,
		'watermark_min_width'   => 600
	);

	public function __construct() {
		add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'maybe_delete_backups' ) );
		add_filter( 'cbio_sidebar_badge_watermarker', array( $this, 'sidebar_badge' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'apply_watermark' ), 20, 2 );
		add_filter( 'bulk_actions-upload', array( $this, 'register_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-upload', array( $this, 'handle_bulk_actions' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		add_filter( 'attachment_fields_to_edit', array( $this, 'add_watermark_status_field' ), 10, 2 );
	}

	public function sidebar_badge( $badge ) {
		$options = $this->get_options();
		return ! empty( $options['enable_auto_watermark'] ) && '1' === (string) $options['enable_auto_watermark'] ? __( 'On', 'coding-bunny-image-optimizer-lite' ) : $badge;
	}

	public function maybe_delete_backups() {
		if ( ! isset( $_POST['delete_backup_images'] ) ) {
			return;
		}
		check_admin_referer( 'cbio_delete_backup_images', 'cbio_delete_backup_images_nonce' );
		if ( ! $this->user_can_manage() ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'coding-bunny-image-optimizer-lite' ), '', array( 'response' => 403 ) );
		}
		$deleted = $this->delete_backup_images();
		delete_transient( 'cbio_backup_stats' );
		wp_safe_redirect( add_query_arg( array( 'page' => 'coding-bunny-image-watermark', 'cbio_backups_deleted' => (int) $deleted ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private function user_can_manage() {
		return current_user_can('manage_options');
	}

	private function get_options() {
		if (empty($this->options)) {
			$stored = get_option(self::OPTION_KEY, array());
			$this->options = wp_parse_args($stored, self::$DEFAULTS);
		}
		return $this->options;
	}

	private function acquire_lock($identifier) {
		$lock_key = self::LOCK_PREFIX . md5($identifier);
		$existing = get_transient($lock_key);
		if ($existing) return false;
		set_transient($lock_key, time(), self::LOCK_TTL);
		return true;
	}

	private function release_lock($identifier) {
		delete_transient(self::LOCK_PREFIX . md5($identifier));
	}

	private function mark_watermarked($attachment_id) {
		update_post_meta($attachment_id, self::META_WATERMARKED, 1);
	}

	private function is_already_watermarked($attachment_id) {
		return (bool) get_post_meta($attachment_id, self::META_WATERMARKED, true);
	}

	private function get_min_width() {
		$options = $this->get_options();
		return max(0, intval($options['watermark_min_width'] ?? self::$DEFAULTS['watermark_min_width']));
	}

	private function get_main_image_width($attachment_id) {
		$path = get_attached_file($attachment_id);
		if (!$path || !file_exists($path)) return 0;
		$size = @getimagesize($path);
		return $size ? (int) $size[0] : 0;
	}

	private function is_below_min_width($attachment_id) {
		$width = $this->get_main_image_width($attachment_id);
		return $width > 0 && $width < $this->get_min_width();
	}

	public function add_watermark_status_field($form_fields, $post) {
		if (!$post || !wp_attachment_is_image($post->ID)) return $form_fields;
		$min_width = $this->get_min_width();
		if ($this->is_already_watermarked($post->ID)) {
			$status = __('Applied', 'coding-bunny-image-optimizer-lite');
		} elseif ($this->is_below_min_width($post->ID)) {
			/* translators: 1: image width in pixels, 2: minimum width threshold in pixels. */
			$status = sprintf(__('Not applied: the image is %1$d px wide, below the minimum width threshold of %2$d px.', 'coding-bunny-image-optimizer-lite'), $this->get_main_image_width($post->ID), $min_width);
		} else {
			$status = __('Not applied', 'coding-bunny-image-optimizer-lite');
		}
		$form_fields['cbio_watermark_status'] = array(
			'label' => __('Watermark', 'coding-bunny-image-optimizer-lite'),
			'input' => 'html',
			'html'  => '<p style="margin-top:6px">' . esc_html($status) . '</p>',
		);
		return $form_fields;
	}

	public function add_admin_menu() {
		add_submenu_page(
		'coding-bunny-image-optimizer',
		esc_html__('Image Watermarker', 'coding-bunny-image-optimizer-lite'),
		esc_html__('Watermarker', 'coding-bunny-image-optimizer-lite'),
		'manage_options',
		'coding-bunny-image-watermark',
		[$this, 'render_tabs_page']
	);
}

private function render_watermark_image_picker($image_id) {
	$image_url = $image_id ? wp_get_attachment_url($image_id) : '';
	?>
	<input type="hidden" name="<?php echo esc_attr(self::OPTION_KEY . '[watermark_image_id]'); ?>" id="watermark_image_id" value="<?php echo esc_attr($image_id); ?>" />
	<button type="button" class="button button-primary" id="choose-watermark-image" aria-describedby="desc-watermark-image"><?php esc_html_e('Select Image', 'coding-bunny-image-optimizer-lite'); ?></button>
	<p id="desc-watermark-image" class="description"><?php esc_html_e('Upload or select a PNG/JPEG/WebP image.', 'coding-bunny-image-optimizer-lite'); ?></p>
	<br>
	<img src="<?php echo esc_url($image_url); ?>" id="watermark-image-preview" alt="<?php esc_attr_e('Selected watermark image preview', 'coding-bunny-image-optimizer-lite'); ?>" class="cbio-picker-preview"<?php echo $image_url ? '' : ' style="display:none;"'; ?> />
	<?php
}

public function render_tabs_page() {
	if (!$this->user_can_manage()) wp_die(esc_html__('Insufficient permissions.', 'coding-bunny-image-optimizer-lite'));
	$this->options = $this->get_options();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if (isset($_GET['cbio_backups_deleted'])) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$count = intval($_GET['cbio_backups_deleted']);		
		// translators: %d: Number of backup files deleted.
		add_settings_error('cbio_backups_notice', 'cbio_backups_deleted', sprintf(esc_html__('%d backup files deleted.', 'coding-bunny-image-optimizer-lite'), $count), 'updated');
	}
	settings_errors();
	$auto_on     = isset( $this->options['enable_auto_watermark'] ) && '1' === (string) $this->options['enable_auto_watermark'];
	?>
	<div class="wrap cbio-wrap cbio-dashboard">
		<?php cbio_render_admin_header(); ?>
		<div class="cbio-ic-wrap">
			<?php cbio_render_sidebar( 'watermarker' ); ?>
			<div class="cbio-ic-content">
				<?php $this->render_settings_tab(); ?>
			</div>
		</div>
	</div>
	<?php
}

	public function render_settings_tab() {
		$this->options = $this->get_options();
		$type   = $this->options['watermark_type'] ?? 'image';
		$image_id = $this->options['watermark_image_id'] ?? '';
		$text_pattern = $this->options['watermark_text_pattern'] ?? 'single';
		$is_tiled = ($type === 'text' && 'single' !== $text_pattern);
		$backup_stats = get_transient('cbio_backup_stats');
		if ($backup_stats === false) {
			$upload_dir = wp_upload_dir();
			$backup_dir = $upload_dir['basedir'] . '/cbio_watermark_backups/';
			$backup_count = 0;
			$backup_size = 0;
			if (file_exists($backup_dir)) {
				$files = glob($backup_dir . '*');
				if (is_array($files)) {
					$backup_count = count($files);
					foreach ($files as $file) {
						$backup_size += filesize($file);
					}
				}
			}
			$backup_stats = array(
				'count' => $backup_count,
				'size' => $backup_size
			);
			set_transient('cbio_backup_stats', $backup_stats, 300);
		}
		if (!function_exists('cbio_human_filesize')) {
			function cbio_human_filesize($bytes, $decimals = 2) {
				$size = array('B','KB','MB','GB','TB','PB');
				$factor = floor((strlen($bytes) - 1) / 3);
				return sprintf("%.{$decimals}f", $bytes / pow(1024, $factor)) . ' ' . $size[$factor];
			}
		}
		?>	
		<form method="post" action="options.php" aria-describedby="cbio-watermark-form-desc">
			<p id="cbio-watermark-form-desc" class="screen-reader-text"><?php esc_html_e('Configure watermark behavior for uploaded images.', 'coding-bunny-image-optimizer-lite'); ?></p>
			<?php settings_fields('watermark_option_group'); ?>
			<table class="cbio-form-table">
				<tr valign="top">
					<th scope="row"><label for="enable_auto_watermark"><?php esc_html_e('Automatic Watermark', 'coding-bunny-image-optimizer-lite'); ?></label></th>
					<td>
						<label class="cbio-toggle-label">
							<input type="checkbox" class="cbio-toggle" id="enable_auto_watermark" name="<?php echo esc_attr(self::OPTION_KEY); ?>[enable_auto_watermark]" value="1" <?php checked($this->options['enable_auto_watermark'], '1'); ?> />
							<span class="cbio-slider"></span>
							<?php esc_html_e('Apply watermark when uploading new images.', 'coding-bunny-image-optimizer-lite'); ?>
						</label>
					</td>
				</tr>
				<tr valign="top">
					<th scope="row"><label for="enable_bulk_actions"><?php esc_html_e('Bulk Actions', 'coding-bunny-image-optimizer-lite'); ?></label></th>
					<td>
						<label class="cbio-toggle-label">
							<input type="checkbox" class="cbio-toggle" id="enable_bulk_actions" name="<?php echo esc_attr(self::OPTION_KEY); ?>[enable_bulk_actions]" value="1" <?php checked($this->options['enable_bulk_actions'], '1'); ?> />
							<span class="cbio-slider"></span>
							<?php esc_html_e('Enable bulk actions in the media library.', 'coding-bunny-image-optimizer-lite'); ?>
						</label>
					</td>
				</tr>
				<tr>
					<td colspan="2" class="cbio-preview-cell">
						<h4 class="cbio-preview-title"><?php esc_html_e('Preview', 'coding-bunny-image-optimizer-lite'); ?></h4>
						<div id="cbio-watermark-preview-container" class="cbio-preview" aria-label="<?php esc_attr_e('Watermark preview area', 'coding-bunny-image-optimizer-lite'); ?>">
							<img src="<?php echo esc_url( plugins_url( 'assets/images/placeholder.webp', __DIR__ ) ); ?>" alt="<?php esc_attr_e('Placeholder image', 'coding-bunny-image-optimizer-lite'); ?>" class="cbio-preview-image" />
							<canvas id="cbio-watermark-preview-canvas" width="370" height="240" role="img" aria-label="<?php esc_attr_e('Watermarked preview canvas', 'coding-bunny-image-optimizer-lite'); ?>" class="cbio-preview-canvas"></canvas>
						</div>
					</td>
				</tr>
				<tr valign="top">
					<th scope="row"><label for="watermark_type"><?php esc_html_e('Watermark Type', 'coding-bunny-image-optimizer-lite'); ?></label></th>
					<td>
						<select name="<?php echo esc_attr(self::OPTION_KEY); ?>[watermark_type]" id="watermark_type">
							<option value="image" <?php selected($type, 'image'); ?>><?php esc_html_e('Image', 'coding-bunny-image-optimizer-lite'); ?></option>
							<option value="text" <?php selected($type, 'text'); ?>><?php esc_html_e('Text', 'coding-bunny-image-optimizer-lite'); ?></option>
						</select>
					</td>
				</tr>
				<tr valign="top" id="watermark_text_settings" style="<?php echo ($type === 'text') ? '' : 'display:none'; ?>">
					<th scope="row"><label for="cbio-watermark-text"><?php esc_html_e('Watermark Text', 'coding-bunny-image-optimizer-lite'); ?></label></th>
					<td><input type="text" id="cbio-watermark-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[watermark_text]" value="<?php echo esc_attr($this->options['watermark_text'] ?? ''); ?>" maxlength="200" /></td>
				</tr>
				<tr valign="top" id="watermark_text_size_row" style="<?php echo ($type === 'text') ? '' : 'display:none'; ?>">
					<th scope="row"><label for="cbio-watermark-text-size"><?php esc_html_e('Text Width (%)', 'coding-bunny-image-optimizer-lite'); ?></label></th>
					<td>
						<input type="number" id="cbio-watermark-text-size"
						name="<?php echo esc_attr(self::OPTION_KEY); ?>[watermark_text_size]"
						value="<?php echo esc_attr($this->options['watermark_text_size'] ?? 50); ?>"
						min="1" max="100"
						oninput="this.nextElementSibling.value=this.value + '%'" />
						<p class="cbio-notes"><?php esc_html_e('Set the width of the watermark text as a percentage of the image width. 100% makes the text as wide as the image.', 'coding-bunny-image-optimizer-lite'); ?></p>
					</td>
				</tr>
				<tr valign="top" id="watermark_text_font_row" style="<?php echo ($type === 'text') ? '' : 'display:none'; ?>">
					<th scope="row"><label for="cbio-watermark-font"><?php esc_html_e('Font Family', 'coding-bunny-image-optimizer-lite'); ?></label></th>
					<td>
						<select id="cbio-watermark-font" name="<?php echo esc_attr(self::OPTION_KEY); ?>[watermark_text_font]">
							<option value="montserrat" <?php selected($this->options['watermark_text_font'] ?? '', 'montserrat'); ?>>Montserrat</option>
							<option value="playfair_display" <?php selected($this->options['watermark_text_font'] ?? '', 'playfair_display'); ?>>Playfair Display</option>
							<option value="roboto" <?php selected($this->options['watermark_text_font'] ?? '', 'roboto'); ?>>Roboto</option>
							<option value="verdana" <?php selected($this->options['watermark_text_font'] ?? '', 'verdana'); ?>>Verdana</option>
						</select>
					</td>
				</tr>
				<tr valign="top" id="watermark_text_pattern_row" style="<?php echo ($type === 'text') ? '' : 'display:none'; ?>">
					<th scope="row"><label for="cbio-watermark-text-pattern"><?php esc_html_e('Pattern', 'coding-bunny-image-optimizer-lite'); ?></label></th>
					<td>
						<select id="cbio-watermark-text-pattern" name="<?php echo esc_attr(self::OPTION_KEY); ?>[watermark_text_pattern]">
							<option value="single" <?php selected($text_pattern, 'single'); ?>><?php esc_html_e('Single text', 'coding-bunny-image-optimizer-lite'); ?></option>
							<option value="tiled" <?php selected($text_pattern, 'tiled'); ?>><?php esc_html_e('Repeated across the image', 'coding-bunny-image-optimizer-lite'); ?></option>
							<option value="diagonal" <?php selected($text_pattern, 'diagonal'); ?>><?php esc_html_e('Repeated and tilted', 'coding-bunny-image-optimizer-lite'); ?></option>
						</select>
						<p class="cbio-notes"><?php esc_html_e('With a repeated pattern, Text Width sets the width of each repetition: values between 15% and 30% usually work best. Position and Padding are ignored.', 'coding-bunny-image-optimizer-lite'); ?></p>
					</td>
				</tr>
				<tr valign="top" id="watermark_text_gap_x_row" style="<?php echo $is_tiled ? '' : 'display:none'; ?>">
					<th scope="row"><label for="cbio-watermark-text-gap-x"><?php esc_html_e('Gap between texts (%)', 'coding-bunny-image-optimizer-lite'); ?></label></th>
					<td>
						<input type="number" id="cbio-watermark-text-gap-x" name="<?php echo esc_attr(self::OPTION_KEY); ?>[watermark_text_gap_x]" value="<?php echo esc_attr($this->options['watermark_text_gap_x'] ?? 10); ?>" min="0" max="100" step="0.5" />
						<p class="cbio-notes"><?php esc_html_e('Space between two texts on the same row, as a percentage of the image width.', 'coding-bunny-image-optimizer-lite'); ?></p>
					</td>
				</tr>
				<tr valign="top" id="watermark_text_gap_y_row" style="<?php echo $is_tiled ? '' : 'display:none'; ?>">
					<th scope="row"><label for="cbio-watermark-text-gap-y"><?php esc_html_e('Gap between rows (%)', 'coding-bunny-image-optimizer-lite'); ?></label></th>
					<td>
						<input type="number" id="cbio-watermark-text-gap-y" name="<?php echo esc_attr(self::OPTION_KEY); ?>[watermark_text_gap_y]" value="<?php echo esc_attr($this->options['watermark_text_gap_y'] ?? 6); ?>" min="0" max="100" step="0.5" />
						<p class="cbio-notes"><?php esc_html_e('Space between two rows of text, as a percentage of the image width. Using the width for both gaps keeps the pattern the same on landscape, portrait and square images.', 'coding-bunny-image-optimizer-lite'); ?></p>
					</td>
				</tr>
				<tr valign="top" id="watermark_text_angle_row" style="<?php echo ($type === 'text' && 'diagonal' === $text_pattern) ? '' : 'display:none'; ?>">
					<th scope="row"><label for="cbio-watermark-text-angle"><?php esc_html_e('Angle (degrees)', 'coding-bunny-image-optimizer-lite'); ?></label></th>
					<td>
						<input type="number" id="cbio-watermark-text-angle" name="<?php echo esc_attr(self::OPTION_KEY); ?>[watermark_text_angle]" value="<?php echo esc_attr($this->options['watermark_text_angle'] ?? 30); ?>" min="-90" max="90" />
						<p class="cbio-notes"><?php esc_html_e('Positive values tilt the text upwards, negative values downwards.', 'coding-bunny-image-optimizer-lite'); ?></p>
					</td>
				</tr>
				<tr valign="top" id="watermark_text_color_row" style="<?php echo ($type === 'text') ? '' : 'display:none'; ?>">
					<th scope="row"><label for="cbio-watermark-text-color"><?php esc_html_e('Text Color', 'coding-bunny-image-optimizer-lite'); ?></label></th>
					<td><input type="color" id="cbio-watermark-text-color" name="<?php echo esc_attr(self::OPTION_KEY); ?>[watermark_text_color]" value="<?php echo esc_attr($this->options['watermark_text_color'] ?? '#000000'); ?>" /></td>
				</tr>
				<tr valign="top" id="watermark_image_settings" style="<?php echo ($type === 'image') ? '' : 'display:none'; ?>">
					<th scope="row"><?php esc_html_e('Watermark Image', 'coding-bunny-image-optimizer-lite'); ?></th>
					<td>
						<p><?php esc_html_e('Upload a PNG, JPEG or WebP image to use as watermark.', 'coding-bunny-image-optimizer-lite'); ?></p>
						<?php $this->render_watermark_image_picker($image_id); ?>
					</td>
				</tr>
				<tr valign="top" id="watermark_image_size_row" style="<?php echo ($type === 'image') ? '' : 'display:none'; ?>">
					<th scope="row"><label for="cbio-watermark-size"><?php esc_html_e('Image Width (%)', 'coding-bunny-image-optimizer-lite'); ?></label></th>
					<td>
						<input type="number" id="cbio-watermark-size"
						name="<?php echo esc_attr(self::OPTION_KEY); ?>[watermark_size]"
						value="<?php echo esc_attr($this->options['watermark_size'] ?? 20); ?>"
						min="1" max="100"
						oninput="this.nextElementSibling.value=this.value + '%'"
						aria-valuemin="1" aria-valuemax="100" aria-valuenow="<?php echo esc_attr($this->options['watermark_size'] ?? 20); ?>">
						<p class="cbio-notes"><?php esc_html_e('Set the width of the watermark image as a percentage of the image width. 100% makes the watermark image as wide as the image.', 'coding-bunny-image-optimizer-lite'); ?></p>
					</td>
				</tr>
				<tr valign="top" id="watermark_image_opacity_row">
					<th scope="row"><label for="cbio-watermark-opacity"><?php esc_html_e('Opacity', 'coding-bunny-image-optimizer-lite'); ?></label></th>
					<td><?php $this->watermark_opacity_callback(); ?></td>
				</tr>
				<tr valign="top" id="watermark_position_row" style="<?php echo $is_tiled ? 'display:none' : ''; ?>">
					<th scope="row"><?php esc_html_e('Position', 'coding-bunny-image-optimizer-lite'); ?></th>
					<td><?php $this->watermark_position_callback(); ?></td>
				</tr>
				<tr valign="top" id="watermark_padding_row" style="<?php echo $is_tiled ? 'display:none' : ''; ?>">
					<th scope="row"><label for="cbio-watermark-padding"><?php esc_html_e('Padding (px)', 'coding-bunny-image-optimizer-lite'); ?></label></th>
					<td>
						<input type="number" id="cbio-watermark-padding" name="<?php echo esc_attr(self::OPTION_KEY); ?>[watermark_padding]" value="<?php echo esc_attr($this->options['watermark_padding'] ?? 10); ?>" min="0" max="500" />
					</td>
				</tr>
				<tr valign="top">
					<th scope="row"><label for="cbio-watermark-min-width"><?php esc_html_e('Minimum width threshold (px)', 'coding-bunny-image-optimizer-lite'); ?></label></th>
					<td>
						<input type="number" id="cbio-watermark-min-width" name="<?php echo esc_attr(self::OPTION_KEY); ?>[watermark_min_width]" value="<?php echo esc_attr($this->get_min_width()); ?>" min="0" max="10000" />
						<p class="cbio-notes"><?php esc_html_e('The watermark is applied only to images, and generated image sizes, at least this wide. Narrower images are skipped: the Media Library shows the watermark status of each image.', 'coding-bunny-image-optimizer-lite'); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(esc_html__('Save Settings', 'coding-bunny-image-optimizer-lite')); ?>
		</form><hr>
		<div class="cbio-warning" role="alert">
			<?php esc_html_e('WARNING: If you feel you do not need the original watermark-free versions of your images, you can delete them to free up space on your server. This operation is irreversible.', 'coding-bunny-image-optimizer-lite'); ?>
		</div>
		<div class="cbio-info">
			<strong><?php esc_html_e('BACKUP FOLDER:', 'coding-bunny-image-optimizer-lite'); ?></strong>
			<?php echo esc_html($backup_stats['count']); ?>
			<?php esc_html_e('images, potential space to free', 'coding-bunny-image-optimizer-lite'); ?>
			<?php echo esc_html(cbio_human_filesize($backup_stats['size'])); ?>
		</div>
		<form method="post" onsubmit="return confirm('<?php echo esc_js(__('Are you sure you want to proceed? This action is irreversible.', 'coding-bunny-image-optimizer-lite')); ?>');">
			<?php wp_nonce_field('cbio_delete_backup_images', 'cbio_delete_backup_images_nonce'); ?>
			<button type="submit" name="delete_backup_images" class="button button-delete">
				<span class="dashicons dashicons-trash" aria-hidden="true"></span>
				<?php esc_html_e('Delete All Backup Images', 'coding-bunny-image-optimizer-lite'); ?></button>
			</form>
			<?php
		}



		public function delete_backup_images() {
			$upload_dir = wp_upload_dir();
			$backup_dir = $upload_dir['basedir'] . '/cbio_watermark_backups/';
			$deleted = 0;
			if (file_exists($backup_dir)) {
				$files = glob($backup_dir . '*');
				if (is_array($files)) {
					foreach ($files as $file) {
						if (wp_delete_file($file)) $deleted++;
					}
				}
			}
			return $deleted;
		}

		public function register_settings() {
			register_setting(
			'watermark_option_group',
			self::OPTION_KEY,
			array($this, 'sanitize_watermark_options')
		);
	}

	public function sanitize_watermark_options($input) {
		$sanitized_input = wp_parse_args(get_option(self::OPTION_KEY, array()), self::$DEFAULTS);
		$boolean_keys = array('enable_auto_watermark','enable_bulk_actions');
		foreach ($boolean_keys as $bk) {
			$sanitized_input[$bk] = '0';
		}
		if (is_array($input)) {
			foreach ($input as $key => $value) {
				switch ($key) {
					case 'enable_auto_watermark':
					case 'enable_bulk_actions':
					$sanitized_input[$key] = ($value === '1') ? '1' : '0';
					break;
					case 'watermark_type':
					$sanitized_input[$key] = in_array($value, ['image', 'text'], true) ? $value : 'image';
					break;
					case 'watermark_text':
					$sanitized_input[$key] = substr(sanitize_text_field($value), 0, 200);
					break;
					case 'watermark_text_size':
					$sanitized_input[$key] = max(1, min(100, intval($value)));
					break;
					case 'watermark_text_font':
					$allowed_fonts = ['montserrat', 'playfair_display', 'roboto', 'verdana'];
					$sanitized_input[$key] = in_array($value, $allowed_fonts, true) ? $value : 'montserrat';
					break;
					case 'watermark_text_pattern':
					$sanitized_input[$key] = in_array($value, ['single', 'tiled', 'diagonal'], true) ? $value : 'single';
					break;
					case 'watermark_text_gap_x':
					case 'watermark_text_gap_y':
					$sanitized_input[$key] = max(0, min(100, round(floatval($value), 1)));
					break;
					case 'watermark_text_angle':
					$sanitized_input[$key] = max(-90, min(90, intval($value)));
					break;
					case 'watermark_text_color':
					$sanitized_input[$key] = preg_match('/^#[a-fA-F0-9]{6}$/', $value) ? $value : '#000000';
					break;
					case 'watermark_image_id':
					$img_id = intval($value);
					$mime  = $img_id ? get_post_mime_type($img_id) : '';
					$sanitized_input[$key] = ($img_id && $mime && strpos($mime, 'image/') === 0) ? $img_id : '';
					break;
					case 'watermark_position':
					$allowed_positions = ['top-left', 'top-center', 'top-right', 'center-left', 'center', 'center-right', 'bottom-left', 'bottom-center', 'bottom-right'];
					$sanitized_input[$key] = in_array($value, $allowed_positions, true) ? $value : 'bottom-right';
					break;
					case 'watermark_size':
					$sanitized_input[$key] = max(1, min(100, floatval($value)));
					break;
					case 'watermark_opacity':
					$sanitized_input[$key] = max(0, min(100, floatval($value)));
					break;
					case 'watermark_padding':
					case 'watermark_min_width':
					$sanitized_input[$key] = max(0, intval($value));
					break;
					default:
					$sanitized_input[$key] = sanitize_text_field($value);
					break;
				}
			}
		}
		return $sanitized_input;
	}

	public function watermark_size_callback() {
		$size = isset($this->options['watermark_size']) ? $this->options['watermark_size'] : 20;
		?>
		<input type="number" id="cbio-watermark-text-size"
		name="<?php echo esc_attr(self::OPTION_KEY); ?>[watermark_text_size]"
		value="<?php echo esc_attr($this->options['watermark_text_size'] ?? 50); ?>"
		min="1" max="100"
		oninput="this.nextElementSibling.value=this.value + '%'" />
		<p class="cbio-notes"><?php esc_html_e('Set a number between 0 and 100. 100 makes the width of the watermark image equal to the width of the image to which it is applied.', 'coding-bunny-image-optimizer-lite'); ?></p>
		<?php
	}

	public function watermark_opacity_callback() {
		$opacity = isset($this->options['watermark_opacity']) ? $this->options['watermark_opacity'] : 100;
		?>
		<input type="number" id="cbio-watermark-opacity" name="<?php echo esc_attr(self::OPTION_KEY); ?>[watermark_opacity]" value="<?php echo esc_attr($opacity); ?>" min="0" max="100" oninput="this.nextElementSibling.value = this.value" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr($opacity); ?>">
		<p class="cbio-notes"><?php esc_html_e('Set a number between 0 and 100. 0 makes the watermark completely transparent, while 100 makes it fully opaque.', 'coding-bunny-image-optimizer-lite'); ?></p>
		<?php
	}

	public function watermark_position_callback() {
		$positions = [
			['top-left', 'Top Left'], ['top-center', 'Top Center'], ['top-right', 'Top Right'],
			['center-left', 'Center Left'], ['center', 'Center'], ['center-right', 'Center Right'],
			['bottom-left', 'Bottom Left'], ['bottom-center', 'Bottom Center'], ['bottom-right', 'Bottom Right']
		];
		$selected = $this->options['watermark_position'] ?? 'bottom-right';
		echo '<div class="watermark-position-radios"><table role="presentation">';
		for ($i = 0; $i < 3; $i++) {
			echo '<tr>';
			for ($j = 0; $j < 3; $j++) {
				list($pos, $lbl) = $positions[$i * 3 + $j];
				echo '<td><div class="cbio-radio-button-wrapper">';
				printf(
				'<input type="radio" id="position_%1$s" name="%4$s[watermark_position]" value="%1$s" %2$s />'.
				'<label for="position_%1$s" class="cbio-watermark-label">%3$s</label>',
				esc_attr($pos),
				checked($selected, $pos, false),
				esc_html($lbl),
				esc_attr(self::OPTION_KEY)
			);
			echo '</div></td>';
		}
		echo '</tr>';
	}
	echo '</table></div>';
}

public function enqueue_scripts($hook) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	if ( 'upload.php' !== $hook && 'coding-bunny-image-watermark' !== $page ) {
		return;
	}
	$this->options = $this->get_options();
	wp_enqueue_media();
	wp_enqueue_script(
	'cbio-watermark',
	plugin_dir_url(__DIR__) . 'assets/js/cbiw-scripts.js',
	array(),
	CBIO_VERSION,
	true
);
$preview_data = array(
	'type'       => $this->options['watermark_type'] ?? 'image',
	'text'       => apply_filters('cbio_watermark_text', $this->options['watermark_text'] ?? ''),
	'text_size'  => $this->options['watermark_text_size'] ?? 50,
	'text_font'  => $this->options['watermark_text_font'] ?? 'montserrat',
	'text_color' => $this->options['watermark_text_color'] ?? '#000000',
	'image_id'   => $this->options['watermark_image_id'] ?? '',
	'image_url'  => !empty($this->options['watermark_image_id']) ? wp_get_attachment_url($this->options['watermark_image_id']) : '',
	'opacity'    => $this->options['watermark_opacity'] ?? 100,
	'position'   => $this->options['watermark_position'] ?? 'bottom-right',
	'size'       => $this->options['watermark_size'] ?? 20,
	'padding'    => $this->options['watermark_padding'] ?? 10,
);
wp_add_inline_script(
'cbio-watermark',
'window.CBIO_WATERMARK_PREVIEW_DATA = ' . wp_json_encode($preview_data) . ';',
'before'
);
}

public function register_bulk_actions($bulk_actions) {
$this->options = $this->get_options();
if (($this->options['enable_bulk_actions'] ?? '0') == '1') {
$bulk_actions['cbio_watermark_separator'] = '--WATERMARK--';
$bulk_actions['apply_watermark'] = __('Apply Watermark', 'coding-bunny-image-optimizer-lite');
$bulk_actions['restore_images'] = __('Restore Original Images', 'coding-bunny-image-optimizer-lite');
}
return $bulk_actions;
}

public function handle_bulk_actions($redirect_to, $doaction, $attachment_ids) {
if (!in_array($doaction, array('apply_watermark', 'restore_images'), true)) return $redirect_to;
if (!$this->user_can_manage()) wp_die(esc_html__('Insufficient permissions.', 'coding-bunny-image-optimizer-lite'));
$redirect_to = remove_query_arg(array('bulk_watermarked', 'bulk_skipped', 'bulk_restored'), $redirect_to);
if (!is_array($attachment_ids) || empty($attachment_ids)) return $redirect_to;
global $wp_filesystem;
if (empty($wp_filesystem)) {
require_once ABSPATH . 'wp-admin/includes/file.php';
WP_Filesystem();
}
$upload_dir = wp_upload_dir();
$backup_dir = trailingslashit($upload_dir['basedir']) . 'cbio_watermark_backups/';
if (!$wp_filesystem->is_dir($backup_dir)) {
if (!$wp_filesystem->mkdir($backup_dir, 0755)) return $redirect_to;
}
if ($doaction === 'apply_watermark') {
$counts = $this->process_watermark_batch($attachment_ids, $backup_dir);
$redirect_to = add_query_arg(array('bulk_watermarked' => $counts['applied'], 'bulk_skipped' => $counts['skipped']), $redirect_to);
} elseif ($doaction === 'restore_images') {
	$restored_count = $this->restore_images_batch($attachment_ids, $backup_dir);
	$redirect_to = add_query_arg('bulk_restored', $restored_count, $redirect_to);
}
return $redirect_to;
}

private function process_watermark_batch($attachment_ids, $backup_dir) {
$batch_size = 10;
$counts = array('applied' => 0, 'skipped' => 0);
foreach (array_chunk($attachment_ids, $batch_size) as $batch) {
	foreach ($batch as $attachment_id) {
		try {
			$result = $this->backup_and_watermark_image($attachment_id, $backup_dir, true);
			if ('applied' === $result) {
				$counts['applied']++;
			} elseif ('skipped' === $result) {
				$counts['skipped']++;
			}
		} catch (Exception $e) {}
		}
	}
	return $counts;
}

private function restore_images_batch($attachment_ids, $backup_dir) {
	$batch_size = 10;
	$restored_count = 0;
	foreach (array_chunk($attachment_ids, $batch_size) as $batch) {
		foreach ($batch as $attachment_id) {
			try {
				if ($this->restore_single_image($attachment_id, $backup_dir)) {
					delete_post_meta($attachment_id, self::META_WATERMARKED);
					$restored_count++;
				}
			} catch (Exception $e) {}
			}
		}
		delete_transient('cbio_backup_stats');
		return $restored_count;
	}

	public function admin_notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if (!isset($_GET['bulk_watermarked']) && !isset($_GET['bulk_restored']) && !isset($_GET['bulk_skipped'])) return;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if (isset($_GET['bulk_watermarked'])) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$count = intval($_GET['bulk_watermarked']);
			// translators: %d: Number of images watermarked.
			printf('<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html(sprintf(_n('%d image watermarked.', '%d images watermarked.', $count, 'coding-bunny-image-optimizer-lite'), $count)));
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$skipped = isset($_GET['bulk_skipped']) ? absint($_GET['bulk_skipped']) : 0;
		if ($skipped > 0) {
			$message = sprintf(
				/* translators: 1: number of skipped images, 2: minimum width threshold in pixels. */
				_n('%1$d image skipped because it is narrower than the minimum width threshold (%2$d px).', '%1$d images skipped because they are narrower than the minimum width threshold (%2$d px).', $skipped, 'coding-bunny-image-optimizer-lite'),
				$skipped,
				$this->get_min_width()
			);
			printf(
				'<div class="notice notice-warning is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
				esc_html($message),
				esc_url(admin_url('admin.php?page=coding-bunny-image-watermark')),
				esc_html__('Change the threshold', 'coding-bunny-image-optimizer-lite')
			);
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if (isset($_GET['bulk_restored'])) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$count = intval($_GET['bulk_restored']);
			// translators: %d: Number of images restored.
			printf('<div class="notice notice-info is-dismissible"><p>%s</p></div>', esc_html(sprintf(_n('%d image restored.', '%d images restored.', $count, 'coding-bunny-image-optimizer-lite'), $count)));
		}
	}

	public function apply_watermark_to_image($image_url, $is_thumbnail = false) {
		if (empty($image_url)) return false;
		$options = wp_parse_args(get_option(self::OPTION_KEY), self::$DEFAULTS);
		if (!apply_filters('cbio_watermark_should_apply', true, $image_url, $options, array('is_thumbnail' => $is_thumbnail))) return false;
		$image_path = Cbio_Watermark_Functions::get_local_path_from_url($image_url);
		if (file_exists($image_path)) {
			list($img_w) = getimagesize($image_path);
			if ($img_w < intval($options['watermark_min_width'])) return false;
		} else {
			return false;
		}
		$type = $options['watermark_type'];
		if ($type === 'image') {
			$watermark_image = wp_get_attachment_image_src($options['watermark_image_id'], 'full');
			if (!$watermark_image) return false;
			try {
				$watermark_image_path = Cbio_Watermark_Functions::get_local_path_from_url($watermark_image[0]);
				$image_path = Cbio_Watermark_Functions::get_local_path_from_url($image_url);
				$watermark = Cbio_Watermark_Functions::create_image_resource($watermark_image_path);
				$original_image = Cbio_Watermark_Functions::create_image_resource($image_path);
				if (!$watermark || !$original_image) throw new Exception('Failed to create image resources');
				list($image_width, $image_height) = getimagesize($image_path);
				list($watermark_width, $watermark_height) = getimagesize($watermark_image_path);
				$scale = max(0.01, min(1.0, $options['watermark_size'] / 100));
				$new_watermark_width = (int)($image_width * $scale);
				$new_watermark_height = (int)($new_watermark_width * $watermark_height / $watermark_width);
				$watermark_resized = Cbio_Watermark_Functions::resize_image_with_transparency(
				$watermark,
				$watermark_width,
				$watermark_height,
				$new_watermark_width,
				$new_watermark_height
			);
			Cbio_Watermark_Functions::apply_image_opacity($watermark_resized, $options['watermark_opacity']);
			$position = Cbio_Watermark_Functions::calculate_watermark_position(
			$image_width,
			$image_height,
			$new_watermark_width,
			$new_watermark_height,
			$options['watermark_position'],
			$options['watermark_padding']
		);
		imagecopy(
		$original_image,
		$watermark_resized,
		(int)$position['x'],
		(int)$position['y'],
		0,
		0,
		(int)$new_watermark_width,
		(int)$new_watermark_height
	);
	Cbio_Watermark_Functions::save_image($original_image, $image_path);
	return true;
} catch (Exception $e) {
	return false;
} finally {
	if (isset($watermark) && $watermark !== false) imagedestroy($watermark);
	if (isset($original_image) && $original_image !== false) imagedestroy($original_image);
	if (isset($watermark_resized) && $watermark_resized !== false) imagedestroy($watermark_resized);
}
}
if ($type === 'text') {
$text = apply_filters('cbio_watermark_text', $options['watermark_text']);
$font_size_percent = intval($options['watermark_text_size']);
$font_name = $options['watermark_text_font'];
$color = $options['watermark_text_color'];
$position = $options['watermark_position'];
$padding = intval($options['watermark_padding']);
$opacity = intval($options['watermark_opacity']);
$pattern = $options['watermark_text_pattern'] ?? 'single';
$angle = intval($options['watermark_text_angle'] ?? 30);
$gap_x = floatval($options['watermark_text_gap_x'] ?? 10);
$gap_y = floatval($options['watermark_text_gap_y'] ?? 6);
$image_path = Cbio_Watermark_Functions::get_local_path_from_url($image_url);
$result = Cbio_Watermark_Functions::apply_text_watermark(
$image_path,
$text,
$font_name,
$font_size_percent,
$color,
$position,
$padding,
$image_path,
$opacity,
$pattern,
$angle,
$gap_x,
$gap_y
);
return $result;
}
return false;
}

public function apply_watermark($metadata, $attachment_id) {
$options = $this->get_options();
$force = apply_filters('cbio_watermark_force', false, $attachment_id, 'upload');
if ($this->is_already_watermarked($attachment_id) && !$force) return $metadata;
if (isset($options['enable_auto_watermark']) && $options['enable_auto_watermark'] == '1') {
$file_url = $this->clean_attachment_url($attachment_id);
if (!$file_url) return $metadata;
$lock_id = 'auto_' . $attachment_id;
if (!$this->acquire_lock($lock_id)) return $metadata;
$min_width = $this->get_min_width();
$upload_dir = wp_upload_dir();
$backup_dir = $upload_dir['basedir'] . '/cbio_watermark_backups/';
global $wp_filesystem;
if (empty($wp_filesystem)) {
require_once ABSPATH . 'wp-admin/includes/file.php';
WP_Filesystem();
}
if (!$wp_filesystem->is_dir($backup_dir)) $wp_filesystem->mkdir($backup_dir, 0755);
$backup_file_path = trailingslashit($backup_dir) . basename($file_url);
$image_path = Cbio_Watermark_Functions::get_local_path_from_url($file_url);
if (file_exists($image_path)) {
list($orig_w) = getimagesize($image_path);
if ($orig_w >= $min_width) {
	if (!$wp_filesystem->exists($backup_file_path)) {
		$wp_filesystem->copy($image_path, $backup_file_path);
	}
	if ($this->apply_watermark_to_image($file_url)) {
		$this->mark_watermarked($attachment_id);
		do_action('cbio_watermark_applied', $attachment_id, array('context' => 'upload_main'));
	}
}
}
if (isset($metadata['sizes'])) {
foreach ($metadata['sizes'] as $size) {
	if (empty($size['file'])) continue;
	$thumbnail_file = $size['file'];
	$thumbnail_url = str_replace(basename($file_url), $thumbnail_file, $file_url);
	$thumb_path = Cbio_Watermark_Functions::get_local_path_from_url($thumbnail_url);
	if (file_exists($thumb_path)) {
		list($w) = getimagesize($thumb_path);
		if ($w >= $min_width) {
			$backup_thumbnail_path = trailingslashit($backup_dir) . basename($thumbnail_url);
			if (!$wp_filesystem->exists($backup_thumbnail_path)) {
				if ($wp_filesystem->exists($thumb_path)) {
					$wp_filesystem->copy($thumb_path, $backup_thumbnail_path);
				}
			}
			if ($this->apply_watermark_to_image($thumbnail_url, true)) {
				do_action('cbio_watermark_applied', $attachment_id, array('context' => 'upload_thumbnail', 'size' => $thumbnail_file));
			}
		}
	}
}
}
$this->release_lock($lock_id);
delete_transient('cbio_backup_stats');
}
return $metadata;
}

private function clean_attachment_url($attachment_id) {
$url = wp_get_attachment_url($attachment_id);
return $url ? preg_replace('/[?#].*$/', '', $url) : $url;
}

private function backup_and_watermark_image($attachment_id, $backup_dir, $force = false) {
$file_url = $this->clean_attachment_url($attachment_id);
if (!$file_url) return 'failed';
if ($this->is_below_min_width($attachment_id)) return 'skipped';
if (!$this->acquire_lock('bulk_' . $attachment_id)) return 'failed';
$status = 'failed';
$backup_file_path = trailingslashit($backup_dir) . basename($file_url);
Cbio_Watermark_Functions::safe_backup_file($file_url, $backup_file_path);
if ($force || !$this->is_already_watermarked($attachment_id)) {
if ($this->apply_watermark_to_image($file_url)) {
$this->mark_watermarked($attachment_id);
$status = 'applied';
do_action('cbio_watermark_applied', $attachment_id, array('context' => 'bulk_main'));
}
}
$metadata = wp_get_attachment_metadata($attachment_id);
if (isset($metadata['sizes'])) {
foreach ($metadata['sizes'] as $size) {
if (empty($size['file'])) continue;
$thumbnail_file = $size['file'];
$thumbnail_url = str_replace(basename($file_url), $thumbnail_file, $file_url);
$backup_thumbnail_path = trailingslashit($backup_dir) . basename($thumbnail_url);
Cbio_Watermark_Functions::safe_backup_file($thumbnail_url, $backup_thumbnail_path);
if ($this->apply_watermark_to_image($thumbnail_url, true)) {
	do_action('cbio_watermark_applied', $attachment_id, array('context' => 'bulk_thumbnail', 'size' => $thumbnail_file));
}
}
}
$this->release_lock('bulk_' . $attachment_id);
delete_transient('cbio_backup_stats');
return $status;
}

private function find_backup($backup_dir, $local_path) {
$exact = trailingslashit($backup_dir) . basename($local_path);
if (file_exists($exact)) return $exact;
$stem = pathinfo($local_path, PATHINFO_FILENAME);
$stems = array($stem, preg_replace('/-scaled$/', '', $stem));
foreach (array_unique($stems) as $candidate_stem) {
	foreach (array('jpg', 'jpeg', 'png', 'gif', 'webp', 'avif') as $ext) {
		$candidate = trailingslashit($backup_dir) . $candidate_stem . '.' . $ext;
		if (file_exists($candidate)) return $candidate;
	}
}
return '';
}

private function restore_single_image($attachment_id, $backup_dir) {
$file_url = $this->clean_attachment_url($attachment_id);
if (!$file_url) return false;
$local_path = Cbio_Watermark_Functions::get_local_path_from_url($file_url);
$backup = $this->find_backup($backup_dir, $local_path);
if ('' === $backup) return false;

$current_ext = strtolower(pathinfo($local_path, PATHINFO_EXTENSION));
$backup_ext = strtolower(pathinfo($backup, PATHINFO_EXTENSION));

if ($backup === trailingslashit($backup_dir) . basename($local_path)) {
	Cbio_Watermark_Functions::safe_restore_file($backup, $local_path);
	$metadata = wp_get_attachment_metadata($attachment_id);
	if (isset($metadata['sizes'])) {
		foreach ($metadata['sizes'] as $size) {
			if (empty($size['file'])) continue;
			$thumb_path = trailingslashit(dirname($local_path)) . $size['file'];
			$thumb_backup = trailingslashit($backup_dir) . basename($size['file']);
			if (file_exists($thumb_backup)) {
				Cbio_Watermark_Functions::safe_restore_file($thumb_backup, $thumb_path);
			}
		}
	}
} else {
	if ($backup_ext === $current_ext || in_array($current_ext, array('jpg', 'jpeg'), true) && in_array($backup_ext, array('jpg', 'jpeg'), true)) {
		if (!copy($backup, $local_path)) return false;
	} elseif (function_exists('cbio_convert_images') && in_array($current_ext, array('webp', 'avif'), true)) {
		if (!cbio_convert_images($backup, $local_path, $current_ext) || !file_exists($local_path)) return false;
	} else {
		return false;
	}
	require_once CBIO_PLUGIN_DIR . 'includes/media-tools.php';
	cbio_media_delete_size_files($attachment_id, false);
	$regenerated = cbio_media_regenerate_metadata($attachment_id);
	if (is_wp_error($regenerated)) return false;
}
clean_post_cache($attachment_id);
do_action('cbio_watermark_restored', $attachment_id);
return true;
}
}

if (is_admin()) {
$GLOBALS['cbio_watermarker'] = new CBIO_Watermarker();
}