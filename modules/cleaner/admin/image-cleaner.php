<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

include_once plugin_dir_path( __DIR__ ) . 'includes/delete-product-images.php';
include_once plugin_dir_path( __DIR__ ) . 'includes/missing-images-scanner.php';
include_once plugin_dir_path( __DIR__ ) . 'includes/orphan-thumbnails-cleaner.php';
include_once plugin_dir_path( __DIR__ ) . 'includes/unused-images-scanner.php';
include_once plugin_dir_path( __DIR__ ) . 'includes/duplicate-images-scanner.php';
include_once plugin_dir_path( __DIR__ ) . 'includes/delete-post-images.php';
include_once plugin_dir_path( __DIR__ ) . 'includes/plugin-theme-detector.php';
include_once plugin_dir_path( __DIR__ ) . 'includes/missing-featured-image-scanner.php';

if ( class_exists( 'CBIC_Duplicate_Images_Scanner' ) && method_exists( 'CBIC_Duplicate_Images_Scanner', 'register_hooks' ) ) {
	CBIC_Duplicate_Images_Scanner::register_hooks();
}

if ( ! class_exists( 'CBIC_DB_Manager' ) ) {
	include_once plugin_dir_path( __DIR__ ) . 'includes/db-manager.php';
}

class CBIC_Image_Cleaner_Page {

	private $missing_scanner;
	private $orphan_cleaner;
	private $unused_scanner;
	private $duplicate_scanner;
	private $missing_featured_scanner;

	const PER_PAGE        = 50;
	const GROUPS_PER_PAGE = 20;

