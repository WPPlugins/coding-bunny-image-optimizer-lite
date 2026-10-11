<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CBIO_MODULES_OPTION', 'cbio_active_modules' );

function cbio_get_module_registry() {
	return array(
		'cleaner'     => array(
			'file'          => 'modules/cleaner/module.php',
			'icon'          => 'dashicons-trash',
			'url'           => 'admin.php?page=coding-bunny-image-cleaner',
			'menu_slug'     => 'coding-bunny-image-cleaner',
			'legacy_plugin' => 'coding-bunny-image-cleaner/coding-bunny-image-cleaner.php',
			'legacy_class'  => 'CodingBunnyImageCleaner',
			'activate'      => 'cbio_cleaner_module_activate',
			'deactivate'    => 'cbio_cleaner_module_deactivate',
		),
		'watermarker' => array(
			'file'          => 'modules/watermarker/module.php',
			'icon'          => 'dashicons-format-image',
			'url'           => 'admin.php?page=coding-bunny-image-watermark',
			'menu_slug'     => 'coding-bunny-image-watermark',
			'legacy_plugin' => 'coding-bunny-image-watermarker/coding-bunny-image-watermarker.php',
			'legacy_class'  => 'CBIW_Image_Watermarker',
			'activate'      => '',
			'deactivate'    => '',
		),
		'organizer'   => array(
			'file'          => 'modules/organizer/module.php',
			'icon'          => 'dashicons-category',
			'url'           => 'upload.php',
			'menu_slug'     => '',
			'legacy_plugin' => 'coding-bunny-image-organizer/coding-bunny-image-organizer.php',
			'legacy_class'  => 'CodingBunny_Image_Organizer',
			'activate'      => 'cbio_organizer_module_activate',
			'deactivate'    => '',
		),
		'protector'   => array(
			'file'          => 'modules/protector/module.php',
			'icon'          => 'dashicons-shield',
			'url'           => 'admin.php?page=coding-bunny-image-protector',
			'menu_slug'     => 'coding-bunny-image-protector',
			'legacy_plugin' => 'coding-bunny-image-protector/coding-bunny-image-protector.php',
			'legacy_class'  => 'CBIP_Image_Protector',
			'activate'      => '',
			'deactivate'    => '',
		),
		'replacer'    => array(
			'file'          => 'modules/replacer/module.php',
			'icon'          => 'dashicons-controls-repeat',
			'url'           => 'upload.php?mode=list',
			'menu_slug'     => '',
			'legacy_plugin' => '',
			'legacy_class'  => '',
			'activate'      => '',
			'deactivate'    => '',
		),
		'regenerator' => array(
			'file'          => 'modules/regenerator/module.php',
			'icon'          => 'dashicons-image-crop',
			'url'           => 'admin.php?page=cbio-regenerate',
			'menu_slug'     => 'cbio-regenerate',
			'legacy_plugin' => '',
			'legacy_class'  => '',
			'activate'      => '',
			'deactivate'    => '',
		),
		'renamer'     => array(
			'file'          => 'modules/renamer/module.php',
			'icon'          => 'dashicons-editor-spellcheck',
			'url'           => 'admin.php?page=cbio-renamer',
			'menu_slug'     => 'cbio-renamer',
			'legacy_plugin' => '',
			'legacy_class'  => '',
			'activate'      => '',
			'deactivate'    => '',
		),
		'usage'       => array(
			'file'          => 'modules/usage/module.php',
			'icon'          => 'dashicons-admin-links',
			'url'           => 'upload.php',
			'menu_slug'     => '',
			'legacy_plugin' => '',
			'legacy_class'  => '',
			'activate'      => '',
			'deactivate'    => '',
		),
		'svg'         => array(
			'file'          => 'modules/svg/module.php',
			'icon'          => 'dashicons-art',
			'url'           => 'upload.php',
			'menu_slug'     => '',
			'legacy_plugin' => '',
			'legacy_class'  => '',
			'activate'      => '',
			'deactivate'    => '',
		),
		'transfer' => array(
			'file'          => 'modules/transfer/module.php',
			'icon'          => 'dashicons-migrate',
			'url'           => 'admin.php?page=cbio-transfer',
			'menu_slug'     => 'cbio-transfer',
			'legacy_plugin' => '',
			'legacy_class'  => '',
			'activate'      => '',
			'deactivate'    => '',
		),
		'dupcheck' => array(
			'file'          => 'modules/dupcheck/module.php',
			'icon'          => 'dashicons-images-alt',
			'url'           => 'upload.php',
			'menu_slug'     => '',
			'legacy_plugin' => '',
			'legacy_class'  => '',
			'activate'      => '',
			'deactivate'    => 'cbio_dupcheck_module_deactivate',
		),
		'external' => array(
			'file'          => 'modules/external/module.php',
			'icon'          => 'dashicons-admin-site',
			'url'           => 'admin.php?page=cbio-external',
			'menu_slug'     => 'cbio-external',
			'legacy_plugin' => '',
			'legacy_class'  => '',
			'activate'      => '',
			'deactivate'    => '',
		),
		'rules' => array(
			'file'          => 'modules/rules/module.php',
			'icon'          => 'dashicons-upload',
			'url'           => 'admin.php?page=cbio-upload-rules',
			'menu_slug'     => 'cbio-upload-rules',
			'legacy_plugin' => '',
			'legacy_class'  => '',
			'activate'      => '',
			'deactivate'    => '',
		),
		'featured' => array(
			'file'          => 'modules/featured/module.php',
			'icon'          => 'dashicons-format-image',
			'url'           => 'admin.php?page=cbio-featured',
			'menu_slug'     => 'cbio-featured',
			'legacy_plugin' => '',
			'legacy_class'  => '',
			'activate'      => '',
			'deactivate'    => '',
		),
	);
}

