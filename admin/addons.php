<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function cbio_get_free_addons() {
	$addons = array(
		'image-cleaner'     => array(
			'name'        => __( 'Image Cleaner', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'Find and remove unused, orphaned, duplicate and missing images to keep your Media Library clean.', 'coding-bunny-image-optimizer-lite' ),
			'icon'        => 'dashicons-trash',
			'plugin_path' => 'coding-bunny-image-cleaner/coding-bunny-image-cleaner.php',
			'url'         => CBIO_GITHUB_URL . '?tab=repositories&q=image-cleaner',
		),
		'image-watermarker' => array(
			'name'        => __( 'Image Watermarker', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'Protect your images with custom watermarks using text or image overlays.', 'coding-bunny-image-optimizer-lite' ),
			'icon'        => 'dashicons-format-image',
			'plugin_path' => 'coding-bunny-image-watermarker/coding-bunny-image-watermarker.php',
			'url'         => CBIO_GITHUB_URL . '?tab=repositories&q=image-watermarker',
		),
		'image-protector'   => array(
			'name'        => __( 'Image Protector', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'Protect your images from unauthorized downloads and copies.', 'coding-bunny-image-optimizer-lite' ),
			'icon'        => 'dashicons-shield',
			'plugin_path' => 'coding-bunny-image-protector/coding-bunny-image-protector.php',
			'url'         => CBIO_GITHUB_URL . '?tab=repositories&q=image-protector',
		),
		'image-organizer'   => array(
			'name'        => __( 'Image Organizer', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'Organize your Media Library into folders quickly and easily.', 'coding-bunny-image-optimizer-lite' ),
			'icon'        => 'dashicons-category',
			'plugin_path' => 'coding-bunny-image-organizer/coding-bunny-image-organizer.php',
			'url'         => CBIO_GITHUB_URL . '?tab=repositories&q=image-organizer',
		),
	);

	return apply_filters( 'cbio_free_addons', $addons );
}

function cbio_addons_submenu() {
	add_submenu_page(
		'coding-bunny-image-optimizer',
		esc_html__( 'Free Add-ons', 'coding-bunny-image-optimizer-lite' ),
		esc_html__( 'Free Add-ons', 'coding-bunny-image-optimizer-lite' ),
		'manage_options',
		'cbio-addons',
		'cbio_addons_page'
	);
}
add_action( 'admin_menu', 'cbio_addons_submenu', 20 );

function cbio_get_addon_status( $plugin_path ) {
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	if ( is_plugin_active( $plugin_path ) ) {
		return 'active';
	}

	if ( file_exists( WP_PLUGIN_DIR . '/' . $plugin_path ) ) {
		return 'inactive';
	}

	return 'not-installed';
}

function cbio_render_addon_actions( $addon, $status ) {
	$plugin_path = $addon['plugin_path'];

	if ( 'active' === $status ) {
		if ( ! current_user_can( 'deactivate_plugin', $plugin_path ) ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'plugins.php?action=deactivate&plugin=' . rawurlencode( $plugin_path ) ), 'deactivate-plugin_' . $plugin_path );
		?>
		<a href="<?php echo esc_url( $url ); ?>" class="button button-secondary">
			<span class="dashicons dashicons-dismiss" aria-hidden="true"></span>
			<?php esc_html_e( 'Deactivate', 'coding-bunny-image-optimizer-lite' ); ?>
		</a>
		<?php
		return;
	}

	if ( 'inactive' === $status ) {
		if ( ! current_user_can( 'activate_plugin', $plugin_path ) ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $plugin_path ) ), 'activate-plugin_' . $plugin_path );
		?>
		<a href="<?php echo esc_url( $url ); ?>" class="button button-primary">
			<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
			<?php esc_html_e( 'Activate', 'coding-bunny-image-optimizer-lite' ); ?>
		</a>
		<?php
		return;
	}
	?>
	<a href="<?php echo esc_url( $addon['url'] ); ?>" class="button button-primary" target="_blank" rel="noopener noreferrer">
		<span class="dashicons dashicons-download" aria-hidden="true"></span>
		<?php esc_html_e( 'Download from GitHub', 'coding-bunny-image-optimizer-lite' ); ?>
	</a>
	<?php
}

function cbio_addons_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$status_labels = array(
		'active'        => __( 'Active', 'coding-bunny-image-optimizer-lite' ),
		'inactive'      => __( 'Inactive', 'coding-bunny-image-optimizer-lite' ),
		'not-installed' => __( 'Not installed', 'coding-bunny-image-optimizer-lite' ),
	);
	?>
	<div class="wrap cbio-wrap cbio-dashboard">
		<?php cbio_render_admin_header(); ?>

		<div class="cbio-layout">
			<?php cbio_render_sidebar( 'addons' ); ?>

			<div class="cbio-main cbio-addons-content">
				<div class="cbio-info">
					<?php esc_html_e( 'Extend Image Optimizer with these free add-ons. Download them from GitHub, upload them from Plugins > Add New > Upload Plugin, then activate them here.', 'coding-bunny-image-optimizer-lite' ); ?>
				</div>

				<div class="cbio-addons-grid">
					<?php foreach ( cbio_get_free_addons() as $addon ) : ?>
						<?php $status = cbio_get_addon_status( $addon['plugin_path'] ); ?>
						<div class="cbio-addon-card cbio-addon-card--<?php echo esc_attr( $status ); ?>">
							<div class="cbio-addon-card-header">
								<span class="dashicons <?php echo esc_attr( $addon['icon'] ); ?> cbio-addon-icon" aria-hidden="true"></span>
								<h3><?php echo esc_html( $addon['name'] ); ?></h3>
								<span class="cbio-addon-status cbio-status-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $status_labels[ $status ] ); ?></span>
							</div>
							<p class="cbio-addon-description"><?php echo esc_html( $addon['description'] ); ?></p>
							<div class="cbio-addon-actions">
								<?php cbio_render_addon_actions( $addon, $status ); ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
	</div>
	<?php
}
