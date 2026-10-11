<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBIO_Settings_Transfer {

	const PAGE = 'cbio-transfer';

	public function __construct() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_post_cbio_export_settings', array( $this, 'export' ) );
		add_action( 'admin_post_cbio_import_settings', array( $this, 'import' ) );
	}

	public static function extra_options() {
		return array( 'watermark_options', 'cbip_settings', 'cbic_delete_post_images', 'cbic_delete_product_images' );
	}

	public static function is_allowed( $name, $include_key = false, $include_modules = true ) {
		$name = (string) $name;
		if ( in_array( $name, self::extra_options(), true ) ) {
			return true;
		}
		if ( 0 !== strpos( $name, 'cbio_' ) ) {
			return false;
		}
		$denied = array( 'cbio_ai_last_error', 'cbio_legacy_data_removed', 'cbio_licence_data', 'cbio_dupcheck_last_id', 'cbio_external_scan', 'cbio_external_state' );
		if ( in_array( $name, $denied, true ) || preg_match( '/(_last_scan|_count|_in_progress|_state|_stats|_cache)$/', $name ) ) {
			return false;
		}
		if ( 'cbio_ai_api_key' === $name ) {
			return (bool) $include_key;
		}
		if ( 'cbio_active_modules' === $name ) {
			return (bool) $include_modules;
		}
		return true;
	}

	public function register_page() {
		add_submenu_page(
			'coding-bunny-image-optimizer',
			esc_html__( 'Image Optimizer', 'coding-bunny-image-optimizer-lite' ),
			esc_html__( 'Import / Export', 'coding-bunny-image-optimizer-lite' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	private function verify( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'coding-bunny-image-optimizer-lite' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action, 'cbio_transfer_nonce' );
	}

	public static function build_payload( $include_key, $include_modules ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$names   = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'cbio_' ) . '%' ) );
		$names   = array_merge( (array) $names, self::extra_options() );
		$options = array();
		foreach ( array_unique( $names ) as $name ) {
			if ( ! self::is_allowed( $name, $include_key, $include_modules ) ) {
				continue;
			}
			$value = get_option( $name, null );
			if ( null !== $value ) {
				$options[ $name ] = $value;
			}
		}

		$assets    = array();
		$watermark = get_option( 'watermark_options', array() );
		if ( is_array( $watermark ) && ! empty( $watermark['watermark_image_id'] ) ) {
			$file = get_attached_file( (int) $watermark['watermark_image_id'] );
			if ( $file && is_readable( $file ) && filesize( $file ) <= 5 * MB_IN_BYTES ) {
				$type                      = wp_check_filetype( $file );
				$assets['watermark_image'] = array(
					'name' => wp_basename( $file ),
					'type' => (string) $type['type'],
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
					'data' => base64_encode( (string) file_get_contents( $file ) ),
				);
			}
		}

		return array(
			'plugin'   => 'coding-bunny-image-optimizer-lite',
			'version'  => CBIO_VERSION,
			'exported' => gmdate( 'c' ),
			'site'     => home_url(),
			'options'  => $options,
			'assets'   => $assets,
		);
	}

	public function export() {
		$this->verify( 'cbio_export_settings' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify().
		$payload = self::build_payload( ! empty( $_POST['include_key'] ), ! empty( $_POST['include_modules'] ) );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="image-optimizer-settings-' . sanitize_title( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) . '-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	private function back( $args ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function apply_payload( $payload, $import_modules ) {
		if ( ! is_array( $payload ) || ( $payload['plugin'] ?? '' ) !== 'coding-bunny-image-optimizer-lite' || empty( $payload['options'] ) || ! is_array( $payload['options'] ) ) {
			return new WP_Error( 'cbio_invalid', __( 'This file is not a valid CodingBunny Image Optimizer settings file.', 'coding-bunny-image-optimizer-lite' ) );
		}

		$before_modules = function_exists( 'cbio_get_active_modules' ) ? cbio_get_active_modules() : array();
		$count          = 0;

		foreach ( $payload['options'] as $name => $value ) {
			$name = (string) $name;
			if ( ! self::is_allowed( $name, true, $import_modules ) ) {
				continue;
			}
			if ( 'cbio_active_modules' === $name ) {
				$value = array_values( array_intersect( array_keys( cbio_get_module_registry() ), array_map( 'sanitize_key', (array) $value ) ) );
			} elseif ( is_string( $value ) ) {
				$value = wp_kses_post( $value );
			}
			update_option( $name, $value );
			$count++;
		}

		if ( ! empty( $payload['assets']['watermark_image']['data'] ) ) {
			$asset = $payload['assets']['watermark_image'];
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			$binary = base64_decode( (string) $asset['data'], true );
			if ( false !== $binary ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/media.php';
				require_once ABSPATH . 'wp-admin/includes/image.php';
				$temp = wp_tempnam( 'cbio-watermark' );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				file_put_contents( $temp, $binary );
				$id = media_handle_sideload( array( 'name' => sanitize_file_name( (string) $asset['name'] ), 'tmp_name' => $temp ), 0, __( 'Watermark', 'coding-bunny-image-optimizer-lite' ) );
				if ( ! is_wp_error( $id ) ) {
					$watermark                       = (array) get_option( 'watermark_options', array() );
					$watermark['watermark_image_id'] = (int) $id;
					update_option( 'watermark_options', $watermark );
				} else {
					wp_delete_file( $temp );
				}
			}
		}

		if ( $import_modules && function_exists( 'cbio_get_active_modules' ) ) {
			foreach ( array_diff( cbio_get_active_modules(), $before_modules ) as $slug ) {
				if ( cbio_require_module( $slug ) ) {
					cbio_run_module_callback( $slug, 'activate' );
				}
			}
		}

		return $count;
	}

	public function import() {
		$this->verify( 'cbio_import_settings' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- Nonce verified in verify().
		$tmp = isset( $_FILES['cbio_settings_file']['tmp_name'] ) ? (string) $_FILES['cbio_settings_file']['tmp_name'] : '';
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			$this->back( array( 'cbio_import' => 'nofile' ) );
		}
		if ( filesize( $tmp ) > 12 * MB_IN_BYTES ) {
			$this->back( array( 'cbio_import' => 'invalid' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.Security.NonceVerification.Missing -- Nonce verified in verify().
		$result = self::apply_payload( json_decode( (string) file_get_contents( $tmp ), true ), ! empty( $_POST['import_modules'] ) );
		if ( is_wp_error( $result ) ) {
			$this->back( array( 'cbio_import' => 'invalid' ) );
		}
		$this->back( array( 'cbio_import' => 'done', 'cbio_count' => (int) $result ) );
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['cbio_import'] ) ? sanitize_key( wp_unslash( $_GET['cbio_import'] ) ) : '';
		$count  = isset( $_GET['cbio_count'] ) ? absint( $_GET['cbio_count'] ) : 0;
		// phpcs:enable
		?>
		<div class="wrap cbio-wrap cbio-dashboard">
			<?php cbio_render_admin_header(); ?>
			<div class="cbio-ic-wrap">
				<?php cbio_render_tool_sidebar( self::PAGE, 'dashicons-migrate', __( 'Import / Export', 'coding-bunny-image-optimizer-lite' ), 'transfer' ); ?>
				<div class="cbio-ic-content">
					<?php if ( 'done' === $status ) : ?>
						<div class="notice notice-success is-dismissible"><p>
							<?php
							/* translators: %d: number of imported settings. */
							echo esc_html( sprintf( _n( '%d setting imported.', '%d settings imported.', $count, 'coding-bunny-image-optimizer-lite' ), $count ) );
							?>
						</p></div>
					<?php elseif ( 'invalid' === $status ) : ?>
						<div class="notice notice-error"><p><?php esc_html_e( 'This file is not a valid CodingBunny Image Optimizer settings file.', 'coding-bunny-image-optimizer-lite' ); ?></p></div>
					<?php elseif ( 'nofile' === $status ) : ?>
						<div class="notice notice-error"><p><?php esc_html_e( 'Choose a settings file to import.', 'coding-bunny-image-optimizer-lite' ); ?></p></div>
					<?php endif; ?>

					<div class="cbio-info"><?php esc_html_e( 'Configure the plugin once and copy the same settings to your other sites: export them to a file here, then import the file on the other site. The watermark image is included in the file.', 'coding-bunny-image-optimizer-lite' ); ?></div>

					<h2 class="cbio-tool-title"><?php esc_html_e( 'Export settings', 'coding-bunny-image-optimizer-lite' ); ?></h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'cbio_export_settings', 'cbio_transfer_nonce' ); ?>
						<input type="hidden" name="action" value="cbio_export_settings" />
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><?php esc_html_e( 'Extensions', 'coding-bunny-image-optimizer-lite' ); ?></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" name="include_modules" value="1" checked />
										<span class="cbio-slider"></span>
										<?php esc_html_e( 'Include which extensions are turned on.', 'coding-bunny-image-optimizer-lite' ); ?>
									</label>
								</td>
							</tr>
							<tr valign="top">
								<th scope="row"><?php esc_html_e( 'AI API key', 'coding-bunny-image-optimizer-lite' ); ?></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" name="include_key" value="1" />
										<span class="cbio-slider"></span>
										<?php esc_html_e( 'Include the API key for the AI alt text. Keep the file private if you include it.', 'coding-bunny-image-optimizer-lite' ); ?>
									</label>
								</td>
							</tr>
						</table>
						<p><button type="submit" class="button button-primary"><span class="dashicons dashicons-download" aria-hidden="true"></span> <?php esc_html_e( 'Download Settings File', 'coding-bunny-image-optimizer-lite' ); ?></button></p>
					</form>

					<h2 class="cbio-tool-title"><?php esc_html_e( 'Import settings', 'coding-bunny-image-optimizer-lite' ); ?></h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
						<?php wp_nonce_field( 'cbio_import_settings', 'cbio_transfer_nonce' ); ?>
						<input type="hidden" name="action" value="cbio_import_settings" />
						<table class="cbio-form-table">
							<tr valign="top">
								<th scope="row"><label for="cbio-settings-file"><?php esc_html_e( 'Settings file', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
								<td><input type="file" id="cbio-settings-file" name="cbio_settings_file" accept=".json,application/json" required /></td>
							</tr>
							<tr valign="top">
								<th scope="row"><?php esc_html_e( 'Extensions', 'coding-bunny-image-optimizer-lite' ); ?></th>
								<td>
									<label class="cbio-toggle-label">
										<input type="checkbox" class="cbio-toggle" name="import_modules" value="1" checked />
										<span class="cbio-slider"></span>
										<?php esc_html_e( 'Turn the extensions on and off as in the file.', 'coding-bunny-image-optimizer-lite' ); ?>
									</label>
								</td>
							</tr>
						</table>
						<div class="cbio-warning"><?php esc_html_e( 'The imported settings replace the current ones. Scan results, statistics and image data are not changed.', 'coding-bunny-image-optimizer-lite' ); ?></div>
						<p><button type="submit" class="button button-primary"><span class="dashicons dashicons-upload" aria-hidden="true"></span> <?php esc_html_e( 'Import Settings', 'coding-bunny-image-optimizer-lite' ); ?></button></p>
					</form>
				</div>
			</div>
		</div>
		<?php
	}
}

new CBIO_Settings_Transfer();