function cbio_get_module_labels() {
	return array(
		'cleaner'     => array(
			'name'        => __( 'Image Cleaner', 'coding-bunny-image-optimizer-lite' ),
			'menu'        => __( 'Cleaner', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'Find and remove unused, orphaned, duplicate and missing images to keep your Media Library clean.', 'coding-bunny-image-optimizer-lite' ),
			'note'        => __( 'Scan results are kept when the extension is turned off.', 'coding-bunny-image-optimizer-lite' ),
		),
		'watermarker' => array(
			'name'        => __( 'Image Watermarker', 'coding-bunny-image-optimizer-lite' ),
			'menu'        => __( 'Watermarker', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'Protect your images with custom watermarks using text or image overlays.', 'coding-bunny-image-optimizer-lite' ),
			'note'        => __( 'Turning the extension off does not remove watermarks already applied. Use "Restore Original Images" first if needed.', 'coding-bunny-image-optimizer-lite' ),
		),
		'organizer'   => array(
			'name'        => __( 'Image Organizer', 'coding-bunny-image-optimizer-lite' ),
			'menu'        => __( 'Organizer', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'Organize your Media Library into folders quickly and easily.', 'coding-bunny-image-optimizer-lite' ),
			'note'        => __( 'Categories are kept when the extension is turned off.', 'coding-bunny-image-optimizer-lite' ),
		),
		'protector'   => array(
			'name'        => __( 'Image Protector', 'coding-bunny-image-optimizer-lite' ),
			'menu'        => __( 'Protector', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'Protect your images from unauthorized downloads and copies.', 'coding-bunny-image-optimizer-lite' ),
			'note'        => __( 'While the extension is off, images are not protected. The list of protected images is kept.', 'coding-bunny-image-optimizer-lite' ),
		),
		'replacer'    => array(
			'name'        => __( 'Image Replacer', 'coding-bunny-image-optimizer-lite' ),
			'menu'        => __( 'Replacer', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'Replace the file of an image while keeping its ID, title, alt text and links. Use "Replace image" in the Media Library.', 'coding-bunny-image-optimizer-lite' ),
			'note'        => __( 'Replaced images keep working when the extension is turned off.', 'coding-bunny-image-optimizer-lite' ),
		),
		'regenerator' => array(
			'name'        => __( 'Regenerate Thumbnails', 'coding-bunny-image-optimizer-lite' ),
			'menu'        => __( 'Thumbnails', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'Create the thumbnails of your images again after changing theme or image sizes, and delete the sizes you no longer use.', 'coding-bunny-image-optimizer-lite' ),
			'note'        => __( 'Thumbnails already created are kept when the extension is turned off.', 'coding-bunny-image-optimizer-lite' ),
		),
		'renamer'     => array(
			'name'        => __( 'SEO File Names', 'coding-bunny-image-optimizer-lite' ),
			'menu'        => __( 'File Names', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'Give images descriptive file names on upload, one by one or in bulk, and update their links automatically.', 'coding-bunny-image-optimizer-lite' ),
			'note'        => __( 'Renamed files keep their new names when the extension is turned off.', 'coding-bunny-image-optimizer-lite' ),
		),
		'usage'       => array(
			'name'        => __( 'Where Used', 'coding-bunny-image-optimizer-lite' ),
			'menu'        => __( 'Where Used', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'See in the image details where each image is used: posts, pages, products, galleries, categories and site settings.', 'coding-bunny-image-optimizer-lite' ),
			'note'        => __( 'Nothing is stored: the list is calculated when you open an image.', 'coding-bunny-image-optimizer-lite' ),
		),
		'svg'         => array(
			'name'        => __( 'Safe SVG', 'coding-bunny-image-optimizer-lite' ),
			'menu'        => __( 'SVG', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'Upload SVG logos and icons. Every file is cleaned of scripts and dangerous code before it is saved.', 'coding-bunny-image-optimizer-lite' ),
			'note'        => __( 'Only administrators and editors can upload SVG files. Files already uploaded stay in the Media Library when the extension is turned off.', 'coding-bunny-image-optimizer-lite' ),
		),
		'transfer' => array(
			'name'        => __( 'Settings Import/Export', 'coding-bunny-image-optimizer-lite' ),
			'menu'        => __( 'Import / Export', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'Copy all the plugin settings, including the watermark image, from one site to another with a single file.', 'coding-bunny-image-optimizer-lite' ),
			'note'        => __( 'Your settings are not changed when the extension is turned off.', 'coding-bunny-image-optimizer-lite' ),
		),
		'dupcheck' => array(
			'name'        => __( 'Duplicate Check', 'coding-bunny-image-optimizer-lite' ),
			'menu'        => __( 'Duplicate Check', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'Stop the upload of images that are already in the Media Library and suggest using the existing one.', 'coding-bunny-image-optimizer-lite' ),
			'note'        => __( 'Existing images are indexed in the background, a few at a time.', 'coding-bunny-image-optimizer-lite' ),
		),
		'external' => array(
			'name'        => __( 'External Images Import', 'coding-bunny-image-optimizer-lite' ),
			'menu'        => __( 'External Images', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'Find images loaded from other websites in your content and import them into the Media Library, updating the links.', 'coding-bunny-image-optimizer-lite' ),
			'note'        => __( 'Imported images stay in the Media Library when the extension is turned off.', 'coding-bunny-image-optimizer-lite' ),
		),
		'rules' => array(
			'name'        => __( 'Upload Rules', 'coding-bunny-image-optimizer-lite' ),
			'menu'        => __( 'Upload Rules', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'Set a maximum file size, minimum dimensions and the allowed formats for uploaded images.', 'coding-bunny-image-optimizer-lite' ),
			'note'        => __( 'No rules are applied while the extension is turned off.', 'coding-bunny-image-optimizer-lite' ),
		),
		'featured' => array(
			'name'        => __( 'Auto Featured Image', 'coding-bunny-image-optimizer-lite' ),
			'menu'        => __( 'Featured Images', 'coding-bunny-image-optimizer-lite' ),
			'description' => __( 'Give a featured image to posts without one, using the first image in the content, a YouTube thumbnail or a default image. On publish and in bulk.', 'coding-bunny-image-optimizer-lite' ),
			'note'        => __( 'Featured images already assigned are kept when the extension is turned off.', 'coding-bunny-image-optimizer-lite' ),
		),
	);
}

