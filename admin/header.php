<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CBIO_SPONSOR_URL', 'https://github.com/sponsors/CodingBunnyDev' );

function cbio_render_admin_header() {
	$logo_file = dirname( CBIO_PLUGIN_FILE ) . '/assets/images/cbio-logo.svg';
	$logo_url  = file_exists( $logo_file ) ? plugins_url( 'assets/images/cbio-logo.svg', CBIO_PLUGIN_FILE ) : '';
	?>
	<h1 class="screen-reader-text"><?php esc_html_e( 'CodingBunny Image Optimizer', 'coding-bunny-image-optimizer-lite' ); ?></h1>
	<div class="cbio-header">
		<div class="cbio-header-left">
			<?php if ( '' !== $logo_url ) : ?>
				<img src="<?php echo esc_url( $logo_url ); ?>"
					alt="<?php esc_attr_e( 'CodingBunny logo', 'coding-bunny-image-optimizer-lite' ); ?>"
					class="cbio-logo" />
			<?php else : ?>
				<div class="cbio-logo-fallback"><?php esc_html_e( 'CodingBunny', 'coding-bunny-image-optimizer-lite' ); ?></div>
			<?php endif; ?>
			<div class="cbio-title">
				<p>
					<?php esc_html_e( 'CodingBunny Image Optimizer', 'coding-bunny-image-optimizer-lite' ); ?>
					<span class="cbio-version">v<?php echo esc_html( CBIO_VERSION ); ?></span>
				</p>
			</div>
		</div>
		<div class="cbio-header-right">
			<a class="cbio-sponsor-link" href="<?php echo esc_url( CBIO_SPONSOR_URL ); ?>" target="_blank" rel="noopener">
				<span class="dashicons dashicons-heart" aria-hidden="true"></span>
				<?php esc_html_e( 'Love this plugin? Support the development', 'coding-bunny-image-optimizer-lite' ); ?>
			</a>
		</div>
	</div>
	<?php
}

function cbio_get_settings_tabs() {
	return array(
		'conversion' => array(
			'label'   => __( 'Conversion', 'coding-bunny-image-optimizer-lite' ),
			'icon'    => 'dashicons-update',
			'option'  => 'cbio_enable_conversion',
			'default' => '1',
		),
		'resizing'   => array(
			'label'   => __( 'Resizing', 'coding-bunny-image-optimizer-lite' ),
			'icon'    => 'dashicons-editor-contract',
			'option'  => 'cbio_enable_resize',
			'default' => '1',
		),
		'sizes'      => array(
			'label'   => __( 'Image Sizes', 'coding-bunny-image-optimizer-lite' ),
			'icon'    => 'dashicons-forms',
		),
		'bulk'       => array(
			'label'   => __( 'Bulk Optimization', 'coding-bunny-image-optimizer-lite' ),
			'icon'    => 'dashicons-images-alt2',
		),
		'alttext'    => array(
			'label'   => __( 'Alternative Text', 'coding-bunny-image-optimizer-lite' ),
			'icon'    => 'dashicons-editor-spellcheck',
			'option'  => 'cbio_enable_auto_alt_text',
			'default' => '0',
		),
		'lazy'       => array(
			'label'   => __( 'Lazy Load & Preload', 'coding-bunny-image-optimizer-lite' ),
			'icon'    => 'dashicons-dashboard',
			'option'  => 'cbio_enable_lazyload',
			'default' => '0',
		),
	);
}

