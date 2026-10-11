<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once CBIO_PLUGIN_DIR . 'includes/media-tools.php';

class CBIO_Thumbnail_Regenerator {

	const PAGE = 'cbio-regenerate';

	public function __construct() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_ajax_cbio_regen_ids', array( $this, 'ajax_ids' ) );
		add_action( 'wp_ajax_cbio_regen_batch', array( $this, 'ajax_batch' ) );
		add_action( 'wp_ajax_cbio_regen_count', array( $this, 'ajax_count' ) );
		add_filter( 'bulk_actions-upload', array( $this, 'bulk_action' ) );
		add_filter( 'handle_bulk_actions-upload', array( $this, 'handle_bulk' ), 10, 3 );
		add_filter( 'media_row_actions', array( $this, 'row_action' ), 10, 2 );
		add_action( 'admin_post_cbio_regen_single', array( $this, 'handle_single' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_filter( 'removable_query_args', array( $this, 'removable_args' ) );
	}

	public function register_page() {
		add_submenu_page(
			'coding-bunny-image-optimizer',
			esc_html__( 'Image Optimizer', 'coding-bunny-image-optimizer-lite' ),
			esc_html__( 'Thumbnails', 'coding-bunny-image-optimizer-lite' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	public function enqueue() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['page'] ) || self::PAGE !== $_GET['page'] ) {
			return;
		}
		wp_enqueue_script( 'cbio-regenerator', plugins_url( 'assets/cbio-regenerator.js', __FILE__ ), array(), CBIO_VERSION, true );
		wp_localize_script(
			'cbio-regenerator',
			'CBIO_REGEN',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cbio_regen' ),
				'i18n'    => array(
					/* translators: 1: processed images, 2: total images. */
					'progress' => __( '%1$d of %2$d images processed', 'coding-bunny-image-optimizer-lite' ),
					/* translators: 1: regenerated images, 2: images with errors. */
					'done'     => __( 'Done: %1$d images regenerated, %2$d errors.', 'coding-bunny-image-optimizer-lite' ),
					'none'     => __( 'There are no images to process.', 'coding-bunny-image-optimizer-lite' ),
					'noMissing' => __( 'No thumbnails are missing.', 'coding-bunny-image-optimizer-lite' ),
					'counting' => __( 'Checking your images…', 'coding-bunny-image-optimizer-lite' ),
					'running'  => __( 'Regenerating thumbnails. Keep this page open until the process is complete.', 'coding-bunny-image-optimizer-lite' ),
					/* translators: 1: number of images with errors. */
					'doneErrors' => __( 'Completed with errors: %1$d images could not be processed. See the list below.', 'coding-bunny-image-optimizer-lite' ),
					'error'    => __( 'The request failed. Reload the page and try again.', 'coding-bunny-image-optimizer-lite' ),
					'confirm'  => __( 'Regenerate the thumbnails of all images? Existing thumbnails will be replaced.', 'coding-bunny-image-optimizer-lite' ),
				),
			)
		);
	}

	private static function active_sizes() {
		$sizes = wp_get_registered_image_subsizes();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
		$sizes = apply_filters( 'intermediate_image_sizes_advanced', $sizes, array(), 0 );
		return is_array( $sizes ) ? $sizes : array();
	}