function cbio_get_active_modules() {
	$active = get_option( CBIO_MODULES_OPTION, false );

	if ( false === $active ) {
		$active = cbio_migrate_legacy_addons();
	}

	return array_values( array_intersect( array_keys( cbio_get_module_registry() ), (array) $active ) );
}

function cbio_is_module_active( $slug ) {
	return in_array( $slug, cbio_get_active_modules(), true );
}

function cbio_get_active_legacy_plugins() {
	$plugins = (array) get_option( 'active_plugins', array() );

	if ( is_multisite() ) {
		$plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}

	return $plugins;
}

function cbio_migrate_legacy_addons() {
	$plugins = cbio_get_active_legacy_plugins();
	$active  = array();

	foreach ( cbio_get_module_registry() as $slug => $module ) {
		if ( in_array( $module['legacy_plugin'], $plugins, true ) ) {
			$active[] = $slug;
		}
	}

	update_option( CBIO_MODULES_OPTION, $active, true );

	return $active;
}

function cbio_loaded_modules( $slug = null ) {
	static $loaded = array();

	if ( null !== $slug ) {
		$loaded[ $slug ] = true;
	}

	return $loaded;
}

function cbio_is_module_loaded( $slug ) {
	return isset( cbio_loaded_modules()[ $slug ] );
}

