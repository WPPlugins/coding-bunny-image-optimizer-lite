<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBIO_Upload_Rules {

	const PAGE   = 'cbio-upload-rules';
	const OPTION = 'cbio_upload_rules';

	public function __construct() {
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'check' ), 1 );
		add_filter( 'wp_handle_sideload_prefilter', array( $this, 'check' ), 1 );
		add_filter( 'plupload_default_settings', array( $this, 'plupload' ) );
		add_action( 'post-upload-ui', array( $this, 'hint' ) );
		add_action( 'admin_print_footer_scripts', array( $this, 'print_rules_for_browser' ), 1 );
		add_action( 'wp_print_footer_scripts', array( $this, 'print_rules_for_browser' ), 1 );
		if ( is_admin() ) {
			add_action( 'admin_menu', array( $this, 'register_page' ) );
			add_action( 'admin_post_cbio_upload_rules_save', array( $this, 'save' ) );
		}
	}

	public static function formats() {
		return array(
			'jpg'  => 'JPG',
			'png'  => 'PNG',
			'gif'  => 'GIF',
			'webp' => 'WebP',
			'avif' => 'AVIF',
			'svg'  => 'SVG',
			'heic' => 'HEIC',
		);
	}

	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'max_size'       => 0,
				'min_width'      => 0,
				'min_height'     => 0,
				'formats'        => array_keys( self::formats() ),
				'exclude_admins' => 1,
			)
		);
	}

	private static function applies() {
		$settings = self::settings();
		$applies  = ! ( ! empty( $settings['exclude_admins'] ) && current_user_can( 'manage_options' ) );
		return (bool) apply_filters( 'cbio_upload_rules_apply', $applies );
	}

	public function check( $file ) {
		if ( ! empty( $file['error'] ) || empty( $file['name'] ) || ! self::applies() ) {
			return $file;
		}
		$ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		$ext = in_array( $ext, array( 'jpeg', 'jpe' ), true ) ? 'jpg' : $ext;
		if ( ! array_key_exists( $ext, self::formats() ) ) {
			return $file;
		}
		$settings = self::settings();
		$formats  = (array) $settings['formats'];

		if ( ! in_array( $ext, $formats, true ) ) {
			$labels = array_intersect_key( self::formats(), array_flip( $formats ) );
			$file['error'] = sprintf(
				/* translators: 1: file format, 2: list of allowed formats. */
				__( '%1$s images are not allowed on this site. Allowed formats: %2$s.', 'coding-bunny-image-optimizer-lite' ),
				self::formats()[ $ext ],
				$labels ? implode( ', ', $labels ) : __( 'none', 'coding-bunny-image-optimizer-lite' )
			);
			return $file;
		}

		$size = isset( $file['size'] ) ? (int) $file['size'] : ( is_readable( $file['tmp_name'] ?? '' ) ? (int) filesize( $file['tmp_name'] ) : 0 );
		$max  = (float) $settings['max_size'];
		if ( $max > 0 && $size > $max * MB_IN_BYTES ) {
			$file['error'] = sprintf(
				/* translators: 1: file size, 2: maximum size. */
				__( 'This image is %1$s, larger than the maximum of %2$s allowed on this site. Reduce its size and try again.', 'coding-bunny-image-optimizer-lite' ),
				size_format( $size, 1 ),
				size_format( $max * MB_IN_BYTES, 1 )
			);
			return $file;
		}

		$min_w = (int) $settings['min_width'];
		$min_h = (int) $settings['min_height'];
		if ( ( $min_w || $min_h ) && 'svg' !== $ext && ! empty( $file['tmp_name'] ) ) {
			$dims = @getimagesize( $file['tmp_name'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( $dims && ( $dims[0] < $min_w || $dims[1] < $min_h ) ) {
				$file['error'] = sprintf(
					/* translators: 1: image width, 2: image height, 3: minimum width, 4: minimum height. */
					__( 'This image is %1$d × %2$d px, smaller than the minimum of %3$d × %4$d px required on this site.', 'coding-bunny-image-optimizer-lite' ),
					$dims[0],
					$dims[1],
					$min_w,
					$min_h
				);
			}
		}

		return $file;
	}

	public function print_rules_for_browser() {
		if ( ! wp_script_is( 'cbio-browser-convert', 'enqueued' ) && ! wp_script_is( 'cbio-browser-convert', 'done' ) ) {
			return;
		}
		if ( ! self::applies() ) {
			return;
		}
		$rules = self::settings();
		wp_print_inline_script_tag( 'window.cbioUploadRules = ' . wp_json_encode( array( 'formats' => array_values( (array) $rules['formats'] ) ) ) . ';' );
	}

	public function plupload( $settings ) {
		$rules = self::settings();
		if ( self::applies() && (float) $rules['max_size'] > 0 && isset( $settings['filters'] ) ) {
			$bytes = (int) ( (float) $rules['max_size'] * MB_IN_BYTES );
			if ( empty( $settings['filters']['max_file_size'] ) || (int) $settings['filters']['max_file_size'] > $bytes ) {
				$settings['filters']['max_file_size'] = $bytes . 'b';
			}
		}
		return $settings;
	}

	public static function summary() {
		$rules = self::settings();
		$parts = array();
		if ( (float) $rules['max_size'] > 0 ) {
			/* translators: %s: maximum file size. */
			$parts[] = sprintf( __( 'maximum %s', 'coding-bunny-image-optimizer-lite' ), size_format( (float) $rules['max_size'] * MB_IN_BYTES, 1 ) );
		}
		if ( (int) $rules['min_width'] || (int) $rules['min_height'] ) {
			/* translators: 1: minimum width, 2: minimum height. */
			$parts[] = sprintf( __( 'at least %1$d × %2$d px', 'coding-bunny-image-optimizer-lite' ), (int) $rules['min_width'], (int) $rules['min_height'] );
		}
		$labels = array_intersect_key( self::formats(), array_flip( (array) $rules['formats'] ) );
		if ( count( $labels ) < count( self::formats() ) ) {
			/* translators: %s: list of formats. */
			$parts[] = sprintf( __( 'formats: %s', 'coding-bunny-image-optimizer-lite' ), implode( ', ', $labels ) );
		}
		return $parts;
	}

	public function hint() {
		$parts = self::summary();
		if ( ! $parts || ! self::applies() ) {
			return;
		}
		echo '<p class="cbio-upload-rules-hint">' . esc_html( sprintf( /* translators: %s: list of rules. */ __( 'Image upload rules: %s.', 'coding-bunny-image-optimizer-lite' ), implode( '; ', $parts ) ) ) . '</p>';
	}

	public function register_page() {
		add_submenu_page(
			'coding-bunny-image-optimizer',
			esc_html__( 'Image Optimizer', 'coding-bunny-image-optimizer-lite' ),
			esc_html__( 'Upload Rules', 'coding-bunny-image-optimizer-lite' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	public function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'coding-bunny-image-optimizer-lite' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'cbio_upload_rules_save', 'cbio_rules_nonce' );
		$formats = isset( $_POST['formats'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['formats'] ) ) : array();
		update_option(
			self::OPTION,
			array(
				'max_size'       => isset( $_POST['max_size'] ) ? max( 0, round( (float) sanitize_text_field( wp_unslash( $_POST['max_size'] ) ), 1 ) ) : 0,
				'min_width'      => isset( $_POST['min_width'] ) ? absint( $_POST['min_width'] ) : 0,
				'min_height'     => isset( $_POST['min_height'] ) ? absint( $_POST['min_height'] ) : 0,
				'formats'        => array_values( array_intersect( array_keys( self::formats() ), $formats ) ),
				'exclude_admins' => isset( $_POST['exclude_admins'] ) ? 1 : 0,
			)
		);
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$rules = self::settings();
		?>
		<div class="wrap cbio-wrap cbio-dashboard">
			<?php cbio_render_admin_header(); ?>
			<div class="cbio-ic-wrap">
				<?php cbio_render_tool_sidebar( self::PAGE, 'dashicons-upload', __( 'Upload Rules', 'coding-bunny-image-optimizer-lite' ), 'rules' ); ?>
				<div class="cbio-ic-content">
					<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
					<?php if ( isset( $_GET['updated'] ) ) : ?>
						<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'coding-bunny-image-optimizer-lite' ); ?></p></div>
					<?php endif; ?>
					<div class="cbio-info"><?php esc_html_e( 'Stop uploads that do not meet your requirements, for example huge photos taken with a smartphone or images too small for your theme. Visitors see a clear message explaining why the image was rejected. Use 0 to turn a rule off.', 'coding-bunny-image-optimizer-lite' ); ?></div>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'cbio_upload_rules_save', 'cbio_rules_nonce' ); ?>
						<input type="hidden" name="action" value="cbio_upload_rules_save" />
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><label for="cbio-rules-size"><?php esc_html_e( 'Maximum file size (MB)', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<input type="number" id="cbio-rules-size" name="max_size" min="0" step="0.1" value="<?php echo esc_attr( (string) $rules['max_size'] ); ?>" />
									<p class="cbio-notes"><?php esc_html_e( 'Larger images are rejected before they are uploaded.', 'coding-bunny-image-optimizer-lite' ); ?></p>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><?php esc_html_e( 'Minimum dimensions (px)', 'coding-bunny-image-optimizer-lite' ); ?></th>
								<td>
									<label><?php esc_html_e( 'Width', 'coding-bunny-image-optimizer-lite' ); ?> <input type="number" name="min_width" min="0" value="<?php echo esc_attr( (string) $rules['min_width'] ); ?>" style="width:90px" /></label>
									&nbsp;
									<label><?php esc_html_e( 'Height', 'coding-bunny-image-optimizer-lite' ); ?> <input type="number" name="min_height" min="0" value="<?php echo esc_attr( (string) $rules['min_height'] ); ?>" style="width:90px" /></label>
									<p class="cbio-notes"><?php esc_html_e( 'Images that are too small would look blurry in your theme. The maximum dimensions are handled by the Resizing settings of the Optimizer, which reduce large images automatically.', 'coding-bunny-image-optimizer-lite' ); ?></p>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><?php esc_html_e( 'Allowed formats', 'coding-bunny-image-optimizer-lite' ); ?></th>
								<td>
									<div class="cbio-toggle-grid">
										<?php foreach ( self::formats() as $key => $label ) : ?>
											<label class="cbio-toggle-label">
												<input type="checkbox" class="cbio-toggle" name="formats[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, (array) $rules['formats'], true ) ); ?> />
												<span class="cbio-slider"></span>
												<?php echo esc_html( $label ); ?>
											</label>
										<?php endforeach; ?>
									</div>
									<p class="cbio-notes"><?php esc_html_e( 'SVG files also need the Safe SVG extension. Other file types, such as PDF documents, are not affected.', 'coding-bunny-image-optimizer-lite' ); ?></p>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><label for="cbio-rules-admins"><?php esc_html_e( 'Administrators', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" id="cbio-rules-admins" name="exclude_admins" value="1" <?php checked( ! empty( $rules['exclude_admins'] ) ); ?> />
										<span class="cbio-slider"></span>
										<?php esc_html_e( 'Administrators can upload any image, without these rules.', 'coding-bunny-image-optimizer-lite' ); ?>
									</label>
								</td>
							</tr>
						</table>
						<?php submit_button( esc_html__( 'Save Settings', 'coding-bunny-image-optimizer-lite' ) ); ?>
					</form>
				</div>
			</div>
		</div>
		<?php
	}
}

new CBIO_Upload_Rules();
