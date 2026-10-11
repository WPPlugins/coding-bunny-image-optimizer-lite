<?php
defined( 'ABSPATH' ) || exit;

class CBIO_Protector_Settings {

	const OPTION = 'cbip_settings';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_cbip_save_settings', array( $this, 'save' ) );
		add_filter( 'cbio_sidebar_badge_protector', array( $this, 'sidebar_badge' ) );
	}

	public function add_menu() {
		add_submenu_page(
			'coding-bunny-image-optimizer',
			esc_html__( 'Image Optimizer', 'coding-bunny-image-optimizer-lite' ),
			esc_html__( 'Protector', 'coding-bunny-image-optimizer-lite' ),
			'manage_options',
			'coding-bunny-image-protector',
			array( $this, 'render' )
		);
	}

	public function sidebar_badge( $badge ) {
		$count = cbio_cbip_count_protected();
		return $count ? number_format_i18n( $count ) : $badge;
	}

	private function toggles() {
		return array(
			'window_blur'     => array(
				'label' => __( 'Screenshots and window switching', 'coding-bunny-image-optimizer-lite' ),
				'help'  => __( 'Hide protected images while the visitor switches to another window or app, for example to use a screenshot tool.', 'coding-bunny-image-optimizer-lite' ),
			),
			'devtools'        => array(
				'label' => __( 'Developer tools', 'coding-bunny-image-optimizer-lite' ),
				'help'  => __( 'Hide protected images when the browser developer tools are opened.', 'coding-bunny-image-optimizer-lite' ),
			),
			'shortcuts'       => array(
				'label' => __( 'Keyboard shortcuts', 'coding-bunny-image-optimizer-lite' ),
				'help'  => __( 'Hide protected images when screenshot, print or developer tools shortcuts are pressed.', 'coding-bunny-image-optimizer-lite' ),
			),
			'print'           => array(
				'label' => __( 'Printing', 'coding-bunny-image-optimizer-lite' ),
				'help'  => __( 'Replace protected images with the placeholder when the page is printed or saved as PDF.', 'coding-bunny-image-optimizer-lite' ),
			),
			'exclude_editors' => array(
				'label' => __( 'Logged-in editors', 'coding-bunny-image-optimizer-lite' ),
				'help'  => __( 'Do not protect images for logged-in users who can upload files, such as administrators and editors, so you can work on the site without restrictions.', 'coding-bunny-image-optimizer-lite' ),
			),
			'auto_protect'    => array(
				'label' => __( 'New uploads', 'coding-bunny-image-optimizer-lite' ),
				'help'  => __( 'Protect every new image automatically when it is uploaded.', 'coding-bunny-image-optimizer-lite' ),
			),
		);
	}

	public function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'coding-bunny-image-optimizer-lite' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'cbip_save_settings', 'cbip_settings_nonce' );

		$settings = array();
		foreach ( array_keys( $this->toggles() ) as $key ) {
			$settings[ $key ] = isset( $_POST['cbip'][ $key ] ) ? 1 : 0;
		}
		$settings['label'] = isset( $_POST['cbip']['label'] ) ? sanitize_text_field( wp_unslash( $_POST['cbip']['label'] ) ) : '';
		update_option( self::OPTION, $settings, true );

		wp_safe_redirect( add_query_arg( array( 'page' => 'coding-bunny-image-protector', 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private function protected_list_url() {
		$slug = class_exists( 'CodingBunny_Image_Organizer' ) ? CodingBunny_Image_Organizer::PROTECTED_FILTER_SLUG : '';
		return $slug ? admin_url( 'upload.php?mode=list&image_category=' . $slug ) : admin_url( 'upload.php?mode=list' );
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = cbio_cbip_get_settings();
		$count    = cbio_cbip_count_protected();
		?>
		<div class="wrap cbio-wrap cbio-dashboard">
			<?php cbio_render_admin_header(); ?>
			<div class="cbio-ic-wrap">
				<?php cbio_render_sidebar( 'protector' ); ?>
				<div class="cbio-ic-content">
					<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
					<?php if ( isset( $_GET['updated'] ) ) : ?>
						<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'coding-bunny-image-optimizer-lite' ); ?></p></div>
					<?php endif; ?>

					<div class="cbio-info">
						<?php esc_html_e( 'Choose the images to protect from the Media Library: open an image and tick "Protect this image", or use the "Protect images" bulk action in the list view. Protected images cannot be right-clicked or dragged, and are replaced by a placeholder when someone tries to copy them.', 'coding-bunny-image-optimizer-lite' ); ?>
					</div>

					<div class="cbio-stats">
						<div class="cbio-stat">
							<span class="cbio-stat-value"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
							<span class="cbio-stat-label"><?php esc_html_e( 'Protected images', 'coding-bunny-image-optimizer-lite' ); ?></span>
						</div>
					</div>
					<p>
						<a class="button button-secondary" href="<?php echo esc_url( $this->protected_list_url() ); ?>">
							<span class="dashicons dashicons-admin-media" aria-hidden="true"></span>
							<?php echo $count ? esc_html__( 'View protected images', 'coding-bunny-image-optimizer-lite' ) : esc_html__( 'Open the Media Library', 'coding-bunny-image-optimizer-lite' ); ?>
						</a>
					</p>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'cbip_save_settings', 'cbip_settings_nonce' ); ?>
						<input type="hidden" name="action" value="cbip_save_settings" />
						<table class="cbio-form-table">
							<?php foreach ( $this->toggles() as $key => $toggle ) : ?>
								<tr valign="top">
									<th scope="row"><label for="cbip-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $toggle['label'] ); ?></label></th>
									<td>
										<label class="cbio-toggle-label">
											<input type="checkbox" class="cbio-toggle" id="cbip-<?php echo esc_attr( $key ); ?>" name="cbip[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $settings[ $key ] ) ); ?> />
											<span class="cbio-slider"></span>
											<?php echo esc_html( $toggle['help'] ); ?>
										</label>
									</td>
								</tr>
							<?php endforeach; ?>
							<tr valign="top">
								<th scope="row"><label for="cbip-label"><?php esc_html_e( 'Placeholder text', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<input type="text" class="regular-text" id="cbip-label" name="cbip[label]" value="<?php echo esc_attr( $settings['label'] ); ?>" placeholder="<?php esc_attr_e( 'Image protected', 'coding-bunny-image-optimizer-lite' ); ?>" maxlength="40" />
									<p class="cbio-notes"><?php esc_html_e( 'Text shown next to the lock icon when a protected image is hidden. Leave empty to use the default.', 'coding-bunny-image-optimizer-lite' ); ?></p>
								</td>
							</tr>
						</table>
						<div class="cbio-warning">
							<?php esc_html_e( 'No method can make an image shown on a website impossible to copy. Protection discourages casual copying and hides images from the most common tools.', 'coding-bunny-image-optimizer-lite' ); ?>
						</div>
						<?php submit_button( esc_html__( 'Save Settings', 'coding-bunny-image-optimizer-lite' ) ); ?>
					</form>
				</div>
			</div>
		</div>
		<?php
	}
}