function cbio_is_legacy_addon_loaded( $slug ) {
	$registry = cbio_get_module_registry();

	return isset( $registry[ $slug ] ) && class_exists( $registry[ $slug ]['legacy_class'], false );
}

function cbio_require_module( $slug ) {
	if ( cbio_is_module_loaded( $slug ) ) {
		return true;
	}

	$registry = cbio_get_module_registry();

	if ( ! isset( $registry[ $slug ] ) || cbio_is_legacy_addon_loaded( $slug ) ) {
		return false;
	}

	$file = CBIO_PLUGIN_DIR . $registry[ $slug ]['file'];

	if ( ! file_exists( $file ) ) {
		return false;
	}

	require_once $file;
	cbio_loaded_modules( $slug );

	return true;
}

function cbio_load_modules() {
	foreach ( cbio_get_active_modules() as $slug ) {
		cbio_require_module( $slug );
	}
}
add_action( 'plugins_loaded', 'cbio_load_modules', 1 );

function cbio_run_module_callback( $slug, $type ) {
	$registry = cbio_get_module_registry();
	$callback = isset( $registry[ $slug ][ $type ] ) ? $registry[ $slug ][ $type ] : '';

	if ( '' !== $callback && is_callable( $callback ) ) {
		call_user_func( $callback );
	}
}

function cbio_deactivate_legacy_addons() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$active      = cbio_get_active_modules();
	$deactivated = array();

	foreach ( cbio_get_module_registry() as $slug => $module ) {
		if ( ! is_plugin_active( $module['legacy_plugin'] ) ) {
			continue;
		}

		$network_wide = is_multisite() && is_plugin_active_for_network( $module['legacy_plugin'] );
		deactivate_plugins( $module['legacy_plugin'], true, $network_wide );

		$deactivated[] = $slug;

		if ( ! in_array( $slug, $active, true ) ) {
			$active[] = $slug;
		}
	}

	if ( empty( $deactivated ) ) {
		return;
	}

	update_option( CBIO_MODULES_OPTION, $active, true );
	set_transient( 'cbio_legacy_addons_deactivated', $deactivated, 10 * MINUTE_IN_SECONDS );
}
add_action( 'admin_init', 'cbio_deactivate_legacy_addons', 1 );

function cbio_legacy_addons_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	$deactivated = get_transient( 'cbio_legacy_addons_deactivated' );

	if ( empty( $deactivated ) || ! is_array( $deactivated ) ) {
		return;
	}

	delete_transient( 'cbio_legacy_addons_deactivated' );

	$labels = cbio_get_module_labels();
	$names  = array();

	foreach ( $deactivated as $slug ) {
		if ( isset( $labels[ $slug ] ) ) {
			$names[] = $labels[ $slug ]['name'];
		}
	}

	if ( empty( $names ) ) {
		return;
	}
	?>
	<div class="notice notice-success is-dismissible">
		<p>
			<?php
			echo wp_kses_post(
				sprintf(
					/* translators: 1: comma-separated list of add-on names, 2: URL of the Modules page. */
					__( '%1$s are now built into CodingBunny Image Optimizer as extensions. The separate add-on plugins have been deactivated and the extensions turned on, with all your settings kept. You can safely delete the old add-ons from the Plugins page. <a href="%2$s">Manage extensions</a>', 'coding-bunny-image-optimizer-lite' ),
					esc_html( implode( ', ', $names ) ),
					esc_url( admin_url( 'admin.php?page=cbio-extensions' ) )
				)
			);
			?>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'cbio_legacy_addons_notice' );

