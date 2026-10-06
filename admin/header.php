<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CBIO_SPONSOR_URL', 'https://github.com/sponsors/CodingBunnyDev' );
define( 'CBIO_GITHUB_URL', 'https://github.com/CodingBunnyDev' );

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

function cbio_render_sidebar( $current ) {
	$env       = cbio_get_environment_info();
	$yes       = __( 'Supported', 'coding-bunny-image-optimizer-lite' );
	$no        = __( 'Not supported', 'coding-bunny-image-optimizer-lite' );
	$format_ok = ( 'avif' === $env['format'] ) ? $env['avif'] : $env['webp'];
	?>
	<nav class="cbio-sidebar" aria-label="<?php esc_attr_e( 'Plugin sections', 'coding-bunny-image-optimizer-lite' ); ?>">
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

		<?php foreach ( cbio_get_settings_tabs() as $slug => $tab ) : ?>
			<?php
			$is_active  = ( $current === $slug );
			$is_enabled = isset( $tab['option'] ) && '1' === (string) get_option( $tab['option'], $tab['default'] );
			?>
			<a class="cbio-sidebar-item<?php echo $is_active ? ' cbio-sidebar-item--active' : ''; ?>"
				href="<?php echo esc_url( admin_url( 'admin.php?page=coding-bunny-image-optimizer&tab=' . $slug ) ); ?>"
				aria-current="<?php echo $is_active ? 'page' : 'false'; ?>">
				<span class="dashicons <?php echo esc_attr( $tab['icon'] ); ?>" aria-hidden="true"></span>
				<span class="cbio-sidebar-label"><?php echo esc_html( $tab['label'] ); ?></span>
				<?php if ( $is_enabled ) : ?>
					<span class="cbio-sidebar-badges">
						<span class="cbio-tab-status"><?php esc_html_e( 'On', 'coding-bunny-image-optimizer-lite' ); ?></span>
					</span>
				<?php endif; ?>
			</a>
		<?php endforeach; ?>

		<div class="cbio-sidebar-group">
			<span class="dashicons dashicons-admin-plugins cbio-sidebar-group-icon" aria-hidden="true"></span>
			<span class="cbio-sidebar-group-label"><?php esc_html_e( 'Extensions', 'coding-bunny-image-optimizer-lite' ); ?></span>
		</div>
		<a class="cbio-sidebar-item<?php echo 'addons' === $current ? ' cbio-sidebar-item--active' : ''; ?>"
			href="<?php echo esc_url( admin_url( 'admin.php?page=cbio-addons' ) ); ?>"
			aria-current="<?php echo 'addons' === $current ? 'page' : 'false'; ?>">
			<span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span>
			<span class="cbio-sidebar-label"><?php esc_html_e( 'Free Add-ons', 'coding-bunny-image-optimizer-lite' ); ?></span>
		</a>
	</nav>
	<?php
}