	public function __construct() {
		add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
		add_filter( 'cbio_sidebar_children_cleaner', [ $this, 'sidebar_children' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'admin_post_cbic_run_scan', [ $this, 'handle_run_scan' ] );
		add_action( 'wp_ajax_cbic_scan_step', [ $this, 'ajax_scan_step' ] );
		add_action( 'admin_post_cbic_clean_orphan_images', [ $this, 'handle_clean_orphan_action' ] );
		add_action( 'admin_post_cbic_delete_unused_images', [ $this, 'handle_delete_unused_action' ] );
		add_action( 'admin_post_cbic_update_unused_settings', [ $this, 'handle_unused_settings' ] );
		add_action( 'admin_post_cbic_delete_duplicate_images', [ $this, 'handle_delete_duplicate_action' ] );

		add_action( 'save_post', [ $this, 'invalidate_missing_cache' ] );
		add_action( 'delete_post', [ $this, 'invalidate_missing_cache' ] );
		add_action( 'created_term', [ $this, 'invalidate_missing_cache' ] );
		add_action( 'edited_terms', [ $this, 'invalidate_missing_cache' ] );
		add_action( 'delete_term', [ $this, 'invalidate_missing_cache' ] );
		add_action( 'update_option', [ $this, 'maybe_invalidate_option_cache' ], 10, 3 );
	}

	private function init_scanners() {
		if ( null === $this->missing_scanner ) {
			$this->missing_scanner = new CBIC_Missing_Images_Scanner();
		}
		if ( null === $this->duplicate_scanner ) {
			$this->duplicate_scanner = new CBIC_Duplicate_Images_Scanner();
		}
		if ( null === $this->orphan_cleaner ) {
			$this->orphan_cleaner = new CBIC_Orphan_Thumbnails_Cleaner();
		}
		if ( null === $this->unused_scanner ) {
			$this->unused_scanner = new CBIC_Unused_Images_Scanner();
		}
		if ( null === $this->missing_featured_scanner ) {
			$this->missing_featured_scanner = new CBIC_Missing_Featured_Image_Scanner();
		}
	}

	public function add_admin_menu() {
		add_submenu_page(
			'coding-bunny-image-optimizer',
			esc_html__( 'Image Optimizer', 'coding-bunny-image-optimizer-lite' ),
			esc_html__( 'Cleaner', 'coding-bunny-image-optimizer-lite' ),
			'manage_options',
			'coding-bunny-image-cleaner',
			[ $this, 'render_page' ]
		);
	}

	public function enqueue_assets() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'coding-bunny-image-cleaner' !== $page ) {
			return;
		}
		wp_enqueue_script( 'cbio-cleaner', plugins_url( 'assets/cbio-cleaner.js', __DIR__ ), [], CBIO_VERSION, true );
		wp_localize_script(
			'cbio-cleaner',
			'CBIC_CLEANER',
			[
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'scanNonce' => wp_create_nonce( 'cbic_scan_step' ),
				'i18n' => [
					/* translators: %d: number of selected items. */
					'selected'     => __( '%d selected', 'coding-bunny-image-optimizer-lite' ),
					/* translators: %d: number of selected items. */
					'confirm'      => __( 'Delete %d selected items? This cannot be undone.', 'coding-bunny-image-optimizer-lite' ),
					'confirmInUse' => __( 'Some of the selected images are in use: deleting them will break the content that shows them. Continue?', 'coding-bunny-image-optimizer-lite' ),
					'scanning'     => __( 'Scanning…', 'coding-bunny-image-optimizer-lite' ),
					/* translators: 1: processed images, 2: total images. */
					'scanProgress' => __( 'Analyzing images: %1$s of %2$s', 'coding-bunny-image-optimizer-lite' ),
					'scanUsage'    => __( 'Looking for the content that uses the images…', 'coding-bunny-image-optimizer-lite' ),
					/* translators: 1: processed items, 2: total items. */
					'scanCompare'  => __( 'Comparing possible duplicates: %1$s of %2$s', 'coding-bunny-image-optimizer-lite' ),
					'scanError'    => __( 'The scan stopped because of an error. Click the button to continue from where it stopped.', 'coding-bunny-image-optimizer-lite' ),
				],
			]
		);
	}

	private function get_tabs() {
		return [
			'unused'     => [
				'label'       => __( 'Unused Images', 'coding-bunny-image-optimizer-lite' ),
				'icon'        => 'dashicons-trash',
				'type'        => 'unused',
				'description' => __( 'Images in the Media Library that are not used in any content, product, setting or taxonomy. Delete them to free up disk space.', 'coding-bunny-image-optimizer-lite' ),
			],
			'duplicate'  => [
				'label'       => __( 'Duplicate Images', 'coding-bunny-image-optimizer-lite' ),
				'icon'        => 'dashicons-format-gallery',
				'type'        => 'duplicate',
				'description' => __( 'Images uploaded more than once with exactly the same content. Keep one copy of each group and delete the others.', 'coding-bunny-image-optimizer-lite' ),
			],
			'orphan'     => [
				'label'       => __( 'Orphan Thumbnails', 'coding-bunny-image-optimizer-lite' ),
				'icon'        => 'dashicons-forms',
				'type'        => 'orphan',
				'description' => __( 'Resized copies left in the uploads folder after their original image was deleted. Only the year/month folders are scanned, so files of other plugins are never touched.', 'coding-bunny-image-optimizer-lite' ),
			],
			'missing'    => [
				'label'       => __( 'Missing Images', 'coding-bunny-image-optimizer-lite' ),
				'icon'        => 'dashicons-editor-unlink',
				'type'        => 'missing',
				'description' => __( 'Images shown in your content, or listed in the Media Library, whose file no longer exists in the uploads folder.', 'coding-bunny-image-optimizer-lite' ),
			],
			'nofeatured' => [
				'label'       => __( 'Missing Featured Images', 'coding-bunny-image-optimizer-lite' ),
				'icon'        => 'dashicons-cover-image',
				'type'        => 'missing_featured',
				'description' => __( 'Posts, pages and custom post types without a featured image.', 'coding-bunny-image-optimizer-lite' ),
			],
		];
	}

	private function get_active_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'unused';
		return array_key_exists( $tab, $this->get_tabs() ) ? $tab : 'unused';
	}

	private function get_paged() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
	}

	private function get_tab_count( $type ) {
		return (int) CBIC_DB_Manager::instance()->count_items( $type );
	}

	private function get_items( $type, $per_page, $paged, &$total ) {
		$manager = CBIC_DB_Manager::instance();
		$total   = (int) $manager->count_items( $type );
		return $manager->get_items( $type, (int) $per_page, max( 0, ( (int) $paged - 1 ) * (int) $per_page ) );
	}

	private function get_last_scan( $type ) {
		$ts = CBIC_DB_Manager::instance()->get_latest_run_finished_at( $type );
		return $ts ? (int) $ts : 0;
	}

	private function tab_url( $tab, $args = [] ) {
		return add_query_arg( array_merge( [ 'page' => 'coding-bunny-image-cleaner', 'tab' => $tab ], $args ), admin_url( 'admin.php' ) );
	}

	private function format_size( $bytes ) {
		$bytes = (int) $bytes;
		return $bytes < 1024 ? sprintf( '%d B', $bytes ) : size_format( $bytes, 1 );
	}

	private function file_size( $relative ) {
		$upload = wp_get_upload_dir();
		$path   = trailingslashit( $upload['basedir'] ) . ltrim( (string) $relative, '/\\' );
		return is_file( $path ) ? (int) filesize( $path ) : 0;
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'coding-bunny-image-optimizer-lite' ) );
		}

		$this->init_scanners();
		$active_tab = $this->get_active_tab();
		$tabs       = $this->get_tabs();
		?>
		<div class="wrap cbio-wrap cbio-dashboard">
			<?php cbio_render_admin_header(); ?>
			<div class="cbio-ic-wrap">
				<?php $this->render_sidebar( $active_tab ); ?>
				<div class="cbio-ic-content">
					<?php
					$this->render_tab_header( $active_tab, $tabs[ $active_tab ] );
					$this->render_notices( $active_tab );
					switch ( $active_tab ) {
						case 'duplicate':
							$this->render_duplicate_images_tab();
							break;
						case 'orphan':
							$this->render_orphan_thumbnails_tab();
							break;
						case 'missing':
							$this->render_missing_images_tab();
							break;
						case 'nofeatured':
							$this->render_no_featured_images_tab();
							break;
						case 'unused':
						default:
							$this->render_unused_images_tab();
							break;
					}
					?>
				</div>
			</div>
		</div>
		<?php
	}

	private function render_sidebar( $active_tab ) {
		cbio_render_sidebar( 'cleaner:' . $active_tab );
	}

	public function sidebar_children( $children ) {
		$children = [];
		foreach ( $this->get_tabs() as $slug => $tab ) {
			$children[ $slug ] = [
				'label' => $tab['label'],
				'icon'  => $tab['icon'],
				'url'   => $this->tab_url( $slug ),
				'count' => $this->get_tab_count( $tab['type'] ),
			];
		}
		return $children;
	}

	private function render_tab_header( $slug, $tab ) {
		$last_scan = $this->get_last_scan( $tab['type'] );
		$running   = ( 'orphan' === $slug ) && get_option( 'cbic_orphan_in_progress_' . ( is_multisite() ? get_current_blog_id() : 0 ), false );
		?>
		<div class="cbio-info"><?php echo esc_html( $tab['description'] ); ?></div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cbio-scan-form"<?php echo in_array( $slug, array( 'unused', 'duplicate' ), true ) ? ' data-chunked="' . esc_attr( $slug ) . '" data-done-url="' . esc_url( $this->tab_url( $slug ) ) . '"' : ''; ?>>
			<?php wp_nonce_field( 'cbic_run_scan', 'cbic_run_scan_nonce' ); ?>
			<input type="hidden" name="action" value="cbic_run_scan" />
			<input type="hidden" name="tab" value="<?php echo esc_attr( $slug ); ?>" />
			<button type="submit" class="button button-primary cbio-scan-button"<?php disabled( $running ); ?>>
				<span class="dashicons dashicons-search" aria-hidden="true"></span>
				<span class="cbio-scan-label"><?php echo $last_scan ? esc_html__( 'Scan Again', 'coding-bunny-image-optimizer-lite' ) : esc_html__( 'Start Scan', 'coding-bunny-image-optimizer-lite' ); ?></span>
			</button>
			<span class="cbio-scan-meta">
				<?php
				if ( $running ) {
					esc_html_e( 'Scan running in the background. Reload this page in a few minutes.', 'coding-bunny-image-optimizer-lite' );
				} elseif ( $last_scan ) {
					$now = (int) current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
					printf(
						/* translators: 1: relative time, e.g. "5 mins", 2: date and time. */
						esc_html__( 'Last scan: %1$s ago (%2$s)', 'coding-bunny-image-optimizer-lite' ),
						esc_html( human_time_diff( $last_scan, max( $now, $last_scan ) ) ),
						esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last_scan ) )
					);
				} else {
					esc_html_e( 'Never scanned', 'coding-bunny-image-optimizer-lite' );
				}
				?>
			</span>
		</form>
		<?php
	}

	private function render_notices( $tab ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$error = get_transient( 'cbic_scan_error_' . get_current_user_id() );
		if ( $error ) {
			delete_transient( 'cbic_scan_error_' . get_current_user_id() );
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $error ) );
		}
		if ( isset( $_GET['deleted'] ) ) {
			$deleted = absint( wp_unslash( $_GET['deleted'] ) );
			$message = $deleted > 0
				/* translators: %s: number of deleted items. */
				? sprintf( _n( '%s item deleted.', '%s items deleted.', $deleted, 'coding-bunny-image-optimizer-lite' ), number_format_i18n( $deleted ) )
				: __( 'Nothing was deleted.', 'coding-bunny-image-optimizer-lite' );
			printf( '<div class="notice %s is-dismissible"><p>%s</p></div>', $deleted > 0 ? 'notice-success' : 'notice-warning', esc_html( $message ) );
		}
		if ( isset( $_GET['kept'] ) && absint( $_GET['kept'] ) > 0 ) {
			printf(
				'<div class="notice notice-info is-dismissible"><p>%s</p></div>',
				esc_html__( 'At least one copy of every group of duplicates was kept, even if all copies were selected.', 'coding-bunny-image-optimizer-lite' )
			);
		}
		if ( isset( $_GET['settings_updated'] ) ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html__( 'Settings saved.', 'coding-bunny-image-optimizer-lite' ) );
		}
		// phpcs:enable
	}

	private function render_stats( array $stats ) {
		echo '<div class="cbio-stats">';
		foreach ( $stats as $stat ) {
			printf(
				'<div class="cbio-stat%s"><span class="cbio-stat-value">%s</span><span class="cbio-stat-label">%s</span></div>',
				! empty( $stat['tone'] ) ? ' cbio-stat--' . esc_attr( $stat['tone'] ) : '',
				esc_html( $stat['value'] ),
				esc_html( $stat['label'] )
			);
		}
		echo '</div>';
	}

	private function render_empty_state( $scanned, $title_ok, $text_ok ) {
		?>
		<div class="cbio-empty<?php echo $scanned ? ' cbio-empty--ok' : ''; ?>">
			<span class="dashicons <?php echo $scanned ? 'dashicons-yes-alt' : 'dashicons-search'; ?>" aria-hidden="true"></span>
			<h3><?php echo $scanned ? esc_html( $title_ok ) : esc_html__( 'No scan yet', 'coding-bunny-image-optimizer-lite' ); ?></h3>
			<p><?php echo $scanned ? esc_html( $text_ok ) : esc_html__( 'Click the scan button to analyze your site. Nothing is deleted without your confirmation.', 'coding-bunny-image-optimizer-lite' ); ?></p>
		</div>
		<?php
	}

	private function render_actionbar( $button_label, $extra = '' ) {
		?>
		<div class="cbio-actionbar">
			<label class="cbio-select-all">
				<input type="checkbox" class="cbio-check-all" />
				<span><?php esc_html_e( 'Select all on this page', 'coding-bunny-image-optimizer-lite' ); ?></span>
			</label>
			<span class="cbio-selected-count" aria-live="polite"></span>
			<?php echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<button type="submit" class="button button-delete cbio-delete-button" disabled>
				<span class="dashicons dashicons-trash" aria-hidden="true"></span>
				<?php echo esc_html( $button_label ); ?>
			</button>
		</div>
		<?php
	}

	private function render_backup_warning() {
		?>
		<div class="cbio-warning">
			<?php esc_html_e( 'Deletion is permanent. Make sure you have a recent backup of your files and database before deleting.', 'coding-bunny-image-optimizer-lite' ); ?>
		</div>
		<?php
	}

	private function render_pagination( $total, $per_page, $paged ) {
		$pages = $per_page > 0 ? (int) ceil( $total / $per_page ) : 1;
		if ( $pages <= 1 ) {
			return;
		}
		$links = paginate_links(
			[
				'base'      => add_query_arg( 'paged', '%#%', remove_query_arg( [ 'paged', 'deleted', 'kept', 'settings_updated' ] ) ),
				'format'    => '',
				'current'   => $paged,
				'total'     => $pages,
				'prev_text' => '&lsaquo;',
				'next_text' => '&rsaquo;',
			]
		);
		echo '<div class="cbio-pagination">' . wp_kses_post( $links ) . '</div>';
	}

	private function render_thumb( $url ) {
		if ( ! $url ) {
			return '<span class="cbio-thumb cbio-thumb--empty"><span class="dashicons dashicons-format-image" aria-hidden="true"></span></span>';
		}
		return '<img class="cbio-thumb" src="' . esc_url( $url ) . '" alt="" loading="lazy" decoding="async" />';
	}

	private function render_file_cell( $relative, $title = '' ) {
		$relative = ltrim( (string) $relative, '/' );
		$name     = wp_basename( $relative );
		$dir      = trim( dirname( $relative ), './' );
		$out      = '<span class="cbio-file-name">' . esc_html( '' !== $title ? $title : $name ) . '</span>';
		$out     .= '<span class="cbio-file-path">' . esc_html( '' !== $dir ? 'uploads/' . $dir . '/' . $name : 'uploads/' . $name ) . '</span>';
		return $out;
	}

	public function render_unused_images_tab() {
		$paged   = $this->get_paged();
		$total   = 0;
		$rows    = $this->get_items( 'unused', self::PER_PAGE, $paged, $total );
		$scanned = (bool) $this->get_last_scan( 'unused' );

		if ( $total > 0 ) {
			$size = 0;
			foreach ( CBIC_DB_Manager::instance()->get_all_items( 'unused' ) as $row ) {
				$size += (int) ( $row['data']['size'] ?? 0 );
			}
			$this->render_stats(
				[
					[ 'value' => number_format_i18n( $total ), 'label' => __( 'Unused images', 'coding-bunny-image-optimizer-lite' ), 'tone' => 'warning' ],
					[ 'value' => $this->format_size( $size ), 'label' => __( 'Space you can free', 'coding-bunny-image-optimizer-lite' ) ],
				]
			);
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cbio-results-form">
				<?php wp_nonce_field( 'cbic_delete_unused_images', 'cbic_delete_unused_images_nonce' ); ?>
				<input type="hidden" name="action" value="cbic_delete_unused_images" />
				<?php $this->render_actionbar( __( 'Delete Selected', 'coding-bunny-image-optimizer-lite' ) ); ?>
				<div class="cbio-table-wrap">
					<table class="cbio-table">
						<thead>
							<tr>
								<th class="cbio-col-check"><span class="screen-reader-text"><?php esc_html_e( 'Select', 'coding-bunny-image-optimizer-lite' ); ?></span></th>
								<th class="cbio-col-thumb"><?php esc_html_e( 'Image', 'coding-bunny-image-optimizer-lite' ); ?></th>
								<th><?php esc_html_e( 'File', 'coding-bunny-image-optimizer-lite' ); ?></th>
								<th class="cbio-col-num"><?php esc_html_e( 'Size', 'coding-bunny-image-optimizer-lite' ); ?></th>
								<th class="cbio-col-date"><?php esc_html_e( 'Uploaded', 'coding-bunny-image-optimizer-lite' ); ?></th>
								<th class="cbio-col-actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'coding-bunny-image-optimizer-lite' ); ?></span></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $row ) : ?>
								<?php
								$data  = is_array( $row['data'] ?? null ) ? $row['data'] : [];
								$id    = (int) ( $data['ID'] ?? $row['object_id'] ?? 0 );
								$post  = $id ? get_post( $id ) : null;
								$thumb = $id ? wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
								$file  = (string) ( $data['file'] ?? '' );
								?>
								<tr>
									<td class="cbio-col-check"><input type="checkbox" class="cbio-row-check" name="unused_images[]" value="<?php echo esc_attr( $id ); ?>" /></td>
									<td class="cbio-col-thumb"><?php echo $this->render_thumb( $thumb ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
									<td><?php echo $this->render_file_cell( $file, $post ? $post->post_title : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
									<td class="cbio-col-num"><?php echo esc_html( $this->format_size( (int) ( $data['size'] ?? 0 ) ) ); ?></td>
									<td class="cbio-col-date"><?php echo $post ? esc_html( get_the_date( '', $post ) ) : '&ndash;'; ?></td>
									<td class="cbio-col-actions">
										<?php if ( $post ) : ?>
											<a href="<?php echo esc_url( get_edit_post_link( $id ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Edit', 'coding-bunny-image-optimizer-lite' ); ?></a>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php $this->render_pagination( $total, self::PER_PAGE, $paged ); ?>
				<?php $this->render_backup_warning(); ?>
			</form>
			<?php
		} else {
			$this->render_empty_state( $scanned, __( 'No unused images', 'coding-bunny-image-optimizer-lite' ), __( 'Every image in the Media Library is used somewhere on your site.', 'coding-bunny-image-optimizer-lite' ) );
		}

		$this->render_unused_settings();
	}

	private function render_unused_settings() {
		$delete_product_images = get_option( 'cbic_delete_product_images', '0' );
		$delete_post_images    = get_option( 'cbic_delete_post_images', '0' );
		$open                  = ( '1' === $delete_product_images || '1' === $delete_post_images );
		?>
		<details class="cbio-settings"<?php echo $open ? ' open' : ''; ?>>
			<summary>
				<span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>
				<?php esc_html_e( 'Automatic deletion', 'coding-bunny-image-optimizer-lite' ); ?>
			</summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'cbic_update_unused_settings', 'cbic_update_unused_settings_nonce' ); ?>
				<input type="hidden" name="action" value="cbic_update_unused_settings" />
				<table class="cbio-form-table">
					<tr valign="top">
						<th scope="row"><label for="delete_product_images"><?php esc_html_e( 'WooCommerce Product Images', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
						<td>
							<label class="cbio-toggle-label">
								<input type="checkbox" class="cbio-toggle" id="delete_product_images" name="delete_product_images" value="1" <?php checked( '1' === $delete_product_images ); ?> />
								<span class="cbio-slider"></span>
								<?php esc_html_e( 'Automatically delete images associated with WooCommerce products when they are deleted.', 'coding-bunny-image-optimizer-lite' ); ?>
							</label>
						</td>
					</tr>
					<tr valign="top">
						<th scope="row"><label for="delete_post_images"><?php esc_html_e( 'Post & Page Images', 'coding-bunny-image-optimizer-lite' ); ?></label></th>
						<td>
							<label class="cbio-toggle-label">
								<input type="checkbox" class="cbio-toggle" id="delete_post_images" name="delete_post_images" value="1" <?php checked( '1' === $delete_post_images ); ?> />
								<span class="cbio-slider"></span>
								<?php esc_html_e( 'Automatically delete images associated with posts or pages when they are deleted.', 'coding-bunny-image-optimizer-lite' ); ?>
							</label>
						</td>
					</tr>
				</table>
				<div class="cbio-warning">
					<?php esc_html_e( 'Before enabling these options, make sure you have a complete backup of your site. Images deleted this way cannot be recovered.', 'coding-bunny-image-optimizer-lite' ); ?>
				</div>
				<?php submit_button( esc_html__( 'Save Settings', 'coding-bunny-image-optimizer-lite' ) ); ?>
			</form>
		</details>
		<?php
	}

	public function render_duplicate_images_tab() {
		$rows    = CBIC_DB_Manager::instance()->get_all_items( 'duplicate' );
		$scanned = (bool) $this->get_last_scan( 'duplicate' );
		$groups  = [];
		foreach ( $rows as $row ) {
			$key = $row['group_key'] ? $row['group_key'] : 'unknown';
			if ( is_array( $row['data'] ?? null ) ) {
				$groups[ $key ][] = $row['data'];
			}
		}
		$groups = array_filter(
			$groups,
			static function ( $group ) {
				return count( $group ) > 1;
			}
		);

		if ( empty( $groups ) ) {
			$this->render_empty_state( $scanned, __( 'No duplicate images', 'coding-bunny-image-optimizer-lite' ), __( 'Every image in the Media Library is unique.', 'coding-bunny-image-optimizer-lite' ) );
			return;
		}

		$upload      = wp_get_upload_dir();
		$extra_files = 0;
		$extra_size  = 0;
		foreach ( $groups as $group ) {
			$extra_files += count( $group ) - 1;
			$path         = (string) ( $group[0]['path'] ?? '' );
			$extra_size  += ( is_file( $path ) ? (int) filesize( $path ) : 0 ) * ( count( $group ) - 1 );
		}

		$this->render_stats(
			[
				[ 'value' => number_format_i18n( count( $groups ) ), 'label' => __( 'Groups of duplicates', 'coding-bunny-image-optimizer-lite' ), 'tone' => 'warning' ],
				[ 'value' => number_format_i18n( $extra_files ), 'label' => __( 'Extra copies', 'coding-bunny-image-optimizer-lite' ) ],
				[ 'value' => $this->format_size( $extra_size ), 'label' => __( 'Space you can free', 'coding-bunny-image-optimizer-lite' ) ],
			]
		);

		$paged       = $this->get_paged();
		$total       = count( $groups );
		$page_groups = array_slice( $groups, ( $paged - 1 ) * self::GROUPS_PER_PAGE, self::GROUPS_PER_PAGE, true );
		$extra       = '<button type="button" class="button button-secondary cbio-select-copies">' . esc_html__( 'Select unused extra copies', 'coding-bunny-image-optimizer-lite' ) . '</button>';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cbio-results-form">
			<?php wp_nonce_field( 'cbic_delete_duplicate_images', 'cbic_delete_duplicate_images_nonce' ); ?>
			<input type="hidden" name="action" value="cbic_delete_duplicate_images" />
			<div class="cbio-info">
				<?php esc_html_e( 'The copy marked "Keep" is the one in use or, if none is used, the oldest. "Select unused extra copies" selects only copies that are not used anywhere, so your content is never broken.', 'coding-bunny-image-optimizer-lite' ); ?>
			</div>
			<?php $this->render_actionbar( __( 'Delete Selected', 'coding-bunny-image-optimizer-lite' ), $extra ); ?>
			<div class="cbio-table-wrap">
				<table class="cbio-table cbio-table--groups">
					<thead>
						<tr>
							<th class="cbio-col-check"><span class="screen-reader-text"><?php esc_html_e( 'Select', 'coding-bunny-image-optimizer-lite' ); ?></span></th>
							<th class="cbio-col-thumb"><?php esc_html_e( 'Image', 'coding-bunny-image-optimizer-lite' ); ?></th>
							<th><?php esc_html_e( 'File', 'coding-bunny-image-optimizer-lite' ); ?></th>
							<th><?php esc_html_e( 'Used in', 'coding-bunny-image-optimizer-lite' ); ?></th>
							<th class="cbio-col-num"><?php esc_html_e( 'Size', 'coding-bunny-image-optimizer-lite' ); ?></th>
						</tr>
					</thead>
					<?php
					$index = ( $paged - 1 ) * self::GROUPS_PER_PAGE;
					foreach ( $page_groups as $group ) :
						$index++;
						usort(
							$group,
							static function ( $a, $b ) {
								$used_a = ! empty( $a['used_in'] ) ? 1 : 0;
								$used_b = ! empty( $b['used_in'] ) ? 1 : 0;
								if ( $used_a !== $used_b ) {
									return $used_b - $used_a;
								}
								return (int) ( $a['ID'] ?? 0 ) - (int) ( $b['ID'] ?? 0 );
							}
						);
						$path = (string) ( $group[0]['path'] ?? '' );
						$size = is_file( $path ) ? (int) filesize( $path ) : 0;
						?>
						<tbody class="cbio-group">
							<tr class="cbio-group-header">
								<td colspan="5">
									<?php
									printf(
										/* translators: 1: group number, 2: number of copies, 3: file size. */
										esc_html__( 'Group %1$s · %2$s copies · %3$s each', 'coding-bunny-image-optimizer-lite' ),
										esc_html( number_format_i18n( $index ) ),
										esc_html( number_format_i18n( count( $group ) ) ),
										esc_html( $this->format_size( $size ) )
									);
									?>
								</td>
							</tr>
							<?php foreach ( $group as $position => $img ) : ?>
								<?php
								$id      = (int) ( $img['ID'] ?? 0 );
								$used    = ! empty( $img['used_in'] );
								$keep    = ( 0 === $position );
								$rel     = ltrim( str_replace( trailingslashit( $upload['basedir'] ), '', (string) ( $img['path'] ?? '' ) ), '/' );
								$thumb   = $id ? wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
								?>
								<tr data-used="<?php echo $used ? '1' : '0'; ?>" data-keep="<?php echo $keep ? '1' : '0'; ?>">
									<td class="cbio-col-check"><input type="checkbox" class="cbio-row-check" name="duplicate_images[]" value="<?php echo esc_attr( $id ); ?>" /></td>
									<td class="cbio-col-thumb"><?php echo $this->render_thumb( $thumb ? $thumb : ( $img['url'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
									<td>
										<?php echo $this->render_file_cell( $rel ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<?php if ( $keep ) : ?>
											<span class="cbio-badge cbio-badge--success"><?php esc_html_e( 'Keep', 'coding-bunny-image-optimizer-lite' ); ?></span>
										<?php endif; ?>
									</td>
									<td class="cbio-col-usage">
										<?php
										if ( $used ) {
											echo wp_kses_post( $this->duplicate_scanner->format_usage_display( $img['used_in'] ) );
										} else {
											echo '<span class="cbio-badge cbio-badge--muted">' . esc_html__( 'Not used', 'coding-bunny-image-optimizer-lite' ) . '</span>';
										}
										?>
									</td>
									<td class="cbio-col-num"><?php echo esc_html( $this->format_size( $size ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					<?php endforeach; ?>
				</table>
			</div>
			<?php $this->render_pagination( $total, self::GROUPS_PER_PAGE, $paged ); ?>
			<?php $this->render_backup_warning(); ?>
		</form>
		<?php
	}

	public function render_orphan_thumbnails_tab() {
		$paged   = $this->get_paged();
		$total   = 0;
		$rows    = $this->get_items( 'orphan', self::PER_PAGE, $paged, $total );
		$scanned = (bool) $this->get_last_scan( 'orphan' );

		if ( 0 === $total ) {
			$this->render_empty_state( $scanned, __( 'No orphan thumbnails', 'coding-bunny-image-optimizer-lite' ), __( 'Every resized copy in the uploads folder belongs to an image.', 'coding-bunny-image-optimizer-lite' ) );
			return;
		}

		$size = 0;
		foreach ( CBIC_DB_Manager::instance()->get_all_items( 'orphan' ) as $row ) {
			$size += $this->file_size( $row['data']['relative'] ?? '' );
		}
		$this->render_stats(
			[
				[ 'value' => number_format_i18n( $total ), 'label' => __( 'Orphan files', 'coding-bunny-image-optimizer-lite' ), 'tone' => 'warning' ],
				[ 'value' => $this->format_size( $size ), 'label' => __( 'Space you can free', 'coding-bunny-image-optimizer-lite' ) ],
			]
		);
		$upload = wp_get_upload_dir();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cbio-results-form">
			<?php wp_nonce_field( 'cbic_clean_orphan_images', 'cbic_clean_orphan_images_nonce' ); ?>
			<input type="hidden" name="action" value="cbic_clean_orphan_images" />
			<?php $this->render_actionbar( __( 'Delete Selected', 'coding-bunny-image-optimizer-lite' ) ); ?>
			<div class="cbio-table-wrap">
				<table class="cbio-table">
					<thead>
						<tr>
							<th class="cbio-col-check"><span class="screen-reader-text"><?php esc_html_e( 'Select', 'coding-bunny-image-optimizer-lite' ); ?></span></th>
							<th class="cbio-col-thumb"><?php esc_html_e( 'Preview', 'coding-bunny-image-optimizer-lite' ); ?></th>
							<th><?php esc_html_e( 'File', 'coding-bunny-image-optimizer-lite' ); ?></th>
							<th class="cbio-col-num"><?php esc_html_e( 'Size', 'coding-bunny-image-optimizer-lite' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<?php
							$rel = (string) ( $row['data']['relative'] ?? '' );
							if ( '' === $rel ) {
								continue;
							}
							$exists = is_file( trailingslashit( $upload['basedir'] ) . $rel );
							?>
							<tr>
								<td class="cbio-col-check"><input type="checkbox" class="cbio-row-check" name="orphan_files[]" value="<?php echo esc_attr( $rel ); ?>" /></td>
								<td class="cbio-col-thumb"><?php echo $this->render_thumb( $exists ? trailingslashit( $upload['baseurl'] ) . $rel : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
								<td><?php echo $this->render_file_cell( $rel ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
								<td class="cbio-col-num"><?php echo esc_html( $this->format_size( $this->file_size( $rel ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php $this->render_pagination( $total, self::PER_PAGE, $paged ); ?>
			<?php $this->render_backup_warning(); ?>
		</form>
		<?php
	}

	public function render_missing_images_tab() {
		$paged   = $this->get_paged();
		$total   = 0;
		$rows    = $this->get_items( 'missing', self::PER_PAGE, $paged, $total );
		$scanned = (bool) $this->get_last_scan( 'missing' );

		if ( 0 === $total ) {
			$this->render_empty_state( $scanned, __( 'No missing images', 'coding-bunny-image-optimizer-lite' ), __( 'Every image shown on your site exists in the uploads folder.', 'coding-bunny-image-optimizer-lite' ) );
			return;
		}

		$this->render_stats(
			[
				[ 'value' => number_format_i18n( $total ), 'label' => __( 'Missing images', 'coding-bunny-image-optimizer-lite' ), 'tone' => 'danger' ],
			]
		);
		$upload = wp_get_upload_dir();
		?>
		<div class="cbio-table-wrap">
			<table class="cbio-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Missing file', 'coding-bunny-image-optimizer-lite' ); ?></th>
						<th><?php esc_html_e( 'Found in', 'coding-bunny-image-optimizer-lite' ); ?></th>
						<th class="cbio-col-actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'coding-bunny-image-optimizer-lite' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<?php
						$data = is_array( $row['data'] ?? null ) ? $row['data'] : [];
						$url  = (string) ( $data['url'] ?? '' );
						if ( '' === $url ) {
							continue;
						}
						$rel     = ltrim( str_replace( $upload['baseurl'], '', $url ), '/' );
						$post_id = (int) ( $data['post_id'] ?? 0 );
						$source  = (string) ( $data['source'] ?? '' );
						$post    = $post_id ? get_post( $post_id ) : null;
						?>
						<tr>
							<td><?php echo $this->render_file_cell( $rel ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
							<td>
								<?php if ( 'media_library' === $source ) : ?>
									<span class="cbio-badge cbio-badge--danger"><?php esc_html_e( 'Media Library entry without file', 'coding-bunny-image-optimizer-lite' ); ?></span>
								<?php elseif ( $post ) : ?>
									<span class="cbio-file-name"><?php echo esc_html( get_the_title( $post ) ); ?></span>
									<span class="cbio-file-path"><?php echo esc_html( get_post_type_object( $post->post_type ) ? get_post_type_object( $post->post_type )->labels->singular_name : $post->post_type ); ?></span>
								<?php elseif ( '' !== $source ) : ?>
									<?php echo esc_html( $source ); ?>
								<?php else : ?>
									&ndash;
								<?php endif; ?>
							</td>
							<td class="cbio-col-actions">
								<?php if ( $post && get_edit_post_link( $post_id ) ) : ?>
									<a href="<?php echo esc_url( get_edit_post_link( $post_id ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Edit', 'coding-bunny-image-optimizer-lite' ); ?></a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
		$this->render_pagination( $total, self::PER_PAGE, $paged );
	}

	public function render_no_featured_images_tab() {
		$paged      = $this->get_paged();
		$total      = 0;
		$rows       = $this->get_items( 'missing_featured', self::PER_PAGE, $paged, $total );
		$scanned    = (bool) $this->get_last_scan( 'missing_featured' );
		$post_types = $this->missing_featured_scanner->get_all_public_post_types();

		if ( 0 === $total ) {
			$this->render_empty_state( $scanned, __( 'Every item has a featured image', 'coding-bunny-image-optimizer-lite' ), __( 'All your posts, pages and custom post types have a featured image.', 'coding-bunny-image-optimizer-lite' ) );
			return;
		}

		$this->render_stats(
			[
				[ 'value' => number_format_i18n( $total ), 'label' => __( 'Items without a featured image', 'coding-bunny-image-optimizer-lite' ), 'tone' => 'warning' ],
			]
		);
		if ( function_exists( 'cbio_is_module_loaded' ) && cbio_is_module_loaded( 'featured' ) ) {
			echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=cbio-featured' ) ) . '"><span class="dashicons dashicons-format-image" aria-hidden="true"></span> ' . esc_html__( 'Assign Featured Images Automatically', 'coding-bunny-image-optimizer-lite' ) . '</a></p>';
		}
		?>
		<div class="cbio-table-wrap">
			<table class="cbio-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Title', 'coding-bunny-image-optimizer-lite' ); ?></th>
						<th><?php esc_html_e( 'Type', 'coding-bunny-image-optimizer-lite' ); ?></th>
						<th><?php esc_html_e( 'Status', 'coding-bunny-image-optimizer-lite' ); ?></th>
						<th><?php esc_html_e( 'Author', 'coding-bunny-image-optimizer-lite' ); ?></th>
						<th class="cbio-col-date"><?php esc_html_e( 'Modified', 'coding-bunny-image-optimizer-lite' ); ?></th>
						<th class="cbio-col-actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'coding-bunny-image-optimizer-lite' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<?php
						$post_id = (int) ( $row['data']['post_id'] ?? $row['object_id'] ?? 0 );
						$post    = $post_id ? get_post( $post_id ) : null;
						if ( ! $post ) {
							continue;
						}
						$status = get_post_status_object( $post->post_status );
						$tone   = 'publish' === $post->post_status ? 'success' : 'muted';
						?>
						<tr>
							<td><span class="cbio-file-name"><?php echo esc_html( get_the_title( $post ) ? get_the_title( $post ) : __( '(no title)', 'coding-bunny-image-optimizer-lite' ) ); ?></span></td>
							<td><?php echo esc_html( $post_types[ $post->post_type ] ?? $post->post_type ); ?></td>
							<td><span class="cbio-badge cbio-badge--<?php echo esc_attr( $tone ); ?>"><?php echo esc_html( $status ? $status->label : $post->post_status ); ?></span></td>
							<td><?php echo esc_html( get_the_author_meta( 'display_name', (int) $post->post_author ) ); ?></td>
							<td class="cbio-col-date"><?php echo esc_html( get_the_modified_date( '', $post ) ); ?></td>
							<td class="cbio-col-actions">
								<?php if ( get_edit_post_link( $post_id ) ) : ?>
									<a href="<?php echo esc_url( get_edit_post_link( $post_id ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Edit', 'coding-bunny-image-optimizer-lite' ); ?></a>
								<?php endif; ?>
								<?php if ( 'publish' === $post->post_status ) : ?>
									<a href="<?php echo esc_url( get_permalink( $post ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View', 'coding-bunny-image-optimizer-lite' ); ?></a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
		$this->render_pagination( $total, self::PER_PAGE, $paged );
	}

	private function verify_post_action() {
		$this->init_scanners();
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'coding-bunny-image-optimizer-lite' ), '', [ 'response' => 403 ] );
		}
	}

	public function ajax_scan_step() {
		check_ajax_referer( 'cbic_scan_step', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'coding-bunny-image-optimizer-lite' ) ], 403 );
		}
		$this->init_scanners();
		$type    = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		$scanner = 'duplicate' === $type ? $this->duplicate_scanner : ( 'unused' === $type ? $this->unused_scanner : null );
		if ( ! $scanner ) {
			wp_send_json_error( [ 'message' => __( 'Unknown scan.', 'coding-bunny-image-optimizer-lite' ) ] );
		}
		if ( ! empty( $_POST['restart'] ) ) {
			$scanner->reset_scan_state();
		}
		wp_send_json_success( $scanner->scan_step( 8.0 ) );
	}

	public function handle_run_scan() {
		$this->verify_post_action();
		check_admin_referer( 'cbic_run_scan', 'cbic_run_scan_nonce' );
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'unused';
		if ( ! array_key_exists( $tab, $this->get_tabs() ) ) {
			$tab = 'unused';
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}

		$result = true;
		switch ( $tab ) {
			case 'unused':
				$result = $this->unused_scanner->run_unused_scan( [] );
				break;
			case 'duplicate':
				$result = $this->duplicate_scanner->run_duplicate_scan( true );
				break;
			case 'orphan':
				$result = $this->orphan_cleaner->run_orphan_scan( true );
				break;
			case 'missing':
				$this->missing_scanner->get_missing_images_cached( true );
				break;
			case 'nofeatured':
				$this->run_missing_featured_scan();
				break;
		}

		if ( is_wp_error( $result ) ) {
			set_transient( 'cbic_scan_error_' . get_current_user_id(), $result->get_error_message(), MINUTE_IN_SECONDS );
		}

		wp_safe_redirect( $this->tab_url( $tab ) );
		exit;
	}

	private function run_missing_featured_scan() {
		$post_types = array_keys( $this->missing_featured_scanner->get_all_public_post_types() );
		$ids        = $this->missing_featured_scanner->get_posts_without_featured_image(
			[
				'post_types'  => $post_types,
				'numberposts' => -1,
			]
		);
		$manager    = CBIC_DB_Manager::instance();
		$run_id     = $manager->start_run( 'missing_featured', [], null );
		$items      = [];
		foreach ( (array) $ids as $pid ) {
			$items[] = [
				'run_id'      => $run_id,
				'object_id'   => (int) $pid,
				'object_type' => 'post',
				'issue_type'  => 'missing_featured',
				'group_key'   => null,
				'data'        => [ 'post_id' => (int) $pid ],
			];
		}
		if ( ! empty( $items ) ) {
			$manager->bulk_insert_items( $items );
		}
		$manager->complete_run( $run_id, 'completed' );
		update_option( 'cbic_missing_featured_total_count', count( $items ) );
		update_option( 'cbic_missing_featured_last_scan', time() );
	}

	public function invalidate_missing_cache() {
		$this->init_scanners();
		if ( $this->missing_scanner ) {
			$this->missing_scanner->invalidate_cache();
		}
	}

	public function maybe_invalidate_option_cache( $option, $old, $value ) {
		if ( is_string( $value ) && preg_match( '/\.(jpg|jpeg|png|gif|webp|svg|avif)/i', $value ) ) {
			$this->invalidate_missing_cache();
		}
	}

	public function handle_clean_orphan_action() {
		$this->verify_post_action();
		check_admin_referer( 'cbic_clean_orphan_images', 'cbic_clean_orphan_images_nonce' );
		$deleted = 0;
		$files   = [];
		if ( ! empty( $_POST['orphan_files'] ) && is_array( $_POST['orphan_files'] ) ) {
			$files   = array_map( 'sanitize_text_field', wp_unslash( $_POST['orphan_files'] ) );
			$known   = [];
			foreach ( CBIC_DB_Manager::instance()->get_all_items( 'orphan', 100000 ) as $row ) {
				if ( ! empty( $row['data']['relative'] ) ) {
					$known[] = (string) $row['data']['relative'];
				}
			}
			$files   = array_values( array_intersect( $files, $known ) );
			$deleted = $this->orphan_cleaner->delete_orphan_thumbnail_files( $files );
		}
		if ( $deleted > 0 ) {
			$upload    = wp_get_upload_dir();
			$gone      = array_values(
				array_filter(
					$files,
					static function ( $rel ) use ( $upload ) {
						return ! is_file( trailingslashit( $upload['basedir'] ) . ltrim( $rel, '/\\' ) );
					}
				)
			);
			CBIC_DB_Manager::instance()->remove_items_by_data_value( 'orphan', 'relative', $gone );
		}
		wp_safe_redirect( $this->tab_url( 'orphan', [ 'deleted' => $deleted ] ) );
		exit;
	}

	public function handle_delete_unused_action() {
		$this->verify_post_action();
		check_admin_referer( 'cbic_delete_unused_images', 'cbic_delete_unused_images_nonce' );
		$deleted = 0;
		if ( ! empty( $_POST['unused_images'] ) && is_array( $_POST['unused_images'] ) ) {
			$ids     = array_values( array_filter( array_map( 'intval', wp_unslash( $_POST['unused_images'] ) ) ) );
			$known   = array_map( 'intval', wp_list_pluck( CBIC_DB_Manager::instance()->get_all_items( 'unused', 100000 ), 'object_id' ) );
			$ids     = array_values( array_intersect( $ids, $known ) );
			$deleted = $this->unused_scanner->delete_unused_attachments( $ids );
			$gone    = array_values(
				array_filter(
					$ids,
					static function ( $id ) {
						return ! get_post( $id );
					}
				)
			);
			CBIC_DB_Manager::instance()->remove_items_by_object( 'unused', $gone );
			CBIC_DB_Manager::instance()->remove_items_by_object( 'duplicate', $gone );
			CBIC_DB_Manager::instance()->prune_single_groups( 'duplicate' );
		}
		wp_safe_redirect( $this->tab_url( 'unused', [ 'deleted' => $deleted ] ) );
		exit;
	}

	public function handle_unused_settings() {
		$this->verify_post_action();
		check_admin_referer( 'cbic_update_unused_settings', 'cbic_update_unused_settings_nonce' );
		update_option( 'cbic_delete_product_images', isset( $_POST['delete_product_images'] ) ? '1' : '0' );
		update_option( 'cbic_delete_post_images', isset( $_POST['delete_post_images'] ) ? '1' : '0' );
		wp_safe_redirect( $this->tab_url( 'unused', [ 'settings_updated' => 1 ] ) );
		exit;
	}

	public function handle_delete_duplicate_action() {
		$this->verify_post_action();
		check_admin_referer( 'cbic_delete_duplicate_images', 'cbic_delete_duplicate_images_nonce' );
		$deleted = 0;
		$kept    = 0;
		if ( ! empty( $_POST['duplicate_images'] ) && is_array( $_POST['duplicate_images'] ) ) {
			$ids    = array_values( array_unique( array_filter( array_map( 'intval', wp_unslash( $_POST['duplicate_images'] ) ) ) ) );
			$groups = [];
			foreach ( CBIC_DB_Manager::instance()->get_all_items( 'duplicate', 100000 ) as $row ) {
				$key = $row['group_key'] ? $row['group_key'] : 'unknown';
				if ( ! empty( $row['data']['ID'] ) ) {
					$groups[ $key ][] = [
						'id'   => (int) $row['data']['ID'],
						'used' => ! empty( $row['data']['used_in'] ),
					];
				}
			}
			$known = [];
			foreach ( $groups as $group ) {
				$known = array_merge( $known, wp_list_pluck( $group, 'id' ) );
			}
			$ids = array_values( array_intersect( $ids, $known ) );
			foreach ( $groups as $group ) {
				$group_ids = wp_list_pluck( $group, 'id' );
				if ( count( array_intersect( $group_ids, $ids ) ) < count( $group_ids ) ) {
					continue;
				}
				usort(
					$group,
					static function ( $a, $b ) {
						if ( $a['used'] !== $b['used'] ) {
							return $a['used'] ? -1 : 1;
						}
						return $a['id'] - $b['id'];
					}
				);
				$keep_id = $group[0]['id'];
				$ids     = array_values( array_diff( $ids, [ $keep_id ] ) );
				$kept++;
			}
			if ( ! empty( $ids ) ) {
				$deleted = $this->duplicate_scanner->delete_duplicate_attachments( $ids, true );
				$gone    = array_values(
					array_filter(
						$ids,
						static function ( $id ) {
							return ! get_post( $id );
						}
					)
				);
				CBIC_DB_Manager::instance()->remove_items_by_object( 'duplicate', $gone );
				CBIC_DB_Manager::instance()->prune_single_groups( 'duplicate' );
				CBIC_DB_Manager::instance()->remove_items_by_object( 'unused', $gone );
			}
		}
		wp_safe_redirect( $this->tab_url( 'duplicate', [ 'deleted' => $deleted, 'kept' => $kept ] ) );
		exit;
	}
}

new CBIC_Image_Cleaner_Page();