function cbio_modules_submenu() {
	add_submenu_page(
		'coding-bunny-image-optimizer',
		esc_html__( 'Extensions', 'coding-bunny-image-optimizer-lite' ),
		esc_html__( 'Extensions', 'coding-bunny-image-optimizer-lite' ),
		'manage_options',
		'cbio-extensions',
		'cbio_modules_page'
	);
}
add_action( 'admin_menu', 'cbio_modules_submenu', 20 );

function cbio_save_modules() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to change the extensions.', 'coding-bunny-image-optimizer-lite' ) );
	}

	check_admin_referer( 'cbio_save_modules', 'cbio_modules_nonce' );

	$registry  = cbio_get_module_registry();
	$requested = isset( $_POST['cbio_modules'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['cbio_modules'] ) ) : array();
	$requested = array_values( array_intersect( array_keys( $registry ), $requested ) );
	$current   = cbio_get_active_modules();

	foreach ( array_diff( $current, $requested ) as $slug ) {
		cbio_run_module_callback( $slug, 'deactivate' );
	}

	update_option( CBIO_MODULES_OPTION, $requested, true );

	foreach ( array_diff( $requested, $current ) as $slug ) {
		if ( cbio_require_module( $slug ) ) {
			cbio_run_module_callback( $slug, 'activate' );
		}
	}

	wp_safe_redirect(
		add_query_arg(
			array(
				'page'                 => 'cbio-extensions',
				'cbio_extensions_updated' => '1',
			),
			admin_url( 'admin.php' )
		)
	);
	exit;
}
add_action( 'admin_post_cbio_save_modules', 'cbio_save_modules' );

function cbio_render_module_nav( $current, $item_class, $active_class ) {
	$registry = cbio_get_module_registry();
	$labels   = cbio_get_module_labels();

	foreach ( cbio_get_active_modules() as $slug ) {
		if ( $slug === $current || '' === $registry[ $slug ]['menu_slug'] || ! cbio_is_module_loaded( $slug ) ) {
			continue;
		}
		?>
		<a class="<?php echo esc_attr( $item_class ); ?>" href="<?php echo esc_url( admin_url( $registry[ $slug ]['url'] ) ); ?>">
			<span class="dashicons <?php echo esc_attr( $registry[ $slug ]['icon'] ); ?>" aria-hidden="true"></span>
			<span class="cbio-sidebar-label"><?php echo esc_html( $labels[ $slug ]['menu'] ); ?></span>
		</a>
		<?php
	}

	$is_active = ( 'modules' === $current );
	?>
	<a class="<?php echo esc_attr( $item_class . ( $is_active ? ' ' . $active_class : '' ) ); ?>"
		href="<?php echo esc_url( admin_url( 'admin.php?page=cbio-extensions' ) ); ?>"
		aria-current="<?php echo $is_active ? 'page' : 'false'; ?>">
		<span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span>
		<span class="cbio-sidebar-label"><?php esc_html_e( 'Manage Extensions', 'coding-bunny-image-optimizer-lite' ); ?></span>
	</a>
	<?php
}

