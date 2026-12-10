<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once CBIO_PLUGIN_DIR . 'includes/media-tools.php';

class CBIO_Auto_Featured_Image {

	const PAGE   = 'cbio-featured';
	const OPTION = 'cbio_featured_settings';

	public function __construct() {
		add_action( 'save_post', array( $this, 'on_save' ), 20, 2 );
		if ( is_admin() ) {
			add_action( 'admin_menu', array( $this, 'register_page' ) );
			add_action( 'admin_post_cbio_featured_save', array( $this, 'save' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
			add_action( 'wp_ajax_cbio_featured_ids', array( $this, 'ajax_ids' ) );
			add_action( 'wp_ajax_cbio_featured_batch', array( $this, 'ajax_batch' ) );
			add_action( 'admin_init', array( $this, 'register_bulk_actions' ) );
			add_action( 'admin_notices', array( $this, 'notice' ) );
			add_filter( 'removable_query_args', array( $this, 'removable_args' ) );
		}
	}

	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'on_save'    => 1,
				'post_types' => array( 'post' ),
				'content'    => 1,
				'attached'   => 1,
				'external'   => 0,
				'youtube'    => 0,
				'fallback'   => 0,
			)
		);
	}

	public static function post_types() {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name && post_type_supports( $type->name, 'thumbnail' ) ) {
				$types[ $type->name ] = $type->labels->name;
			}
		}
		return $types;
	}

	private static function sideload( $url, $post_id, $name = '' ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			return 0;
		}
		$mime = wp_get_image_mime( $tmp );
		$exts = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/avif' => 'avif' );
		if ( ! $mime || ! isset( $exts[ $mime ] ) ) {
			wp_delete_file( $tmp );
			return 0;
		}
		$name = '' !== $name ? $name : pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_FILENAME );
		$name = sanitize_file_name( ( '' !== $name ? $name : 'featured-image' ) . '.' . $exts[ $mime ] );
		$hash = (string) hash_file( 'sha256', $tmp );
		$id   = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $tmp ), $post_id );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return class_exists( 'CBIO_Duplicate_Check' ) ? (int) CBIO_Duplicate_Check::find( $hash ) : 0;
		}
		return (int) $id;
	}

	public static function find_image( $post ) {
		$settings = self::settings();
		$content  = (string) $post->post_content;
		$external = '';

		if ( ! empty( $settings['content'] ) && preg_match_all( '/<img\b[^>]*>/i', $content, $tags ) ) {
			foreach ( $tags[0] as $tag ) {
				if ( preg_match( '/wp-image-(\d+)/', $tag, $m ) && wp_attachment_is_image( (int) $m[1] ) ) {
					return array( (int) $m[1], 'content' );
				}
				if ( preg_match( '/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $tag, $m ) ) {
					$id = cbio_media_url_to_attachment_id( $m[1] );
					if ( $id && wp_attachment_is_image( $id ) ) {
						return array( $id, 'content' );
					}
					if ( '' === $external && preg_match( '#^(https?:)?//#i', $m[1] ) ) {
						$external = html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
					}
				}
			}
		}

		if ( ! empty( $settings['content'] ) && preg_match( '/"id"\s*:\s*(\d+)/', $content, $m ) && wp_attachment_is_image( (int) $m[1] ) && false !== strpos( $content, 'wp:image' ) ) {
			return array( (int) $m[1], 'content' );
		}

		if ( ! empty( $settings['attached'] ) ) {
			$children = get_children(
				array(
					'post_parent'    => $post->ID,
					'post_type'      => 'attachment',
					'post_mime_type' => 'image',
					'numberposts'    => 1,
					'orderby'        => 'menu_order ID',
					'order'          => 'ASC',
				)
			);
			if ( $children ) {
				return array( (int) key( $children ), 'attached' );
			}
		}

		if ( ! empty( $settings['youtube'] ) && preg_match( '#(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})#', $content, $m ) ) {
			foreach ( array( 'maxresdefault', 'hqdefault' ) as $variant ) {
				$id = self::sideload( 'https://img.youtube.com/vi/' . $m[1] . '/' . $variant . '.jpg', $post->ID, sanitize_title( get_the_title( $post ) ) );
				if ( $id ) {
					return array( $id, 'youtube' );
				}
			}
		}

		if ( ! empty( $settings['external'] ) && '' !== $external ) {
			$url = 0 === strpos( $external, '//' ) ? 'https:' . $external : $external;
			$id  = self::sideload( $url, $post->ID );
			if ( $id ) {
				return array( $id, 'external' );
			}
		}

		if ( ! empty( $settings['fallback'] ) && wp_attachment_is_image( (int) $settings['fallback'] ) ) {
			return array( (int) $settings['fallback'], 'fallback' );
		}

		return array( 0, '' );
	}

	public static function assign( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || has_post_thumbnail( $post ) ) {
			return array( 0, 'exists' );
		}
		list( $image_id, $source ) = self::find_image( $post );
		if ( $image_id ) {
			set_post_thumbnail( $post, $image_id );
		}
		return array( $image_id, $source );
	}

	public function on_save( $post_id, $post ) {
		$settings = self::settings();
		if ( empty( $settings['on_save'] ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, (array) $settings['post_types'], true ) || ! in_array( $post->post_status, array( 'publish', 'future', 'private' ), true ) ) {
			return;
		}
		if ( has_post_thumbnail( $post ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		remove_action( 'save_post', array( $this, 'on_save' ), 20 );
		self::assign( $post_id );
		add_action( 'save_post', array( $this, 'on_save' ), 20, 2 );
	}

	public function register_bulk_actions() {
		foreach ( (array) self::settings()['post_types'] as $type ) {
			add_filter( 'bulk_actions-edit-' . $type, array( $this, 'bulk_action' ) );
			add_filter( 'handle_bulk_actions-edit-' . $type, array( $this, 'handle_bulk' ), 10, 3 );
		}
	}

	public function bulk_action( $actions ) {
		$actions['cbio_featured'] = __( 'Generate featured image', 'coding-bunny-image-optimizer-lite' );
		return $actions;
	}

	public function handle_bulk( $redirect_to, $doaction, $post_ids ) {
		if ( 'cbio_featured' !== $doaction ) {
			return $redirect_to;
		}
		$done = 0;
		foreach ( array_slice( (array) $post_ids, 0, 100 ) as $post_id ) {
			if ( current_user_can( 'edit_post', $post_id ) ) {
				list( $image_id ) = self::assign( (int) $post_id );
				if ( $image_id ) {
					$done++;
				}
			}
		}
		return add_query_arg( 'cbio_featured_done', $done, remove_query_arg( 'cbio_featured_done', $redirect_to ) );
	}

	public function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['cbio_featured_done'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$count = absint( $_GET['cbio_featured_done'] );
		/* translators: %d: number of posts. */
		$message = sprintf( _n( 'Featured image assigned to %d item.', 'Featured image assigned to %d items.', $count, 'coding-bunny-image-optimizer-lite' ), $count );
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', $count ? 'success' : 'warning', esc_html( $message ) );
	}

	public function removable_args( $args ) {
		$args[] = 'cbio_featured_done';
		return $args;
	}

	private static function missing_ids() {
		global $wpdb;
		$types = array_values( array_intersect( array_keys( self::post_types() ), (array) self::settings()['post_types'] ) );
		if ( empty( $types ) ) {
			return array();
		}
		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_thumbnail_id'
				WHERE p.post_type IN ($placeholders) AND p.post_status IN ('publish','future','private')
				AND ( pm.meta_value IS NULL OR pm.meta_value = '' OR pm.meta_value = '0' )
				ORDER BY p.ID DESC",
				$types
			)
		);
		// phpcs:enable
		return array_map( 'intval', (array) $ids );
	}

	public function enqueue() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['page'] ) || self::PAGE !== $_GET['page'] ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'cbio-featured', plugins_url( 'assets/cbio-featured.js', __FILE__ ), array(), CBIO_VERSION, true );
		wp_localize_script(
			'cbio-featured',
			'CBIO_FEATURED',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cbio_featured' ),
				'i18n'    => array(
					/* translators: 1: processed items, 2: total items. */
					'progress' => __( '%1$s of %2$s processed', 'coding-bunny-image-optimizer-lite' ),
					/* translators: 1: items with a new featured image, 2: items without a suitable image. */
					'done'     => __( 'Done: %1$d featured images assigned, %2$d items without a suitable image.', 'coding-bunny-image-optimizer-lite' ),
					'none'     => __( 'Every item already has a featured image.', 'coding-bunny-image-optimizer-lite' ),
					'running'  => __( 'Assigning featured images. Keep this page open until the process is complete.', 'coding-bunny-image-optimizer-lite' ),
					'error'    => __( 'The request failed. Reload the page and try again.', 'coding-bunny-image-optimizer-lite' ),
					'notFound' => __( 'No suitable image found', 'coding-bunny-image-optimizer-lite' ),
					'choose'   => __( 'Choose the default image', 'coding-bunny-image-optimizer-lite' ),
					'use'      => __( 'Use this image', 'coding-bunny-image-optimizer-lite' ),
				),
			)
		);
	}

	private function verify() {
		check_ajax_referer( 'cbio_featured', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'coding-bunny-image-optimizer-lite' ) ), 403 );
		}
	}

	public function ajax_ids() {
		$this->verify();
		wp_send_json_success( array( 'ids' => self::missing_ids() ) );
	}

	public function ajax_batch() {
		$this->verify();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify().
		$ids     = isset( $_POST['ids'] ) ? array_slice( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) ), 0, 10 ) : array();
		$results = array();
		$sources = array(
			'content'  => __( 'first image in the content', 'coding-bunny-image-optimizer-lite' ),
			'attached' => __( 'image attached to the post', 'coding-bunny-image-optimizer-lite' ),
			'youtube'  => __( 'YouTube video thumbnail', 'coding-bunny-image-optimizer-lite' ),
			'external' => __( 'imported external image', 'coding-bunny-image-optimizer-lite' ),
			'fallback' => __( 'default image', 'coding-bunny-image-optimizer-lite' ),
		);
		foreach ( $ids as $id ) {
			list( $image_id, $source ) = self::assign( $id );
			$results[] = array(
				'id'     => $id,
				'title'  => get_the_title( $id ),
				'edit'   => get_edit_post_link( $id, 'raw' ),
				'image'  => $image_id ? (string) wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '',
				'source' => $sources[ $source ] ?? '',
				'ok'     => (bool) $image_id,
			);
		}
		wp_send_json_success( array( 'results' => $results ) );
	}

	public function register_page() {
		add_submenu_page(
			'coding-bunny-image-optimizer',
			esc_html__( 'Image Optimizer', 'coding-bunny-image-optimizer-lite' ),
			esc_html__( 'Featured Images', 'coding-bunny-image-optimizer-lite' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	public function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'coding-bunny-image-optimizer-lite' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'cbio_featured_save', 'cbio_featured_nonce' );
		$types = isset( $_POST['post_types'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['post_types'] ) ) : array();
		update_option(
			self::OPTION,
			array(
				'on_save'    => isset( $_POST['on_save'] ) ? 1 : 0,
				'post_types' => array_values( array_intersect( array_keys( self::post_types() ), $types ) ),
				'content'    => isset( $_POST['content'] ) ? 1 : 0,
				'attached'   => isset( $_POST['attached'] ) ? 1 : 0,
				'external'   => isset( $_POST['external'] ) ? 1 : 0,
				'youtube'    => isset( $_POST['youtube'] ) ? 1 : 0,
				'fallback'   => isset( $_POST['fallback'] ) ? absint( $_POST['fallback'] ) : 0,
			)
		);
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private function toggle( $name, $label, $checked ) {
		?>
		<label class="cbio-toggle-label">
			<input type="checkbox" class="cbio-toggle" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $checked ); ?> />
			<span class="cbio-slider"></span>
			<?php echo esc_html( $label ); ?>
		</label>
		<?php
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = self::settings();
		$missing  = count( self::missing_ids() );
		$fallback = (int) $settings['fallback'];
		?>
		<div class="wrap cbio-wrap cbio-dashboard">
			<?php cbio_render_admin_header(); ?>
			<div class="cbio-ic-wrap">
				<?php cbio_render_sidebar( 'featured' ); ?>
				<div class="cbio-ic-content">
					<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
					<?php if ( isset( $_GET['updated'] ) ) : ?>
						<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'coding-bunny-image-optimizer-lite' ); ?></p></div>
					<?php endif; ?>
					<div class="cbio-info"><?php esc_html_e( 'Give a featured image to posts that do not have one: the first image found in the content is used, or another source you choose. It works when a post is published and in bulk for the existing ones.', 'coding-bunny-image-optimizer-lite' ); ?></div>

					<div class="cbio-stats">
						<div class="cbio-stat cbio-stat--warning"><span class="cbio-stat-value" id="cbio-featured-missing"><?php echo esc_html( number_format_i18n( $missing ) ); ?></span><span class="cbio-stat-label"><?php esc_html_e( 'Published items without a featured image', 'coding-bunny-image-optimizer-lite' ); ?></span></div>
					</div>
					<p>
						<button type="button" class="button button-primary" id="cbio-featured-start"<?php disabled( 0 === $missing ); ?>>
							<span class="dashicons dashicons-format-image" aria-hidden="true"></span>
							<?php esc_html_e( 'Generate Featured Images', 'coding-bunny-image-optimizer-lite' ); ?>
						</button>
					</p>
					<div id="cbio-featured-message" class="cbio-regen-message" hidden></div>
					<div id="cbio-featured-progress" class="cbio-progress">
						<div class="cbio-progress-track"><div id="cbio-featured-bar" class="cbio-progress-bar"></div></div>
						<p id="cbio-featured-text" class="cbio-progress-text"></p>
					</div>
					<div class="cbio-table-wrap" id="cbio-featured-results-wrap" hidden>
						<table class="cbio-table">
							<thead><tr><th class="cbio-col-thumb"><?php esc_html_e( 'Image', 'coding-bunny-image-optimizer-lite' ); ?></th><th><?php esc_html_e( 'Item', 'coding-bunny-image-optimizer-lite' ); ?></th><th><?php esc_html_e( 'Source', 'coding-bunny-image-optimizer-lite' ); ?></th></tr></thead>
							<tbody id="cbio-featured-results"></tbody>
						</table>
					</div>

					<h2 class="cbio-tool-title"><?php esc_html_e( 'Settings', 'coding-bunny-image-optimizer-lite' ); ?></h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'cbio_featured_save', 'cbio_featured_nonce' ); ?>
						<input type="hidden" name="action" value="cbio_featured_save" />
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><?php esc_html_e( 'On publish', 'coding-bunny-image-optimizer-lite' ); ?></th>
								<td><?php $this->toggle( 'on_save', __( 'Assign a featured image automatically when a post without one is published or updated.', 'coding-bunny-image-optimizer-lite' ), ! empty( $settings['on_save'] ) ); ?></td>
							</tr>
							<tr valign="top">
								<th scope="row"><?php esc_html_e( 'Content types', 'coding-bunny-image-optimizer-lite' ); ?></th>
								<td>
									<div class="cbio-toggle-grid">
										<?php foreach ( self::post_types() as $type => $label ) : ?>
											<label class="cbio-toggle-label">
												<input type="checkbox" class="cbio-toggle" name="post_types[]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, (array) $settings['post_types'], true ) ); ?> />
												<span class="cbio-slider"></span>
												<?php echo esc_html( $label ); ?>
											</label>
										<?php endforeach; ?>
									</div>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><?php esc_html_e( 'Image sources', 'coding-bunny-image-optimizer-lite' ); ?></th>
								<td>
									<p><?php $this->toggle( 'content', __( 'First image in the content that is in the Media Library.', 'coding-bunny-image-optimizer-lite' ), ! empty( $settings['content'] ) ); ?></p>
									<p><?php $this->toggle( 'attached', __( 'First image uploaded to the post.', 'coding-bunny-image-optimizer-lite' ), ! empty( $settings['attached'] ) ); ?></p>
									<p><?php $this->toggle( 'youtube', __( 'Thumbnail of the first YouTube video in the content (downloaded into the Media Library).', 'coding-bunny-image-optimizer-lite' ), ! empty( $settings['youtube'] ) ); ?></p>
									<p><?php $this->toggle( 'external', __( 'First image loaded from another website (downloaded into the Media Library).', 'coding-bunny-image-optimizer-lite' ), ! empty( $settings['external'] ) ); ?></p>
									<p class="cbio-notes"><?php esc_html_e( 'The sources are tried in this order; the first one that finds an image is used.', 'coding-bunny-image-optimizer-lite' ); ?></p>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><?php esc_html_e( 'Default image', 'coding-bunny-image-optimizer-lite' ); ?></th>
								<td>
									<input type="hidden" name="fallback" id="cbio-featured-fallback" value="<?php echo esc_attr( (string) $fallback ); ?>" />
									<div id="cbio-featured-fallback-preview" class="cbio-featured-fallback"><?php echo $fallback ? wp_get_attachment_image( $fallback, 'thumbnail' ) : ''; ?></div>
									<button type="button" class="button button-secondary" id="cbio-featured-choose"><?php esc_html_e( 'Choose Image', 'coding-bunny-image-optimizer-lite' ); ?></button>
									<button type="button" class="button-link" id="cbio-featured-clear"<?php echo $fallback ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'coding-bunny-image-optimizer-lite' ); ?></button>
									<p class="cbio-notes"><?php esc_html_e( 'Used when no other source finds an image. Leave empty to skip those items.', 'coding-bunny-image-optimizer-lite' ); ?></p>
								</td>
							</tr>
						</table>
						<?php submit_button( esc_html__( 'Save Settings', 'coding-bunny-image-optimizer-lite' ) ); ?>
					</form>
					<p class="cbio-notes"><?php esc_html_e( 'You can also use the "Generate featured image" bulk action in the list of posts.', 'coding-bunny-image-optimizer-lite' ); ?></p>
				</div>
			</div>
		</div>
		<?php
	}
}

new CBIO_Auto_Featured_Image();
