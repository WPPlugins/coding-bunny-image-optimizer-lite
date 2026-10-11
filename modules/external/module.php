<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once CBIO_PLUGIN_DIR . 'includes/media-tools.php';

class CBIO_External_Images {

	const PAGE    = 'cbio-external';
	const RESULTS = 'cbio_external_scan';
	const STATE   = 'cbio_external_state';
	const EXCLUDE = 'cbio_external_exclude';
	const MAX     = 1000;

	public function __construct() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_ajax_cbio_external_scan', array( $this, 'ajax_scan' ) );
		add_action( 'wp_ajax_cbio_external_import', array( $this, 'ajax_import' ) );
		add_action( 'admin_post_cbio_external_exclude', array( $this, 'save_exclude' ) );
	}

	public function register_page() {
		add_submenu_page(
			'coding-bunny-image-optimizer',
			esc_html__( 'Image Optimizer', 'coding-bunny-image-optimizer-lite' ),
			esc_html__( 'External Images', 'coding-bunny-image-optimizer-lite' ),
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
		wp_enqueue_script( 'cbio-external', plugins_url( 'assets/cbio-external.js', __FILE__ ), array(), CBIO_VERSION, true );
		wp_localize_script(
			'cbio-external',
			'CBIO_EXTERNAL',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cbio_external' ),
				'i18n'    => array(
					/* translators: 1: scanned items, 2: total items. */
					'scanning'  => __( 'Scanning your content: %1$s of %2$s', 'coding-bunny-image-optimizer-lite' ),
					/* translators: 1: imported images, 2: total images. */
					'importing' => __( 'Importing: %1$s of %2$s', 'coding-bunny-image-optimizer-lite' ),
					/* translators: 1: imported images, 2: images with errors. */
					'done'      => __( 'Done: %1$d images imported, %2$d errors.', 'coding-bunny-image-optimizer-lite' ),
					'select'    => __( 'Select the images to import.', 'coding-bunny-image-optimizer-lite' ),
					'error'     => __( 'The request failed. Reload the page and try again.', 'coding-bunny-image-optimizer-lite' ),
					'imported'  => __( 'Imported', 'coding-bunny-image-optimizer-lite' ),
				),
			)
		);
	}

	private static function excluded_hosts() {
		$custom = preg_split( '/[\s,]+/', (string) get_option( self::EXCLUDE, '' ) );
		$hosts  = array_merge( array( 'gravatar.com', 'secure.gravatar.com', 's.w.org', 'ps.w.org' ), array_filter( array_map( 'strtolower', (array) $custom ) ) );
		return (array) apply_filters( 'cbio_external_excluded_hosts', $hosts );
	}

	private static function local_hosts() {
		$hosts = array();
		foreach ( array( home_url(), site_url(), content_url() ) as $url ) {
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( $host ) {
				$hosts[] = $host;
				$hosts[] = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;
			}
		}
		return array_unique( $hosts );
	}

	public static function is_external( $url ) {
		$url = html_entity_decode( trim( (string) $url ), ENT_QUOTES, 'UTF-8' );
		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'https:' . $url;
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return false;
		}
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host || in_array( $host, self::local_hosts(), true ) ) {
			return false;
		}
		foreach ( self::excluded_hosts() as $excluded ) {
			$excluded = ltrim( strtolower( trim( $excluded ) ), '.' );
			if ( '' !== $excluded && ( $host === $excluded || substr( $host, -strlen( '.' . $excluded ) ) === '.' . $excluded ) ) {
				return false;
			}
		}
		return true;
	}

	public static function extract( $content ) {
		$urls = array();
		if ( preg_match_all( '/<img\b[^>]*?\bsrc\s*=\s*["\']([^"\']+)["\']/i', $content, $m ) ) {
			$urls = array_merge( $urls, $m[1] );
		}
		if ( preg_match_all( '/<a\b[^>]*?\bhref\s*=\s*["\']([^"\']+\.(?:jpe?g|png|gif|webp|avif)(?:\?[^"\']*)?)["\']/i', $content, $m ) ) {
			$urls = array_merge( $urls, $m[1] );
		}
		if ( preg_match_all( '/url\(\s*["\']?(https?:\/\/[^"\')\s]+)["\']?\s*\)/i', $content, $m ) ) {
			$urls = array_merge( $urls, $m[1] );
		}
		$urls = array_map(
			static function ( $url ) {
				return html_entity_decode( trim( $url ), ENT_QUOTES, 'UTF-8' );
			},
			$urls
		);
		return array_values( array_unique( array_filter( $urls, array( __CLASS__, 'is_external' ) ) ) );
	}

	private function verify() {
		check_ajax_referer( 'cbio_external', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'coding-bunny-image-optimizer-lite' ) ), 403 );
		}
	}

	public function ajax_scan() {
		$this->verify();
		global $wpdb;
		$state = get_option( self::STATE, array() );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify().
		if ( ! empty( $_POST['restart'] ) || empty( $state ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type NOT IN ('revision','attachment','nav_menu_item') AND post_status IN ('publish','future','draft','pending','private')" );
			$state = array( 'last_id' => 0, 'processed' => 0, 'total' => $total, 'found' => array() );
		}

		$started = microtime( true );
		$done    = false;
		while ( microtime( true ) - $started < 8 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type NOT IN ('revision','attachment','nav_menu_item') AND post_status IN ('publish','future','draft','pending','private') AND ID > %d ORDER BY ID ASC LIMIT 100", (int) $state['last_id'] ) );
			if ( empty( $rows ) ) {
				$done = true;
				break;
			}
			foreach ( $rows as $row ) {
				$state['last_id'] = (int) $row->ID;
				$state['processed']++;
				foreach ( self::extract( (string) $row->post_content ) as $url ) {
					if ( count( $state['found'] ) >= self::MAX && ! isset( $state['found'][ $url ] ) ) {
						continue;
					}
					$state['found'][ $url ][] = (int) $row->ID;
					$state['found'][ $url ]   = array_values( array_unique( $state['found'][ $url ] ) );
				}
			}
		}

		if ( $done ) {
			update_option( self::RESULTS, array( 'time' => time(), 'urls' => $state['found'] ), false );
			delete_option( self::STATE );
		} else {
			update_option( self::STATE, $state, false );
		}

		wp_send_json_success(
			array(
				'done'      => $done,
				'processed' => (int) $state['processed'],
				'total'     => (int) $state['total'],
				'found'     => count( $state['found'] ),
			)
		);
	}

	public static function import_url( $url, $post_ids ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$parent = $post_ids ? (int) $post_ids[0] : 0;
		$tmp    = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$name = sanitize_file_name( wp_basename( $path ) );
		$mime = wp_get_image_mime( $tmp );
		$exts = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/avif' => 'avif' );
		if ( ! $mime || ! isset( $exts[ $mime ] ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'cbio_not_image', __( 'The address does not point to a supported image.', 'coding-bunny-image-optimizer-lite' ) );
		}
		if ( '' === $name || ! preg_match( '/\.(jpe?g|png|gif|webp|avif)$/i', $name ) ) {
			$name = ( '' !== $name ? pathinfo( $name, PATHINFO_FILENAME ) : 'external-image' ) . '.' . $exts[ $mime ];
		}

		$hash = (string) hash_file( 'sha256', $tmp );
		$id   = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $tmp ), $parent );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			$existing = class_exists( 'CBIO_Duplicate_Check' ) ? CBIO_Duplicate_Check::find( $hash ) : 0;
			if ( ! $existing ) {
				return $id;
			}
			$id = $existing;
		}

		$urls    = cbio_media_get_urls( $id );
		$new_url = $urls['full'] ?? wp_get_attachment_url( $id );
		$map     = array(
			$url                         => $new_url,
			esc_url( $url )              => $new_url,
			str_replace( '&', '&amp;', $url ) => $new_url,
		);
		$links   = cbio_media_replace_urls_in_content( $map );
		foreach ( $post_ids as $post_id ) {
			clean_post_cache( (int) $post_id );
		}
		return array( 'id' => (int) $id, 'url' => $new_url, 'links' => $links );
	}

	public function ajax_import() {
		$this->verify();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify().
		$urls    = isset( $_POST['urls'] ) ? array_slice( array_map( 'esc_url_raw', (array) wp_unslash( $_POST['urls'] ) ), 0, 3 ) : array();
		$results = get_option( self::RESULTS, array() );
		$found   = isset( $results['urls'] ) && is_array( $results['urls'] ) ? $results['urls'] : array();
		$out     = array();
		foreach ( $urls as $url ) {
			$key = null;
			foreach ( array_keys( $found ) as $candidate ) {
				if ( esc_url_raw( $candidate ) === $url ) {
					$key = $candidate;
					break;
				}
			}
			if ( null === $key ) {
				$out[] = array( 'url' => $url, 'ok' => false, 'message' => __( 'This address is not in the scan results.', 'coding-bunny-image-optimizer-lite' ) );
				continue;
			}
			$result = self::import_url( $key, (array) $found[ $key ] );
			if ( is_wp_error( $result ) ) {
				$out[] = array( 'url' => $url, 'ok' => false, 'message' => $result->get_error_message() );
				continue;
			}
			unset( $found[ $key ] );
			$out[] = array( 'url' => $url, 'ok' => true, 'id' => $result['id'], 'newUrl' => $result['url'] );
		}
		$results['urls'] = $found;
		update_option( self::RESULTS, $results, false );
		wp_send_json_success( array( 'results' => $out, 'remaining' => count( $found ) ) );
	}

	public function save_exclude() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'coding-bunny-image-optimizer-lite' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'cbio_external_exclude', 'cbio_external_nonce' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify().
		$value = isset( $_POST['exclude'] ) ? sanitize_textarea_field( wp_unslash( $_POST['exclude'] ) ) : '';
		update_option( self::EXCLUDE, $value, false );
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$results = get_option( self::RESULTS, array() );
		$urls    = isset( $results['urls'] ) && is_array( $results['urls'] ) ? $results['urls'] : array();
		$scanned = ! empty( $results['time'] );
		?>
		<div class="wrap cbio-wrap cbio-dashboard">
			<?php cbio_render_admin_header(); ?>
			<div class="cbio-ic-wrap">
				<?php cbio_render_tool_sidebar( self::PAGE, 'dashicons-admin-site', __( 'External Images', 'coding-bunny-image-optimizer-lite' ), 'external' ); ?>
				<div class="cbio-ic-content">
					<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
					<?php if ( isset( $_GET['updated'] ) ) : ?>
						<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'coding-bunny-image-optimizer-lite' ); ?></p></div>
					<?php endif; ?>
					<div class="cbio-info"><?php esc_html_e( 'Find images in your content that are loaded from other websites, for example after a migration or text pasted from elsewhere. Import them into the Media Library: they are converted with your settings and the links in your content are updated.', 'coding-bunny-image-optimizer-lite' ); ?></div>

					<div class="cbio-scan-form">
						<button type="button" class="button button-primary" id="cbio-external-scan">
							<span class="dashicons dashicons-search" aria-hidden="true"></span>
							<?php echo $scanned ? esc_html__( 'Scan Again', 'coding-bunny-image-optimizer-lite' ) : esc_html__( 'Start Scan', 'coding-bunny-image-optimizer-lite' ); ?>
						</button>
						<span class="cbio-scan-meta" id="cbio-external-meta">
							<?php
							if ( $scanned ) {
								/* translators: %s: date and time. */
								echo esc_html( sprintf( __( 'Last scan: %s', 'coding-bunny-image-optimizer-lite' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $results['time'] ) ) );
							} else {
								esc_html_e( 'Never scanned', 'coding-bunny-image-optimizer-lite' );
							}
							?>
						</span>
					</div>

					<div id="cbio-external-message" class="cbio-regen-message" hidden></div>

					<?php if ( ! $scanned ) : ?>
						<div class="cbio-empty"><span class="dashicons dashicons-search" aria-hidden="true"></span><h3><?php esc_html_e( 'No scan yet', 'coding-bunny-image-optimizer-lite' ); ?></h3><p><?php esc_html_e( 'Click the scan button to look for external images in your content.', 'coding-bunny-image-optimizer-lite' ); ?></p></div>
					<?php elseif ( empty( $urls ) ) : ?>
						<div class="cbio-empty cbio-empty--ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><h3><?php esc_html_e( 'No external images', 'coding-bunny-image-optimizer-lite' ); ?></h3><p><?php esc_html_e( 'All the images in your content are stored on your site.', 'coding-bunny-image-optimizer-lite' ); ?></p></div>
					<?php else : ?>
						<div class="cbio-stats">
							<div class="cbio-stat cbio-stat--warning"><span class="cbio-stat-value" id="cbio-external-count"><?php echo esc_html( number_format_i18n( count( $urls ) ) ); ?></span><span class="cbio-stat-label"><?php esc_html_e( 'External images', 'coding-bunny-image-optimizer-lite' ); ?></span></div>
						</div>
						<div class="cbio-actionbar">
							<label class="cbio-select-all"><input type="checkbox" id="cbio-external-all" /> <span><?php esc_html_e( 'Select all', 'coding-bunny-image-optimizer-lite' ); ?></span></label>
							<span class="cbio-selected-count" id="cbio-external-selected"></span>
							<button type="button" class="button button-primary" id="cbio-external-import" disabled>
								<span class="dashicons dashicons-download" aria-hidden="true"></span>
								<?php esc_html_e( 'Import Selected', 'coding-bunny-image-optimizer-lite' ); ?>
							</button>
						</div>
						<div class="cbio-table-wrap">
							<table class="cbio-table">
								<thead>
									<tr>
										<th class="cbio-col-check"><span class="screen-reader-text"><?php esc_html_e( 'Select', 'coding-bunny-image-optimizer-lite' ); ?></span></th>
										<th class="cbio-col-thumb"><?php esc_html_e( 'Image', 'coding-bunny-image-optimizer-lite' ); ?></th>
										<th><?php esc_html_e( 'Address', 'coding-bunny-image-optimizer-lite' ); ?></th>
										<th><?php esc_html_e( 'Used in', 'coding-bunny-image-optimizer-lite' ); ?></th>
										<th><?php esc_html_e( 'Status', 'coding-bunny-image-optimizer-lite' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $urls as $url => $post_ids ) : ?>
										<tr data-url="<?php echo esc_attr( esc_url_raw( $url ) ); ?>">
											<td class="cbio-col-check"><input type="checkbox" class="cbio-row-check" /></td>
											<td class="cbio-col-thumb"><img class="cbio-thumb" src="<?php echo esc_url( $url ); ?>" alt="" loading="lazy" referrerpolicy="no-referrer" /></td>
											<td>
												<span class="cbio-file-name"><?php echo esc_html( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ); ?></span>
												<span class="cbio-file-path"><?php echo esc_html( (string) wp_parse_url( $url, PHP_URL_HOST ) ); ?></span>
											</td>
											<td>
												<?php
												$links = array();
												foreach ( array_slice( (array) $post_ids, 0, 3 ) as $post_id ) {
													$links[] = '<a href="' . esc_url( (string) get_edit_post_link( $post_id ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( get_the_title( $post_id ) ? get_the_title( $post_id ) : '#' . $post_id ) . '</a>';
												}
												echo wp_kses_post( implode( ', ', $links ) );
												if ( count( (array) $post_ids ) > 3 ) {
													echo ' ' . esc_html( sprintf( '+%d', count( (array) $post_ids ) - 3 ) );
												}
												?>
											</td>
											<td class="cbio-external-status"><span class="cbio-badge cbio-badge--muted"><?php esc_html_e( 'External', 'coding-bunny-image-optimizer-lite' ); ?></span></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
						<div id="cbio-external-progress" class="cbio-progress">
							<div class="cbio-progress-track"><div id="cbio-external-bar" class="cbio-progress-bar"></div></div>
							<p id="cbio-external-text" class="cbio-progress-text"></p>
						</div>
					<?php endif; ?>

					<details class="cbio-settings">
						<summary><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span> <?php esc_html_e( 'Domains to ignore', 'coding-bunny-image-optimizer-lite' ); ?></summary>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'cbio_external_exclude', 'cbio_external_nonce' ); ?>
							<input type="hidden" name="action" value="cbio_external_exclude" />
							<p><textarea name="exclude" rows="4" class="large-text" placeholder="cdn.example.com"><?php echo esc_textarea( (string) get_option( self::EXCLUDE, '' ) ); ?></textarea></p>
							<p class="cbio-notes"><?php esc_html_e( 'One domain per line, for example your CDN or a service whose images must stay where they are. Gravatar and WordPress.org are always ignored.', 'coding-bunny-image-optimizer-lite' ); ?></p>
							<?php submit_button( esc_html__( 'Save', 'coding-bunny-image-optimizer-lite' ), 'secondary' ); ?>
						</form>
					</details>
				</div>
			</div>
		</div>
		<?php
	}
}

new CBIO_External_Images();