function cbio_modules_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$registry = cbio_get_module_registry();
	$labels   = cbio_get_module_labels();
	$active   = cbio_get_active_modules();
	$updated  = isset( $_GET['cbio_extensions_updated'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	?>
	<div class="wrap cbio-wrap cbio-dashboard">
		<?php cbio_render_admin_header(); ?>

		<div class="cbio-layout">
			<?php cbio_render_sidebar( 'modules' ); ?>

			<div class="cbio-main cbio-modules-content">
				<?php if ( $updated ) : ?>
					<div class="notice notice-success is-dismissible">
						<p><?php esc_html_e( 'Extensions updated.', 'coding-bunny-image-optimizer-lite' ); ?></p>
					</div>
				<?php endif; ?>

				<div class="cbio-info">
					<?php esc_html_e( 'Turn on only the extensions you need. Extensions that are off are not loaded at all, so they do not slow down your site.', 'coding-bunny-image-optimizer-lite' ); ?>
				</div>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="cbio_save_modules" />
					<?php wp_nonce_field( 'cbio_save_modules', 'cbio_modules_nonce' ); ?>

					<?php
					$sections = array();
					$placed   = array();
					foreach ( cbio_sidebar_groups() as $group_id => $group ) {
						$slugs = array_values( array_intersect( array_merge( $group['modules'], $group['more'] ?? array() ), array_keys( $registry ) ) );
						if ( $slugs ) {
							$sections[ $group_id ] = array( 'label' => $group['label'], 'icon' => $group['icon'], 'slugs' => $slugs );
							$placed                = array_merge( $placed, $slugs );
						}
					}
					$others = array_values( array_diff( array_keys( $registry ), $placed ) );
					if ( $others ) {
						$sections['other'] = array( 'label' => __( 'Other', 'coding-bunny-image-optimizer-lite' ), 'icon' => 'dashicons-admin-plugins', 'slugs' => $others );
					}
					?>
					<?php foreach ( $sections as $section ) : ?>
						<h2 class="cbio-tool-title cbio-modules-section">
							<span class="dashicons <?php echo esc_attr( $section['icon'] ); ?>" aria-hidden="true"></span>
							<?php echo esc_html( $section['label'] ); ?>
						</h2>
						<div class="cbio-modules-grid">
						<?php foreach ( $section['slugs'] as $slug ) : ?>
							<?php $module = $registry[ $slug ]; ?>
							<?php
							$is_on  = in_array( $slug, $active, true );
							$status = $is_on ? 'active' : 'inactive';
							$field  = 'cbio-module-' . $slug;
							?>
							<div class="cbio-module-card cbio-module-card--<?php echo esc_attr( $status ); ?>">
								<div class="cbio-module-card-header">
									<span class="dashicons <?php echo esc_attr( $module['icon'] ); ?> cbio-module-icon" aria-hidden="true"></span>
									<h3><?php echo esc_html( $labels[ $slug ]['name'] ); ?></h3>
									<span class="cbio-badge cbio-badge--<?php echo $is_on ? 'success' : 'danger'; ?>">
										<?php echo $is_on ? esc_html__( 'Active', 'coding-bunny-image-optimizer-lite' ) : esc_html__( 'Inactive', 'coding-bunny-image-optimizer-lite' ); ?>
									</span>
								</div>
								<p class="cbio-module-description"><?php echo esc_html( $labels[ $slug ]['description'] ); ?></p>
								<p class="cbio-module-note"><?php echo esc_html( $labels[ $slug ]['note'] ); ?></p>
								<div class="cbio-module-actions">
									<label class="cbio-toggle-label" for="<?php echo esc_attr( $field ); ?>">
										<input type="checkbox" class="cbio-toggle" id="<?php echo esc_attr( $field ); ?>" name="cbio_modules[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $is_on ); ?> />
										<span class="cbio-slider"></span>
										<span><?php esc_html_e( 'Enable extension', 'coding-bunny-image-optimizer-lite' ); ?></span>
									</label>
									<?php if ( $is_on && cbio_is_module_loaded( $slug ) ) : ?>
										<a href="<?php echo esc_url( admin_url( $module['url'] ) ); ?>" class="button button-secondary">
											<?php esc_html_e( 'Open', 'coding-bunny-image-optimizer-lite' ); ?>
										</a>
									<?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
						</div>
					<?php endforeach; ?>

					<?php submit_button( esc_html__( 'Save Extensions', 'coding-bunny-image-optimizer-lite' ) ); ?>
				</form>
			</div>
		</div>
	</div>
	<?php
}

function cbio_render_tool_sidebar( $page, $icon, $label, $module ) {
	cbio_render_sidebar( $module );
}
