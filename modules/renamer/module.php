<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once CBIO_PLUGIN_DIR . 'includes/media-tools.php';

class CBIO_Image_Renamer {

	const PAGE   = 'cbio-renamer';
	const OPTION = 'cbio_renamer_settings';

	public function __construct() {
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'rename_on_upload' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( $this, 'rename_on_upload' ) );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( $this, 'register_page' ) );
			add_action( 'admin_post_cbio_renamer_save', array( $this, 'save' ) );
			add_action( 'wp_ajax_cbio_rename_attachment', array( $this, 'ajax_rename' ) );
			add_filter( 'attachment_fields_to_edit', array( $this, 'field' ), 25, 2 );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
			add_filter( 'bulk_actions-upload', array( $this, 'bulk_action' ) );
			add_filter( 'handle_bulk_actions-upload', array( $this, 'handle_bulk' ), 10, 3 );
			add_action( 'admin_notices', array( $this, 'notice' ) );
			add_filter( 'removable_query_args', array( $this, 'removable_args' ) );
		}
	}

	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'on_upload'    => 0,
				'pattern'      => '{post_title}',
				'update_links' => 1,
			)
		);
	}

	private static function tokens( $attachment_id = 0, $original = '', $parent_id = 0 ) {
		$parent_title = $parent_id ? get_the_title( $parent_id ) : '';
		return array(
			'{title}'      => $attachment_id ? get_the_title( $attachment_id ) : '',
			'{post_title}' => $parent_title,
			'{site_title}' => get_bloginfo( 'name' ),
			'{original}'   => $original,
			'{date}'       => wp_date( 'Y-m-d' ),
		);
	}

	public static function build_name( $pattern, $tokens, $fallback ) {
		$name = strtr( (string) $pattern, $tokens );
		$name = sanitize_title( remove_accents( wp_strip_all_tags( $name ) ) );
		$name = trim( preg_replace( '/-+/', '-', $name ), '-' );
		if ( '' === $name || '' === str_replace( '-', '', $name ) ) {
			$name = sanitize_title( $fallback );
		}
		return substr( $name, 0, 120 );
	}

	public function rename_on_upload( $file ) {
		$settings = self::settings();
		if ( empty( $settings['on_upload'] ) || empty( $file['name'] ) || ! empty( $file['error'] ) ) {
			return $file;
		}
		$ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif', 'svg' ), true ) ) {
			return $file;
		}
		$original = pathinfo( $file['name'], PATHINFO_FILENAME );
		// phpcs:disable WordPress.Security.NonceVerification
		$parent = 0;
		if ( isset( $_REQUEST['post_id'] ) ) {
			$parent = absint( $_REQUEST['post_id'] );
		} elseif ( isset( $_REQUEST['post'] ) ) {
			$parent = absint( $_REQUEST['post'] );
		}
		// phpcs:enable
		if ( $parent && ! current_user_can( 'edit_post', $parent ) ) {
			$parent = 0;
		}
		$pattern = (string) $settings['pattern'];
		if ( ! $parent && false !== strpos( $pattern, '{post_title}' ) ) {
			$pattern = str_replace( '{post_title}', '{original}', $pattern );
		}
		$tokens       = self::tokens( 0, $original, $parent );
		$tokens['{title}'] = $original;
		$file['name'] = self::build_name( $pattern, $tokens, $original ) . '.' . $ext;
		return $file;
	}

	public static function rename( $attachment_id, $new_base, $update_links = true ) {
		$attachment_id = (int) $attachment_id;
		$file          = get_attached_file( $attachment_id, true );
		if ( ! $file || ! is_file( $file ) ) {
			return new WP_Error( 'cbio_missing', __( 'The file of this image is missing.', 'coding-bunny-image-optimizer-lite' ) );
		}
		$new_base = self::build_name( $new_base, array(), '' );
		if ( '' === $new_base ) {
			return new WP_Error( 'cbio_empty', __( 'Enter a valid file name.', 'coding-bunny-image-optimizer-lite' ) );
		}

		$dir      = trailingslashit( dirname( $file ) );
		$old_base = preg_replace( '/-scaled$/', '', pathinfo( $file, PATHINFO_FILENAME ) );
		if ( $old_base === $new_base ) {
			return array( 'name' => wp_basename( $file ), 'links' => 0 );
		}

		$candidate = wp_unique_filename( $dir, $new_base . '.' . pathinfo( $file, PATHINFO_EXTENSION ) );
		$new_base  = pathinfo( $candidate, PATHINFO_FILENAME );

		$old_urls = cbio_media_get_urls( $attachment_id );
		$moves    = array();
		foreach ( cbio_media_get_files( $attachment_id ) as $path ) {
			$basename = wp_basename( $path );
			if ( 0 !== strpos( $basename, $old_base ) || ! is_file( $path ) ) {
				continue;
			}
			$target = $dir . $new_base . substr( $basename, strlen( $old_base ) );
			if ( is_file( $target ) ) {
				return new WP_Error( 'cbio_exists', __( 'A file with this name already exists. Choose another name.', 'coding-bunny-image-optimizer-lite' ) );
			}
			$moves[ $path ] = $target;
		}

		$done = array();
		foreach ( $moves as $from => $to ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			if ( ! @rename( $from, $to ) ) {
				foreach ( $done as $moved_from => $moved_to ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
					@rename( $moved_to, $moved_from );
				}
				return new WP_Error( 'cbio_rename', __( 'The file could not be renamed. Check the permissions of the uploads folder.', 'coding-bunny-image-optimizer-lite' ) );
			}
			$done[ $from ] = $to;
		}

		$uploads = wp_get_upload_dir();
		$backup  = trailingslashit( $uploads['basedir'] ) . 'cbio_watermark_backups/';
		foreach ( array_keys( $moves ) as $from ) {
			$old_backup = $backup . wp_basename( $from );
			if ( is_file( $old_backup ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
				@rename( $old_backup, $backup . wp_basename( $moves[ $from ] ) );
			}
		}

		$meta     = wp_get_attachment_metadata( $attachment_id );
		$new_main = $moves[ $file ] ?? $file;
		update_attached_file( $attachment_id, $new_main );
		if ( is_array( $meta ) ) {
			$replace = static function ( $name ) use ( $old_base, $new_base ) {
				return 0 === strpos( $name, $old_base ) ? $new_base . substr( $name, strlen( $old_base ) ) : $name;
			};
			if ( ! empty( $meta['file'] ) ) {
				$meta['file'] = _wp_relative_upload_path( $new_main );
			}
			if ( ! empty( $meta['sizes'] ) ) {
				foreach ( $meta['sizes'] as $size_name => $size ) {
					if ( ! empty( $size['file'] ) ) {
						$meta['sizes'][ $size_name ]['file'] = $replace( $size['file'] );
					}
				}
			}
			if ( ! empty( $meta['original_image'] ) ) {
				$meta['original_image'] = $replace( $meta['original_image'] );
			}
			wp_update_attachment_metadata( $attachment_id, $meta );
		}
		clean_post_cache( $attachment_id );

		$links = 0;
		if ( $update_links ) {
			$links = cbio_media_replace_urls_in_content( cbio_media_build_url_map( $old_urls, cbio_media_get_urls( $attachment_id ) ) );
		}

		do_action( 'cbio_media_renamed', $attachment_id, $file, $new_main );

		return array( 'name' => wp_basename( $new_main ), 'links' => $links, 'skipped' => $update_links ? cbio_media_last_skipped() : 0 );
	}

	public function register_page() {
		add_submenu_page(
			'coding-bunny-image-optimizer',
			esc_html__( 'Image Optimizer', 'coding-bunny-image-optimizer-lite' ),
			esc_html__( 'File Names', 'coding-bunny-image-optimizer-lite' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	public function enqueue() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->base, array( 'upload', 'post' ), true ) && ! did_action( 'wp_enqueue_media' ) ) {
			return;
		}
		wp_enqueue_script( 'cbio-renamer', plugins_url( 'assets/cbio-renamer.js', __FILE__ ), array(), CBIO_VERSION, true );
		wp_localize_script(
			'cbio-renamer',
			'CBIO_RENAMER',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'i18n'    => array(
					'renaming' => __( 'Renaming…', 'coding-bunny-image-optimizer-lite' ),
					'error'    => __( 'The file could not be renamed.', 'coding-bunny-image-optimizer-lite' ),
				),
			)
		);
	}

	public function field( $form_fields, $post ) {
		if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $form_fields;
		}
		$file = get_attached_file( $post->ID, true );
		if ( ! $file ) {
			return $form_fields;
		}
		$base = preg_replace( '/-scaled$/', '', pathinfo( $file, PATHINFO_FILENAME ) );
		$ext  = pathinfo( $file, PATHINFO_EXTENSION );
		$id   = (int) $post->ID;
		$html = '<span class="cbio-rename-field" data-id="' . esc_attr( $id ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'cbio_rename_' . $id ) ) . '">'
			. '<input type="text" class="cbio-rename-input" value="' . esc_attr( $base ) . '" aria-label="' . esc_attr__( 'New file name', 'coding-bunny-image-optimizer-lite' ) . '" style="width:calc(100% - 90px)" />'
			. '<span class="cbio-rename-ext">.' . esc_html( $ext ) . '</span> '
			. '<button type="button" class="button button-small cbio-rename-button">' . esc_html__( 'Rename', 'coding-bunny-image-optimizer-lite' ) . '</button>'
			. '<span class="cbio-rename-status" aria-live="polite" style="display:block;margin-top:4px"></span></span>';
		$form_fields['cbio_rename'] = array(
			'label' => __( 'File name', 'coding-bunny-image-optimizer-lite' ),
			'input' => 'html',
			'html'  => $html,
			'helps' => __( 'Renames the file and its thumbnails. Links in your content are updated.', 'coding-bunny-image-optimizer-lite' ),
		);
		return $form_fields;
	}

	public function ajax_rename() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		check_ajax_referer( 'cbio_rename_' . $id, 'nonce' );
		if ( ! $id || 'attachment' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'coding-bunny-image-optimizer-lite' ) ), 403 );
		}
		$name   = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$result = self::rename( $id, $name, ! empty( self::settings()['update_links'] ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		/* translators: %s: new file name. */
		$message = sprintf( __( 'Renamed to %s.', 'coding-bunny-image-optimizer-lite' ), $result['name'] );
		if ( $result['links'] ) {
			/* translators: %d: number of updated items. */
			$message .= ' ' . sprintf( _n( 'Links updated in %d item.', 'Links updated in %d items.', $result['links'], 'coding-bunny-image-optimizer-lite' ), $result['links'] );
		}
		if ( ! empty( $result['skipped'] ) ) {
			/* translators: %d: number of database entries. */
			$message .= ' ' . sprintf( _n( '%d entry could not be updated automatically: check it manually.', '%d entries could not be updated automatically: check them manually.', $result['skipped'], 'coding-bunny-image-optimizer-lite' ), $result['skipped'] );
		}
		wp_send_json_success( array( 'message' => $message, 'name' => $result['name'], 'url' => wp_get_attachment_url( $id ) ) );
	}

	public function bulk_action( $actions ) {
		if ( current_user_can( 'upload_files' ) ) {
			$actions['cbio_rename'] = __( 'Rename files with the pattern', 'coding-bunny-image-optimizer-lite' );
		}
		return $actions;
	}

	public function handle_bulk( $redirect_to, $doaction, $post_ids ) {
		if ( 'cbio_rename' !== $doaction ) {
			return $redirect_to;
		}
		$settings = self::settings();
		$done     = 0;
		foreach ( array_slice( (array) $post_ids, 0, 200 ) as $id ) {
			$id = (int) $id;
			if ( ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$file     = get_attached_file( $id, true );
			$original = $file ? preg_replace( '/-scaled$/', '', pathinfo( $file, PATHINFO_FILENAME ) ) : '';
			$parent   = (int) wp_get_post_parent_id( $id );
			$pattern  = (string) $settings['pattern'];
			if ( ! $parent ) {
				$pattern = str_replace( '{post_title}', '{title}', $pattern );
			}
			$name   = self::build_name( $pattern, self::tokens( $id, $original, $parent ), $original );
			$result = self::rename( $id, $name, ! empty( $settings['update_links'] ) );
			if ( ! is_wp_error( $result ) ) {
				$done++;
			}
		}
		return add_query_arg( 'cbio_renamed', $done, remove_query_arg( 'cbio_renamed', $redirect_to ) );
	}

	public function notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['cbio_renamed'] ) ) {
			$count = absint( $_GET['cbio_renamed'] );
			/* translators: %d: number of files. */
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( sprintf( _n( '%d file renamed.', '%d files renamed.', $count, 'coding-bunny-image-optimizer-lite' ), $count ) ) );
		}
		// phpcs:enable
	}

	public function removable_args( $args ) {
		$args[] = 'cbio_renamed';
		return $args;
	}

	public function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'coding-bunny-image-optimizer-lite' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'cbio_renamer_save', 'cbio_renamer_nonce' );
		$pattern = isset( $_POST['pattern'] ) ? sanitize_text_field( wp_unslash( $_POST['pattern'] ) ) : '';
		update_option(
			self::OPTION,
			array(
				'on_upload'    => isset( $_POST['on_upload'] ) ? 1 : 0,
				'pattern'      => '' !== $pattern ? $pattern : '{post_title}',
				'update_links' => isset( $_POST['update_links'] ) ? 1 : 0,
			)
		);
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = self::settings();
		$example  = self::build_name( $settings['pattern'], array( '{title}' => 'Red Sneakers', '{post_title}' => 'Spring Collection 2026', '{site_title}' => get_bloginfo( 'name' ), '{original}' => 'IMG_4821', '{date}' => wp_date( 'Y-m-d' ) ), 'img-4821' );
		?>
		<div class="wrap cbio-wrap cbio-dashboard">
			<?php cbio_render_admin_header(); ?>
			<div class="cbio-ic-wrap">
				<?php cbio_render_sidebar( 'renamer' ); ?>
				<div class="cbio-ic-content">
					<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
					<?php if ( isset( $_GET['updated'] ) ) : ?>
						<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'coding-bunny-image-optimizer-lite' ); ?></p></div>
					<?php endif; ?>
					<div class="cbio-info">
						<?php esc_html_e( 'Descriptive file names such as "red-sneakers-spring-collection.webp" help search engines understand your images. Rename files automatically when they are uploaded, one by one from the image details, or in bulk from the list view of the Media Library.', 'coding-bunny-image-optimizer-lite' ); ?>
					</div>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'cbio_renamer_save', 'cbio_renamer_nonce' ); ?>
						<input type="hidden" name="action" value="cbio_renamer_save" />
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><label for="cbio-renamer-upload"><?php esc_html_e( 'Rename on upload', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" id="cbio-renamer-upload" name="on_upload" value="1" <?php checked( ! empty( $settings['on_upload'] ) ); ?> />
										<span class="cbio-slider"></span>
										<?php esc_html_e( 'Give new images a file name based on the pattern below.', 'coding-bunny-image-optimizer-lite' ); ?>
									</label>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><label for="cbio-renamer-pattern"><?php esc_html_e( 'File name pattern', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<input type="text" class="regular-text" id="cbio-renamer-pattern" name="pattern" value="<?php echo esc_attr( $settings['pattern'] ); ?>" />
									<p class="cbio-notes">
										<?php esc_html_e( 'Available tags: {post_title} (post or product the image is uploaded to), {title} (image title), {original} (original file name), {site_title}, {date}. Without a post, {post_title} uses the original name.', 'coding-bunny-image-optimizer-lite' ); ?>
									</p>
									<p class="cbio-notes">
										<?php
										/* translators: %s: example file name. */
										printf( esc_html__( 'Example: %s', 'coding-bunny-image-optimizer-lite' ), '<code>' . esc_html( $example ) . '.webp</code>' );
										?>
									</p>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><label for="cbio-renamer-links"><?php esc_html_e( 'Update links', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" id="cbio-renamer-links" name="update_links" value="1" <?php checked( ! empty( $settings['update_links'] ) ); ?> />
										<span class="cbio-slider"></span>
										<?php esc_html_e( 'When an existing image is renamed, update its links in content, page builder layouts, widgets and settings.', 'coding-bunny-image-optimizer-lite' ); ?>
									</label>
								</td>
							</tr>
						</table>
						<div class="cbio-warning">
							<p><strong><?php esc_html_e( 'What is updated automatically', 'coding-bunny-image-optimizer-lite' ); ?></strong><br />
							<?php esc_html_e( 'Block editor and classic editor content, Elementor, Beaver Builder, Divi, WPBakery, Bricks, Breakdance and Oxygen layouts, widgets, Customizer settings, custom fields and category images. Elementor, Beaver Builder and Divi caches are cleared.', 'coding-bunny-image-optimizer-lite' ); ?></p>
							<p><strong><?php esc_html_e( 'What you need to check yourself', 'coding-bunny-image-optimizer-lite' ); ?></strong><br />
							<?php esc_html_e( 'Addresses written in theme or plugin files and CSS files; plugins that keep their data in their own database tables, such as some sliders and form builders; your page cache and CDN, which must be cleared; links from other websites, newsletters and social networks. Entries that cannot be updated safely are skipped and reported.', 'coding-bunny-image-optimizer-lite' ); ?></p>
						</div>
						<?php submit_button( esc_html__( 'Save Settings', 'coding-bunny-image-optimizer-lite' ) ); ?>
					</form>
				</div>
			</div>
		</div>
		<?php
	}
}

new CBIO_Image_Renamer();