function cbio_get_environment_info() {
	$has_imagick = extension_loaded( 'imagick' ) && class_exists( 'Imagick' );
	$has_gd      = extension_loaded( 'gd' ) && function_exists( 'gd_info' );
	$gd_info     = $has_gd ? gd_info() : array();

	$webp = false;
	$avif = false;

	if ( $has_imagick ) {
		$webp = ! empty( Imagick::queryFormats( 'WEBP' ) );
		$avif = ! empty( Imagick::queryFormats( 'AVIF' ) );
	}

	if ( ! $webp && ! empty( $gd_info['WebP Support'] ) ) {
		$webp = true;
	}

	if ( ! $avif && ! empty( $gd_info['AVIF Support'] ) ) {
		$avif = true;
	}

	if ( $has_imagick ) {
		$library = 'Imagick';
	} elseif ( $has_gd ) {
		$library = 'GD';
	} else {
		$library = '';
	}

	return array(
		'library' => $library,
		'webp'    => $webp,
		'avif'    => $avif,
		'format'  => (string) get_option( 'cbio_convert_format', 'webp' ),
		'method'  => (string) get_option( 'cbio_convert_method', 'server' ),
	);
}

function cbio_render_sidebar_info_row( $icon, $label, $value, $is_off = false ) {
	?>
	<li class="cbio-info-row">
		<span class="dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
		<span class="cbio-info-content">
			<span class="cbio-info-label"><?php echo esc_html( $label ); ?></span>
			<span class="cbio-info-value<?php echo $is_off ? ' cbio-info-value--off' : ''; ?>"><?php echo esc_html( $value ); ?></span>
		</span>
	</li>
	<?php
}

function cbio_sidebar_groups() {
	return array(
		'cleanup'    => array(
			'label'   => __( 'Cleanup', 'coding-bunny-image-optimizer-lite' ),
			'icon'    => 'dashicons-trash',
			'modules' => array( 'cleaner', 'regenerator' ),
			'more'    => array( 'usage', 'dupcheck' ),
		),
		'protection' => array(
			'label'   => __( 'Protection', 'coding-bunny-image-optimizer-lite' ),
			'icon'    => 'dashicons-shield',
			'modules' => array( 'watermarker', 'protector' ),
			'more'    => array(),
		),
		'files'      => array(
			'label'   => __( 'File Management', 'coding-bunny-image-optimizer-lite' ),
			'icon'    => 'dashicons-media-default',
			'modules' => array( 'featured', 'renamer', 'external', 'rules' ),
			'more'    => array( 'organizer', 'replacer', 'svg' ),
		),
		'tools'      => array(
			'label'   => __( 'Tools', 'coding-bunny-image-optimizer-lite' ),
			'icon'    => 'dashicons-admin-tools',
			'modules' => array( 'transfer' ),
			'more'    => array(),
		),
	);
}

function cbio_sidebar_link( $url, $icon, $label, $active, $badge = '', $badge_class = 'cbio-tab-status', $extra_class = '' ) {
	?>
	<a class="cbio-sidebar-item<?php echo $active ? ' cbio-sidebar-item--active' : ''; ?><?php echo $extra_class ? ' ' . esc_attr( $extra_class ) : ''; ?>"
		href="<?php echo esc_url( $url ); ?>"
		aria-current="<?php echo $active ? 'page' : 'false'; ?>">
		<span class="dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
		<span class="cbio-sidebar-label"><?php echo esc_html( $label ); ?></span>
		<?php if ( '' !== (string) $badge ) : ?>
			<span class="cbio-sidebar-badges"><span class="<?php echo esc_attr( $badge_class ); ?>"><?php echo esc_html( (string) $badge ); ?></span></span>
		<?php endif; ?>
	</a>
	<?php
}

function cbio_sidebar_group_open( $id, $icon, $label, $open ) {
	?>
	<div class="cbio-nav-group<?php echo $open ? ' is-open' : ''; ?>" data-group="<?php echo esc_attr( $id ); ?>">
		<button type="button" class="cbio-sidebar-group cbio-nav-toggle" aria-expanded="<?php echo $open ? 'true' : 'false'; ?>">
			<span class="dashicons <?php echo esc_attr( $icon ); ?> cbio-sidebar-group-icon" aria-hidden="true"></span>
			<span class="cbio-sidebar-group-label"><?php echo esc_html( $label ); ?></span>
			<span class="dashicons dashicons-arrow-down-alt2 cbio-nav-caret" aria-hidden="true"></span>
		</button>
		<div class="cbio-nav-items">
	<?php
}

