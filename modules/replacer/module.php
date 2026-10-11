<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once CBIO_PLUGIN_DIR . 'includes/media-tools.php';

class CBIO_Image_Replacer {

	const PAGE = 'cbio-replace-media';

	public function __construct() {
		add_filter( 'wp_get_attachment_url', array( $this, 'add_version' ), 20, 2 );
		add_filter( 'wp_get_attachment_image_src', array( $this, 'add_version_to_src' ), 20, 2 );
		add_filter( 'wp_calculate_image_srcset', array( $this, 'add_version_to_srcset' ), 20, 5 );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( $this, 'register_page' ) );
			add_action( 'admin_post_cbio_replace_media', array( $this, 'handle' ) );
			add_filter( 'media_row_actions', array( $this, 'row_action' ), 10, 2 );
			add_filter( 'attachment_fields_to_edit', array( $this, 'field' ), 20, 2 );
			add_action( 'admin_notices', array( $this, 'notice' ) );
		}
	}

	private function version( $attachment_id ) {
		return (int) get_post_meta( (int) $attachment_id, '_cbio_media_version', true );
	}

	public function add_version( $url, $attachment_id ) {
		$version = $this->version( $attachment_id );
		if ( $version && is_string( $url ) && 0 !== strpos( $url, 'data:' ) && false === strpos( $url, 'cbip-prot=' ) ) {
			$url = add_query_arg( 'ver', $version, remove_query_arg( 'ver', $url ) );
		}
		return $url;
	}

	public function add_version_to_src( $image, $attachment_id ) {
		if ( is_array( $image ) && ! empty( $image[0] ) ) {
			$image[0] = $this->add_version( $image[0], $attachment_id );
		}
		return $image;
	}

	public function add_version_to_srcset( $sources, $size_array, $image_src, $image_meta, $attachment_id ) {
		if ( is_array( $sources ) && $this->version( $attachment_id ) ) {
			foreach ( $sources as $width => $source ) {
				$sources[ $width ]['url'] = $this->add_version( $source['url'], $attachment_id );
			}
		}
		return $sources;
	}

	private function page_url( $attachment_id ) {
		return add_query_arg( array( 'page' => self::PAGE, 'attachment_id' => (int) $attachment_id ), admin_url( 'upload.php' ) );
	}

	public function register_page() {
		add_submenu_page( 'upload.php', esc_html__( 'Replace image', 'coding-bunny-image-optimizer-lite' ), esc_html__( 'Replace image', 'coding-bunny-image-optimizer-lite' ), 'upload_files', self::PAGE, array( $this, 'render' ) );
		add_action( 'admin_head', array( $this, 'hide_menu' ) );
	}

	public function hide_menu() {
		remove_submenu_page( 'upload.php', self::PAGE );
	}

	public function row_action( $actions, $post ) {
		if ( $post && wp_attachment_is_image( $post->ID ) && current_user_can( 'edit_post', $post->ID ) ) {
			$actions['cbio_replace'] = '<a href="' . esc_url( $this->page_url( $post->ID ) ) . '">' . esc_html__( 'Replace image', 'coding-bunny-image-optimizer-lite' ) . '</a>';
		}
		return $actions;
	}

	public function field( $form_fields, $post ) {
		if ( $post && wp_attachment_is_image( $post->ID ) && current_user_can( 'edit_post', $post->ID ) && 'image/svg+xml' !== get_post_mime_type( $post ) ) {
			$form_fields['cbio_replace'] = array(
				'label' => __( 'Replace', 'coding-bunny-image-optimizer-lite' ),
				'input' => 'html',
				'html'  => '<a class="button button-small" href="' . esc_url( $this->page_url( $post->ID ) ) . '">' . esc_html__( 'Replace image', 'coding-bunny-image-optimizer-lite' ) . '</a>',
			);
		}
		return $form_fields;
	}

	public function notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['cbio_replaced'] ) ) {
			return;
		}
		$links = isset( $_GET['cbio_links'] ) ? absint( $_GET['cbio_links'] ) : 0;
		// phpcs:enable
		$message = __( 'Image replaced.', 'coding-bunny-image-optimizer-lite' );
		if ( $links > 0 ) {
			/* translators: %d: number of updated database rows. */
			$message .= ' ' . sprintf( _n( 'Links updated in %d item.', 'Links updated in %d items.', $links, 'coding-bunny-image-optimizer-lite' ), $links );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$skipped = isset( $_GET['cbio_skipped'] ) ? absint( $_GET['cbio_skipped'] ) : 0;
		if ( $skipped ) {
			/* translators: %d: number of database entries. */
			$message .= ' ' . sprintf( _n( '%d entry could not be updated automatically: check it manually.', '%d entries could not be updated automatically: check them manually.', $skipped, 'coding-bunny-image-optimizer-lite' ), $skipped );
		}
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', $skipped ? 'warning' : 'success', esc_html( $message ) );
	}

	public function render() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$attachment_id = isset( $_GET['attachment_id'] ) ? absint( $_GET['attachment_id'] ) : 0;
		if ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) || ! current_user_can( 'edit_post', $attachment_id ) ) {
			wp_die( esc_html__( 'You cannot replace this image.', 'coding-bunny-image-optimizer-lite' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$error = isset( $_GET['cbio_error'] ) ? sanitize_text_field( wp_unslash( $_GET['cbio_error'] ) ) : '';
		$file  = get_attached_file( $attachment_id );
		$meta  = wp_get_attachment_metadata( $attachment_id );
		?>
		<div class="wrap cbio-wrap">
			<?php cbio_render_admin_header(); ?>
			<div class="cbio-main cbio-replace">
				<h2><?php esc_html_e( 'Replace image', 'coding-bunny-image-optimizer-lite' ); ?></h2>
				<?php if ( $error ) : ?>
					<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
				<?php endif; ?>
				<div class="cbio-replace-current">
					<?php echo wp_get_attachment_image( $attachment_id, 'medium', false, array( 'class' => 'cbio-replace-thumb' ) ); ?>
					<div>
						<p class="cbio-file-name"><?php echo esc_html( wp_basename( (string) $file ) ); ?></p>
						<p class="cbio-file-path">
							<?php
							if ( ! empty( $meta['width'] ) ) {
								echo esc_html( $meta['width'] . ' × ' . $meta['height'] . ' px · ' );
							}
							echo esc_html( is_file( (string) $file ) ? size_format( filesize( $file ), 1 ) : '' );
							?>
						</p>
					</div>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
					<?php wp_nonce_field( 'cbio_replace_media_' . $attachment_id, 'cbio_replace_nonce' ); ?>
					<input type="hidden" name="action" value="cbio_replace_media" />
					<input type="hidden" name="attachment_id" value="<?php echo esc_attr( $attachment_id ); ?>" />
					<table class="cbio-form-table">
						<tr valign="top">
							<th scope="row"><label for="cbio-replace-file"><?php esc_html_e( 'New image', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
							<td>
								<input type="file" id="cbio-replace-file" name="cbio_replace_file" accept="image/jpeg,image/png,image/gif,image/webp,image/avif" required />
								<p class="cbio-notes"><?php esc_html_e( 'The new image takes the place of the current one: same ID, same title, alt text and categories. Thumbnails are generated again and your conversion settings are applied.', 'coding-bunny-image-optimizer-lite' ); ?></p>
							</td>
						</tr>
						<tr valign="top">
							<th scope="row"><?php esc_html_e( 'Links in your content', 'coding-bunny-image-optimizer-lite' ); ?></th>
							<td>
								<label class="cbio-toggle-label">
									<input type="checkbox" class="cbio-toggle" name="cbio_update_links" value="1" checked />
									<span class="cbio-slider"></span>
									<?php esc_html_e( 'If the file name or format changes, update the links in content, page builder layouts (Elementor, Beaver Builder, Divi, WPBakery, Bricks, Breakdance, Oxygen), widgets and settings.', 'coding-bunny-image-optimizer-lite' ); ?>
								</label>
							</td>
						</tr>
					</table>
					<div class="cbio-warning"><?php esc_html_e( 'The current file is deleted after the replacement. Make sure you have a backup if you might need it again.', 'coding-bunny-image-optimizer-lite' ); ?></div>
					<?php submit_button( esc_html__( 'Replace Image', 'coding-bunny-image-optimizer-lite' ) ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	private function fail( $attachment_id, $message ) {
		wp_safe_redirect( add_query_arg( 'cbio_error', rawurlencode( $message ), $this->page_url( $attachment_id ) ) );
		exit;
	}

	private function maybe_convert( $file ) {
		if ( '1' !== get_option( 'cbio_enable_conversion', '1' ) || 'server' !== get_option( 'cbio_convert_method', 'server' ) || ! function_exists( 'cbio_convert_images' ) ) {
			return $file;
		}
		$format = get_option( 'cbio_convert_format', 'webp' );
		$ext    = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
		if ( ! in_array( $format, array( 'webp', 'avif' ), true ) || $ext === $format || ! in_array( $ext, array( 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif' ), true ) ) {
			return $file;
		}
		$dir    = dirname( $file );
		$output = $dir . '/' . wp_unique_filename( $dir, pathinfo( $file, PATHINFO_FILENAME ) . '.' . $format );
		if ( cbio_convert_images( $file, $output, $format ) && is_file( $output ) && filesize( $output ) > 0 ) {
			wp_delete_file( $file );
			return $output;
		}
		return $file;
	}

	public function handle() {
		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
		check_admin_referer( 'cbio_replace_media_' . $attachment_id, 'cbio_replace_nonce' );
		if ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) || ! current_user_can( 'edit_post', $attachment_id ) || ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'You cannot replace this image.', 'coding-bunny-image-optimizer-lite' ), '', array( 'response' => 403 ) );
		}
		if ( empty( $_FILES['cbio_replace_file']['name'] ) || ! isset( $_FILES['cbio_replace_file']['tmp_name'] ) ) {
			$this->fail( $attachment_id, __( 'Choose an image to upload.', 'coding-bunny-image-optimizer-lite' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$mimes = array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'gif'          => 'image/gif',
			'webp'         => 'image/webp',
			'avif'         => 'image/avif',
		);
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by wp_handle_upload().
		$upload = wp_handle_upload( $_FILES['cbio_replace_file'], array( 'test_form' => false, 'mimes' => $mimes ) );
		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			$this->fail( $attachment_id, ! empty( $upload['error'] ) ? $upload['error'] : __( 'The upload failed.', 'coding-bunny-image-optimizer-lite' ) );
		}

		$old_file = get_attached_file( $attachment_id, true );
		$old_urls = cbio_media_get_urls( $attachment_id );
		$dir      = trailingslashit( dirname( $old_file ) );
		$base     = pathinfo( preg_replace( '/-scaled(?=\.[^.]+$)/', '', wp_basename( $old_file ) ), PATHINFO_FILENAME );
		$ext      = strtolower( pathinfo( $upload['file'], PATHINFO_EXTENSION ) );

		cbio_media_delete_size_files( $attachment_id, true );

		$target = $dir . $base . '.' . $ext;
		if ( is_file( $target ) ) {
			$target = $dir . wp_unique_filename( $dir, $base . '.' . $ext );
		}
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			WP_Filesystem();
		}
		if ( ! $wp_filesystem || ! $wp_filesystem->move( $upload['file'], $target, true ) ) {
			wp_delete_file( $upload['file'] );
			$this->fail( $attachment_id, __( 'The new file could not be moved to the uploads folder.', 'coding-bunny-image-optimizer-lite' ) );
		}

		$target = $this->maybe_convert( $target );
		$type   = wp_check_filetype( $target );
		update_attached_file( $attachment_id, $target );
		wp_update_post(
			array(
				'ID'             => $attachment_id,
				'post_mime_type' => $type['type'] ? $type['type'] : $upload['type'],
			)
		);
		delete_post_meta( $attachment_id, '_cbio_watermarked' );
		if ( in_array( strtolower( pathinfo( $target, PATHINFO_EXTENSION ) ), array( 'webp', 'avif' ), true ) ) {
			update_post_meta( $attachment_id, '_cbio_optimized', 'yes' );
		}
		$meta = wp_generate_attachment_metadata( $attachment_id, $target );
		if ( ! is_wp_error( $meta ) ) {
			wp_update_attachment_metadata( $attachment_id, $meta );
		}
		cbio_media_bump_version( $attachment_id );

		$links = 0;
		if ( ! empty( $_POST['cbio_update_links'] ) ) {
			$links = cbio_media_replace_urls_in_content( cbio_media_build_url_map( $old_urls, cbio_media_get_urls( $attachment_id ) ) );
		}

		do_action( 'cbio_media_replaced', $attachment_id, $old_file, $target );

		wp_safe_redirect(
			add_query_arg(
				array(
					'item'          => $attachment_id,
					'cbio_replaced' => 1,
					'cbio_links'    => $links,
					'cbio_skipped'  => ! empty( $_POST['cbio_update_links'] ) ? cbio_media_last_skipped() : 0,
				),
				admin_url( 'upload.php' )
			)
		);
		exit;
	}
}

new CBIO_Image_Replacer();