	public static function regenerate( $attachment_id, $mode = 'missing', $cleanup = false ) {
		$attachment_id = (int) $attachment_id;
		if ( ! wp_attachment_is_image( $attachment_id ) || 'image/svg+xml' === get_post_mime_type( $attachment_id ) ) {
			return new WP_Error( 'cbio_not_image', __( 'Not an image.', 'coding-bunny-image-optimizer-lite' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';

		if ( 'all' === $mode ) {
			cbio_media_delete_size_files( $attachment_id, false );
			$meta = wp_get_attachment_metadata( $attachment_id );
			if ( is_array( $meta ) ) {
				$meta['sizes'] = array();
				wp_update_attachment_metadata( $attachment_id, $meta );
			}
			$result = cbio_media_regenerate_metadata( $attachment_id );
		} else {
			self::forget_missing_files( $attachment_id );
			add_filter( 'cbio_watermark_should_apply', '__return_false', 99 );
			$result = wp_update_image_subsizes( $attachment_id );
			remove_filter( 'cbio_watermark_should_apply', '__return_false', 99 );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( $cleanup ) {
			$meta   = wp_get_attachment_metadata( $attachment_id );
			$active = array_keys( self::active_sizes() );
			$file   = get_attached_file( $attachment_id, true );
			if ( is_array( $meta ) && ! empty( $meta['sizes'] ) && $file ) {
				$dir = trailingslashit( dirname( $file ) );
				foreach ( $meta['sizes'] as $name => $size ) {
					if ( in_array( $name, $active, true ) || empty( $size['file'] ) ) {
						continue;
					}
					$in_use = false;
					foreach ( $meta['sizes'] as $other_name => $other ) {
						if ( $other_name !== $name && in_array( $other_name, $active, true ) && ( $other['file'] ?? '' ) === $size['file'] ) {
							$in_use = true;
						}
					}
					if ( ! $in_use ) {
						wp_delete_file( $dir . wp_basename( $size['file'] ) );
					}
					unset( $meta['sizes'][ $name ] );
				}
				wp_update_attachment_metadata( $attachment_id, $meta );
			}
		}

		cbio_media_bump_version( $attachment_id );
		return true;
	}

	private static function forget_missing_files( $attachment_id ) {
		$meta = wp_get_attachment_metadata( $attachment_id );
		$file = get_attached_file( $attachment_id, true );
		if ( ! is_array( $meta ) || empty( $meta['sizes'] ) || ! $file ) {
			return 0;
		}
		$dir     = trailingslashit( dirname( $file ) );
		$removed = 0;
		foreach ( $meta['sizes'] as $name => $size ) {
			if ( empty( $size['file'] ) || ! is_file( $dir . wp_basename( $size['file'] ) ) ) {
				unset( $meta['sizes'][ $name ] );
				$removed++;
			}
		}
		if ( $removed ) {
			wp_update_attachment_metadata( $attachment_id, $meta );
		}
		return $removed;
	}

	private static function count_missing( $attachment_id ) {
		$meta = wp_get_attachment_metadata( $attachment_id );
		$file = get_attached_file( $attachment_id, true );
		if ( ! $file || ! is_file( $file ) ) {
			return 0;
		}
		$missing = 0;
		if ( is_array( $meta ) && ! empty( $meta['sizes'] ) ) {
			$dir = trailingslashit( dirname( $file ) );
			foreach ( $meta['sizes'] as $size ) {
				if ( empty( $size['file'] ) || ! is_file( $dir . wp_basename( $size['file'] ) ) ) {
					$missing++;
				}
			}
		}
		if ( function_exists( 'wp_get_missing_image_subsizes' ) ) {
			$missing += count( wp_get_missing_image_subsizes( $attachment_id ) );
		}
		return $missing;
	}

	private static function image_ids() {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => array( 'inherit', 'private' ),
					'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'orderby'        => 'ID',
					'order'          => 'DESC',
					'no_found_rows'  => true,
				)
			)
		);
	}

	public function ajax_count() {
		check_ajax_referer( 'cbio_regen', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'coding-bunny-image-optimizer-lite' ) ), 403 );
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$ids         = self::image_ids();
		$missing_ids = array();
		$thumbs      = 0;
		foreach ( $ids as $id ) {
			$count = self::count_missing( $id );
			if ( $count > 0 ) {
				$missing_ids[] = $id;
				$thumbs       += $count;
			}
		}
		wp_send_json_success(
			array(
				'ids'        => $ids,
				'missingIds' => $missing_ids,
				'thumbs'     => $thumbs,
			)
		);
	}

	public function ajax_ids() {
		check_ajax_referer( 'cbio_regen', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'coding-bunny-image-optimizer-lite' ) ), 403 );
		}
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => array( 'inherit', 'private' ),
				'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		wp_send_json_success( array( 'ids' => array_map( 'intval', $ids ) ) );
	}

	public function ajax_batch() {
		check_ajax_referer( 'cbio_regen', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'coding-bunny-image-optimizer-lite' ) ), 403 );
		}
		$ids     = isset( $_POST['ids'] ) ? array_slice( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) ), 0, 20 ) : array();
		$mode    = ( isset( $_POST['mode'] ) && 'all' === $_POST['mode'] ) ? 'all' : 'missing';
		$cleanup = ! empty( $_POST['cleanup'] ) && 'false' !== $_POST['cleanup'];
		$done    = 0;
		$errors  = array();
		foreach ( $ids as $id ) {
			$result = self::regenerate( $id, $mode, $cleanup );
			if ( is_wp_error( $result ) ) {
				$errors[] = array(
					'id'      => $id,
					'title'   => get_the_title( $id ),
					'message' => $result->get_error_message(),
				);
			} else {
				$done++;
			}
		}
		wp_send_json_success( array( 'done' => $done, 'errors' => $errors ) );
	}

	public function bulk_action( $actions ) {
		if ( current_user_can( 'manage_options' ) ) {
			$actions['cbio_regenerate'] = __( 'Regenerate thumbnails', 'coding-bunny-image-optimizer-lite' );
		}
		return $actions;
	}

	public function handle_bulk( $redirect_to, $doaction, $post_ids ) {
		if ( 'cbio_regenerate' !== $doaction ) {
			return $redirect_to;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return $redirect_to;
		}
		$done = 0;
		foreach ( array_slice( (array) $post_ids, 0, 200 ) as $id ) {
			if ( true === self::regenerate( (int) $id, 'all' ) ) {
				$done++;
			}
		}
		return add_query_arg( 'cbio_regenerated', $done, remove_query_arg( 'cbio_regenerated', $redirect_to ) );
	}

	public function row_action( $actions, $post ) {
		if ( $post && wp_attachment_is_image( $post->ID ) && current_user_can( 'manage_options' ) && 'image/svg+xml' !== get_post_mime_type( $post ) ) {
			$url                       = wp_nonce_url( add_query_arg( array( 'action' => 'cbio_regen_single', 'attachment_id' => $post->ID ), admin_url( 'admin-post.php' ) ), 'cbio_regen_single_' . $post->ID );
			$actions['cbio_regenerate'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Regenerate thumbnails', 'coding-bunny-image-optimizer-lite' ) . '</a>';
		}
		return $actions;
	}

	public function handle_single() {
		$id = isset( $_GET['attachment_id'] ) ? absint( $_GET['attachment_id'] ) : 0;
		check_admin_referer( 'cbio_regen_single_' . $id );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'coding-bunny-image-optimizer-lite' ), '', array( 'response' => 403 ) );
		}
		$done = true === self::regenerate( $id, 'all' ) ? 1 : 0;
		wp_safe_redirect( add_query_arg( array( 'mode' => 'list', 'cbio_regenerated' => $done ), admin_url( 'upload.php' ) ) );
		exit;
	}

	public function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['cbio_regenerated'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$count = absint( $_GET['cbio_regenerated'] );
		/* translators: %d: number of images. */
		$message = sprintf( _n( 'Thumbnails regenerated for %d image.', 'Thumbnails regenerated for %d images.', $count, 'coding-bunny-image-optimizer-lite' ), $count );
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', $count ? 'success' : 'warning', esc_html( $message ) );
	}

	public function removable_args( $args ) {
		$args[] = 'cbio_regenerated';
		return $args;
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$counts = wp_count_attachments( 'image' );
		$total  = 0;
		foreach ( (array) $counts as $mime => $count ) {
			if ( 0 === strpos( (string) $mime, 'image/' ) && 'image/svg+xml' !== $mime ) {
				$total += (int) $count;
			}
		}
		$registered = wp_get_registered_image_subsizes();
		$active     = self::active_sizes();
		?>
		<div class="wrap cbio-wrap cbio-dashboard">
			<?php cbio_render_admin_header(); ?>
			<div class="cbio-ic-wrap">
				<?php cbio_render_sidebar( 'regenerator' ); ?>
				<div class="cbio-ic-content">
					<div class="cbio-info">
						<?php esc_html_e( 'Create the thumbnails of your images again, for example after changing theme or the image sizes in the Optimizer settings. Watermarks are not applied twice.', 'coding-bunny-image-optimizer-lite' ); ?>
					</div>
					<div class="cbio-stats">
						<div class="cbio-stat"><span class="cbio-stat-value"><?php echo esc_html( number_format_i18n( $total ) ); ?></span><span class="cbio-stat-label"><?php esc_html_e( 'Images', 'coding-bunny-image-optimizer-lite' ); ?></span></div>
						<div class="cbio-stat"><span class="cbio-stat-value"><?php echo esc_html( number_format_i18n( count( $active ) ) ); ?></span><span class="cbio-stat-label"><?php esc_html_e( 'Thumbnail sizes generated', 'coding-bunny-image-optimizer-lite' ); ?></span></div>
						<div class="cbio-stat cbio-stat--warning"><span class="cbio-stat-value" id="cbio-regen-missing-images">…</span><span class="cbio-stat-label"><?php esc_html_e( 'Images with missing thumbnails', 'coding-bunny-image-optimizer-lite' ); ?></span></div>
						<div class="cbio-stat cbio-stat--warning"><span class="cbio-stat-value" id="cbio-regen-missing-thumbs">…</span><span class="cbio-stat-label"><?php esc_html_e( 'Thumbnails to generate', 'coding-bunny-image-optimizer-lite' ); ?></span></div>
					</div>
					<div class="cbio-table-wrap">
						<table class="cbio-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Size', 'coding-bunny-image-optimizer-lite' ); ?></th>
									<th><?php esc_html_e( 'Dimensions', 'coding-bunny-image-optimizer-lite' ); ?></th>
									<th><?php esc_html_e( 'Crop', 'coding-bunny-image-optimizer-lite' ); ?></th>
									<th><?php esc_html_e( 'Status', 'coding-bunny-image-optimizer-lite' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $registered as $name => $size ) : ?>
									<tr>
										<td><span class="cbio-file-name"><?php echo esc_html( $name ); ?></span></td>
										<td><?php echo esc_html( ( $size['width'] ? $size['width'] : '∞' ) . ' × ' . ( $size['height'] ? $size['height'] : '∞' ) ); ?></td>
										<td><?php echo ! empty( $size['crop'] ) ? esc_html__( 'Yes', 'coding-bunny-image-optimizer-lite' ) : esc_html__( 'No', 'coding-bunny-image-optimizer-lite' ); ?></td>
										<td>
											<?php if ( isset( $active[ $name ] ) ) : ?>
												<span class="cbio-badge cbio-badge--success"><?php esc_html_e( 'Generated', 'coding-bunny-image-optimizer-lite' ); ?></span>
											<?php else : ?>
												<span class="cbio-badge cbio-badge--muted"><?php esc_html_e( 'Disabled', 'coding-bunny-image-optimizer-lite' ); ?></span>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<form id="cbio-regen-form" class="cbio-regen-form">
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><?php esc_html_e( 'What to regenerate', 'coding-bunny-image-optimizer-lite' ); ?></th>
								<td>
									<div class="cbio-radio-button-wrapper">
										<input type="radio" id="cbio-regen-missing" name="mode" value="missing" checked />
										<label for="cbio-regen-missing" class="cbio-radio-label"><?php esc_html_e( 'Missing only', 'coding-bunny-image-optimizer-lite' ); ?></label>
									</div>
									<div class="cbio-radio-button-wrapper">
										<input type="radio" id="cbio-regen-all" name="mode" value="all" />
										<label for="cbio-regen-all" class="cbio-radio-label"><?php esc_html_e( 'All thumbnails', 'coding-bunny-image-optimizer-lite' ); ?></label>
									</div>
									<p class="cbio-notes"><?php esc_html_e( '"Missing only" creates just the thumbnails that do not exist yet and is much faster. "All thumbnails" replaces the existing ones too.', 'coding-bunny-image-optimizer-lite' ); ?></p>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><?php esc_html_e( 'Unused sizes', 'coding-bunny-image-optimizer-lite' ); ?></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" name="cleanup" value="1" />
										<span class="cbio-slider"></span>
										<?php esc_html_e( 'Delete the thumbnails of sizes that are no longer registered or are disabled, to free up disk space.', 'coding-bunny-image-optimizer-lite' ); ?>
									</label>
								</td>
							</tr>
						</table>
						<p>
							<button type="submit" class="button button-primary" id="cbio-regen-start">
								<span class="dashicons dashicons-update" aria-hidden="true"></span>
								<?php esc_html_e( 'Regenerate Thumbnails', 'coding-bunny-image-optimizer-lite' ); ?>
							</button>
						</p>
						<div id="cbio-regen-message" class="cbio-regen-message" role="status" aria-live="polite" hidden></div>
						<div id="cbio-regen-progress" class="cbio-progress">
							<div class="cbio-progress-track"><div id="cbio-regen-bar" class="cbio-progress-bar" style="width:0"></div></div>
							<p id="cbio-regen-text" class="cbio-progress-text"></p>
						</div>
						<ul id="cbio-regen-errors" class="cbio-regen-errors"></ul>
					</form>
					<p class="cbio-notes"><?php esc_html_e( 'You can also regenerate single images from the Media Library: "Regenerate thumbnails" row action or bulk action in the list view.', 'coding-bunny-image-optimizer-lite' ); ?></p>
				</div>
			</div>
		</div>
		<?php
	}
}

new CBIO_Thumbnail_Regenerator();