function cbio_sidebar_group_close() {
	echo '</div></div>';
}

function cbio_render_sidebar( $current ) {
	$current      = (string) $current;
	$tabs         = cbio_get_settings_tabs();
	$is_optimizer = isset( $tabs[ $current ] );
	$registry     = function_exists( 'cbio_get_module_registry' ) ? cbio_get_module_registry() : array();
	$labels       = function_exists( 'cbio_get_module_labels' ) ? cbio_get_module_labels() : array();
	$active       = function_exists( 'cbio_get_active_modules' ) ? cbio_get_active_modules() : array();
	$current_mod  = strtok( $current, ':' );
	$current_item = ( false !== strpos( $current, ':' ) ) ? substr( $current, strpos( $current, ':' ) + 1 ) : '';
	$current_lbl  = '';
	?>
	<nav class="cbio-sidebar cbio-nav" aria-label="<?php esc_attr_e( 'Plugin sections', 'coding-bunny-image-optimizer-lite' ); ?>">
		<button type="button" class="cbio-nav-mobile-toggle" aria-expanded="false">
			<span class="dashicons dashicons-menu-alt" aria-hidden="true"></span>
			<span class="cbio-nav-mobile-label"></span>
			<span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
		</button>
		<div class="cbio-nav-body">
		<?php if ( $is_optimizer ) : ?>
			<?php
			$env       = cbio_get_environment_info();
			$yes       = __( 'Supported', 'coding-bunny-image-optimizer-lite' );
			$no        = __( 'Not supported', 'coding-bunny-image-optimizer-lite' );
			$format_ok = ( 'avif' === $env['format'] ) ? $env['avif'] : $env['webp'];
			?>
			<div class="cbio-info-panel" aria-label="<?php esc_attr_e( 'Server information', 'coding-bunny-image-optimizer-lite' ); ?>">
				<ul class="cbio-info-list">
					<?php
					cbio_render_sidebar_info_row(
						'dashicons-admin-generic',
						__( 'Library:', 'coding-bunny-image-optimizer-lite' ),
						'' !== $env['library'] ? $env['library'] : __( 'None available', 'coding-bunny-image-optimizer-lite' ),
						'' === $env['library']
					);
					cbio_render_sidebar_info_row( 'dashicons-format-image', __( 'WebP:', 'coding-bunny-image-optimizer-lite' ), $env['webp'] ? $yes : $no, ! $env['webp'] );
					cbio_render_sidebar_info_row( 'dashicons-format-image', __( 'AVIF:', 'coding-bunny-image-optimizer-lite' ), $env['avif'] ? $yes : $no, ! $env['avif'] );
					cbio_render_sidebar_info_row( 'dashicons-image-rotate', __( 'Output format:', 'coding-bunny-image-optimizer-lite' ), strtoupper( $env['format'] ), ! $format_ok );
					if ( function_exists( 'cbio_alt_coverage_stats' ) ) {
						$coverage = cbio_alt_coverage_stats();
						cbio_render_sidebar_info_row(
							'dashicons-editor-spellcheck',
							__( 'Alt text coverage:', 'coding-bunny-image-optimizer-lite' ),
							sprintf(
								/* translators: 1: percentage of images with alt text, 2: images with alt text, 3: total images. */
								__( '%1$d%% (%2$s of %3$s)', 'coding-bunny-image-optimizer-lite' ),
								$coverage['percent'],
								number_format_i18n( $coverage['with_alt'] ),
								number_format_i18n( $coverage['total'] )
							),
							$coverage['percent'] < 80
						);
					}
					cbio_render_sidebar_info_row(
						'browser' === $env['method'] ? 'dashicons-admin-site-alt3' : 'dashicons-database',
						__( 'Conversion engine:', 'coding-bunny-image-optimizer-lite' ),
						'browser' === $env['method'] ? __( 'Browser', 'coding-bunny-image-optimizer-lite' ) : __( 'Server', 'coding-bunny-image-optimizer-lite' )
					);
					?>
				</ul>
			</div>
		<?php endif; ?>

		<?php cbio_sidebar_group_open( 'optimizer', 'dashicons-performance', __( 'Optimizer', 'coding-bunny-image-optimizer-lite' ), true ); ?>
			<?php foreach ( $tabs as $slug => $tab ) : ?>
				<?php
				$is_active  = ( $current === $slug );
				$is_enabled = isset( $tab['option'] ) && '1' === (string) get_option( $tab['option'], $tab['default'] );
				if ( $is_active ) {
					$current_lbl = $tab['label'];
				}
				cbio_sidebar_link( admin_url( 'admin.php?page=coding-bunny-image-optimizer&tab=' . $slug ), $tab['icon'], $tab['label'], $is_active, $is_enabled ? __( 'On', 'coding-bunny-image-optimizer-lite' ) : '' );
				?>
			<?php endforeach; ?>
		<?php cbio_sidebar_group_close(); ?>

		<?php foreach ( cbio_sidebar_groups() as $group_id => $group ) : ?>
			<?php
			$items = array();
			foreach ( $group['modules'] as $slug ) {
				if ( in_array( $slug, $active, true ) && ! empty( $registry[ $slug ]['menu_slug'] ) && ( ! function_exists( 'cbio_is_module_loaded' ) || cbio_is_module_loaded( $slug ) ) ) {
					$items[] = $slug;
				}
			}
			if ( empty( $items ) ) {
				continue;
			}
			cbio_sidebar_group_open( $group_id, $group['icon'], $group['label'], in_array( $current_mod, $items, true ) );
			foreach ( $items as $slug ) {
				$children = (array) apply_filters( 'cbio_sidebar_children_' . $slug, array() );
				$badge    = (string) apply_filters( 'cbio_sidebar_badge_' . $slug, '' );
				$is_mod   = ( $current_mod === $slug );
				$label    = $labels[ $slug ]['menu'] ?? $slug;
				if ( $is_mod && '' === $current_item ) {
					$current_lbl = $label;
				}
				if ( $children ) {
					$total = 0;
					foreach ( $children as $child ) {
						$total += (int) ( $child['count'] ?? 0 );
					}
					cbio_sidebar_link( admin_url( $registry[ $slug ]['url'] ), $registry[ $slug ]['icon'], $label, $is_mod && '' === $current_item, $total ? number_format_i18n( $total ) : '', 'cbio-tab-count', 'cbio-sidebar-parent' . ( $is_mod ? ' is-expanded' : '' ) );
					if ( $is_mod ) {
						echo '<div class="cbio-nav-children">';
						foreach ( $children as $child_id => $child ) {
							$child_active = ( $current_item === (string) $child_id );
							if ( $child_active ) {
								$current_lbl = $label . ' › ' . $child['label'];
							}
							cbio_sidebar_link( $child['url'], $child['icon'], $child['label'], $child_active, ! empty( $child['count'] ) ? number_format_i18n( (int) $child['count'] ) : '', 'cbio-tab-count', 'cbio-sidebar-child' );
						}
						echo '</div>';
					}
				} else {
					cbio_sidebar_link( admin_url( $registry[ $slug ]['url'] ), $registry[ $slug ]['icon'], $label, $is_mod, $badge );
				}
			}
			cbio_sidebar_group_close();
			?>
		<?php endforeach; ?>

		<?php
		if ( 'modules' === $current ) {
			$current_lbl = __( 'Extensions', 'coding-bunny-image-optimizer-lite' );
		}
		cbio_sidebar_link(
			admin_url( 'admin.php?page=cbio-extensions' ),
			'dashicons-admin-plugins',
			__( 'Extensions', 'coding-bunny-image-optimizer-lite' ),
			'modules' === $current,
			$registry ? count( $active ) . '/' . count( $registry ) : '',
			'cbio-tab-status',
			'cbio-sidebar-footer-item'
		);
		?>
		</div>
		<span class="cbio-nav-current" hidden><?php echo esc_html( $current_lbl ); ?></span>
	</nav>
	<?php
}
