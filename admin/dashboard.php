<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

include_once plugin_dir_path( __DIR__ ) . '/includes/image-stats.php';

function cbio_latest_scan_count( $issue_type ) {
	if ( ! class_exists( 'CBIC_DB_Manager' ) ) {
		return -1;
	}

	global $wpdb;
	$issue_type  = sanitize_key( $issue_type );
	$runs_table  = $wpdb->prefix . 'cbic_scan_runs';
	$items_table = $wpdb->prefix . 'cbic_scan_items';

	//phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$run_id = $wpdb->get_var(
	$wpdb->prepare(
	//phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared	
	"SELECT id FROM {$runs_table} WHERE type = %s AND status = 'completed' ORDER BY finished_at DESC LIMIT 1",
	$issue_type
		)
);

if ( ! $run_id ) {
	return -1;
}

//phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
$count = (int) $wpdb->get_var(
$wpdb->prepare(
//phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared	
"SELECT COUNT(*) FROM {$items_table} WHERE run_id = %d",
$run_id
	)
);

return $count;
}

function cbio_latest_unused_count_from_usage() {
if ( ! class_exists( 'CBIC_DB_Manager' ) ) {
return -1;
}

global $wpdb;
$table = $wpdb->prefix . 'cbic_attachment_usage';
//phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
$count = $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE is_used = 0" );

return is_numeric( $count ) ? (int) $count : -1;
}

function cbio_system_info_page() {
if ( ! current_user_can( 'manage_options' ) ) {
return;
}
global $wpdb;

$using_gd      = extension_loaded( 'gd' );
$using_imagick = extension_loaded( 'imagick' );

$gd_version = $gd_webp_support = $gd_avif_support = '';
if ( $using_gd ) {
$gd_info         = function_exists( 'gd_info' ) ? gd_info() : array();
$gd_version      = isset( $gd_info['GD Version'] ) ? $gd_info['GD Version'] : '';
$gd_webp_support = function_exists( 'imagewebp' );
$gd_avif_support = function_exists( 'imageavif' );
}

$imagick_version = $imagick_webp_support = $imagick_avif_support = '';
$imagick_version_full = '';
$imagick_version_short = '&ndash;';
if ( $using_imagick && class_exists( 'Imagick' ) ) {
try {
	$imagick                = new Imagick();
	$imagick_version        = $imagick->getVersion()['versionString'] ?? '';
	$imagick_version_full   = (string) $imagick_version;
	$formats                = $imagick->queryFormats() ?: array();
	$imagick_webp_support   = in_array( 'WEBP', $formats, true );
	$imagick_avif_support   = in_array( 'AVIF', $formats, true );
} catch ( Exception $e ) {
	$imagick_version = '';
	$imagick_webp_support = $imagick_avif_support = false;
}
}
if ( $imagick_version_full ) {
if ( preg_match( '/^(ImageMagick\s+\S+)/i', $imagick_version_full, $m ) ) {
	$imagick_version_short = $m[1];
} else {
	$parts = preg_split( '/\s+/', $imagick_version_full );
	$imagick_version_short = isset( $parts[1] ) ? $parts[0] . ' ' . $parts[1] : $parts[0];
}
}

$image_stats = cbio_get_cached_image_stats();
$cbio_total = false;
if ( isset( $image_stats['total_count'] ) && is_numeric( $image_stats['total_count'] ) ) {
$cbio_total = (int) $image_stats['total_count'];
}
if ( false === $cbio_total ) {
$cbio_total = wp_cache_get( 'cbio_total_images', 'cbio_optimizer' );

if ( false === $cbio_total ) {
	$persistent_total = get_option( 'cbio_total_images_persistent', false );
	if ( false !== $persistent_total && is_numeric( $persistent_total ) ) {
		$cbio_total = (int) $persistent_total;
	} else {
		//phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$cbio_total = (int) $wpdb->get_var(
		"SELECT COUNT(ID) FROM {$wpdb->posts}
		WHERE post_type = 'attachment'
		AND post_mime_type LIKE 'image/%'
		AND post_status = 'inherit'"
	);

	wp_cache_set( 'cbio_total_images', $cbio_total, 'cbio_optimizer', 0 );

	update_option( 'cbio_total_images_persistent', $cbio_total );
	update_option( 'cbio_stats_last_updated', time() );
}
}
}

$optimized_pct    = (int) round( $image_stats['optimized_percentage'] ?? 0 );

$cbio_optimize_url   = admin_url( 'admin.php?page=coding-bunny-image-optimizer-lite' );

$blog_id = is_multisite() ? get_current_blog_id() : 0;

$js_data = array(
'ajaxurl'                => admin_url( 'admin-ajax.php' ),
'nonce'                  => wp_create_nonce( 'cbio_update_image_stats' ),
'optimizedPct'           => $optimized_pct,
);
?>
<div class="wrap cbio-dashboard">
<h1 class="screen-reader-text">CodingBunny Image Optimizer LITE</h1>
<div class="cbio-header">
<?php $logo_url = plugins_url( 'assets/images/cbio-logo.svg', dirname( __DIR__ ) . '/coding-bunny-image-optimizer-lite.php' ); ?>
<div class="cbio-header-left">
	<img src="<?php echo esc_url( $logo_url ); ?>"
	alt="<?php echo esc_attr__( 'CodingBunny logo', 'coding-bunny-image-optimizer-lite' ); ?>"
	class="cbio-logo" />
	<div class="cbio-title">
		<p>
			<?php esc_html_e( 'CodingBunny Image Optimizer LITE', 'coding-bunny-image-optimizer-lite' ); ?>
			<span class="cbio-version">
				v<?php echo defined( 'CBIO_VERSION' ) ? esc_html( CBIO_VERSION ) : ''; ?>
			</span>
		</p>
	</div>
</div>
<div class="cbio-header-right">
	<p class="cbio-doc-block">
		<span class="cbio-doc-text">
			<?php esc_html_e( 'Need help or have questions?', 'coding-bunny-image-optimizer-lite' ); ?><br />
			<a class="cbio-doc-text" href="https://coding-bunny.com/doc-category/image-optimizer/" target="_blank">
				<?php esc_html_e( 'Check our documentation.', 'coding-bunny-image-optimizer-lite' ); ?>
			</a>
		</span>
	</p>
</div>
</div>
<div class="cbio-section">
<div class="cbio-header-section">
	<h3><?php esc_html_e( 'Dashboard', 'coding-bunny-image-optimizer-lite' ); ?></h3>
</div>
<div class="cbio-lib-section">
	<p>
		<strong class="cbio-lib-label"><?php esc_html_e( 'GD Version', 'coding-bunny-image-optimizer-lite' ); ?>:</strong>
		<span class="cbio-lib-version"><?php echo $using_gd ? esc_html( $gd_version ) : '&ndash;'; ?></span>
		<span>
			<strong><?php esc_html_e( 'WebP', 'coding-bunny-image-optimizer-lite' ); ?>:</strong>
			<strong class="<?php echo ( $using_gd && $gd_webp_support ) ? 'cbio-lib-ok' : 'cbio-lib-fail'; ?>">
				<?php echo $using_gd ? ( $gd_webp_support ? '✔' : '&times;' ) : '&ndash;'; ?>
			</strong>
		</span>
		<span>
			<strong><?php esc_html_e( 'AVIF', 'coding-bunny-image-optimizer-lite' ); ?>:</strong>
			<strong class="<?php echo ( $using_gd && $gd_avif_support ) ? 'cbio-lib-ok' : 'cbio-lib-fail'; ?>">
				<?php echo $using_gd ? ( $gd_avif_support ? '✔' : '&times;' ) : '&ndash;'; ?>
			</strong>
		</span>
	</p>
	<p>
		<strong class="cbio-lib-label"><?php esc_html_e( 'ImageMagick Version', 'coding-bunny-image-optimizer-lite' ); ?>:</strong>
		<span
		class="cbio-lib-version"
		<?php if ( ! empty( $imagick_version_full ) ) : ?>
			title="<?php echo esc_attr( $imagick_version_full ); ?>"
			aria-label="<?php
			/* translators: %s: the full ImageMagick version. */
			echo esc_attr( sprintf( __( 'Full ImageMagick version: %s', 'coding-bunny-image-optimizer-lite' ), $imagick_version_full ) );
			?>"
		<?php endif; ?>
		><?php echo $using_imagick ? esc_html( $imagick_version_short ) : '&ndash;'; ?></span>
		<span class="cbio-lib-feature">
			<strong><?php esc_html_e( 'WebP', 'coding-bunny-image-optimizer-lite' ); ?>:</strong>
			<strong class="<?php echo ( $using_imagick && $imagick_webp_support ) ? 'cbio-lib-ok' : 'cbio-lib-fail'; ?>">
				<?php echo $using_imagick ? ( $imagick_webp_support ? '✔' : '&times;' ) : '&ndash;'; ?>
			</strong>
		</span>
		<span>
			<strong><?php esc_html_e( 'AVIF', 'coding-bunny-image-optimizer-lite' ); ?>:</strong>
			<strong class="<?php echo ( $using_imagick && $imagick_avif_support ) ? 'cbio-lib-ok' : 'cbio-lib-fail'; ?>">
				<?php echo $using_imagick ? ( $imagick_avif_support ? '✔' : '&times;' ) : '&ndash;'; ?>
			</strong>
		</span>
	</p>
</div>
<?php if ( $image_stats ) : ?>
	<div class="cbio-chart-row">
		<div class="cbio-chart-box">
			<h3><?php esc_html_e( 'Images Optimized', 'coding-bunny-image-optimizer-lite' ); ?></h3>
			<div class="cbio-chart">
				<canvas id="cbioMiniOptimized" width="120" height="120"></canvas>
				<div id="cbio-optimized-pct" class="cbio-chart-perc"><?php echo esc_html( $optimized_pct ); ?>%</div>
			</div>
			<div id="cbio-optimized-text" class="cbio-chart-text" aria-live="polite"></div>
			<a class="button button-secondary" id="cbio-optimized-btn" href="<?php echo esc_url( $cbio_optimize_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Manage Optimization', 'coding-bunny-image-optimizer-lite' ); ?></a>
		</div>					
	</div>
<?php else : ?>
	<p><?php esc_html_e( 'Image statistics are not yet available or being recalculated.', 'coding-bunny-image-optimizer-lite' ); ?></p>
<?php endif; ?>
</div>
<script>
(function () {
	var cbio = <?php echo wp_json_encode( $js_data ); ?>;
	var chartInstances = {};

	function numberFormat( n ) {
		try { return Number( n ).toLocaleString(); } catch ( e ) { return String( n ); }
	}

	function colorForOptimized( pct ) {
		pct = Number( pct );
		if ( isNaN( pct ) ) return '#009440';
		if ( pct <= 39 ) return '#d9534f';
		if ( pct <= 74 ) return '#ff9800';
		if ( pct <= 89 ) return '#e6bb45';
		return '#009440';
	}

	function createMiniDoughnut( id, percentage, color, restColor ) {
		var el = document.getElementById( id );
		if ( ! el ) return;
		var ctx = el.getContext && el.getContext( '2d' );
		if ( typeof Chart === 'undefined' || ! ctx ) return;

		try {
			if ( chartInstances[ id ] ) {
				chartInstances[ id ].destroy();
				chartInstances[ id ] = null;
			}
		} catch ( e ) {}

		try {
			chartInstances[ id ] = new Chart( ctx, {
				type: 'doughnut',
				data: {
					datasets: [ {
						data: [ percentage, Math.max( 0, 100 - percentage ) ],
						backgroundColor: [ color, restColor || '#ededed' ],
						borderWidth: 0
					} ]
				},
				options: {
					cutout: '80%',
					responsive: false,
					plugins: {
						legend: { display: false },
						tooltip: { enabled: false }
					}
				}
			} );
		} catch ( e ) {}
	}

	function messageForOptimized(pct) {
		pct = Number(pct);
		if (isNaN(pct)) return 'Optimization status unknown.';
		if (pct === 100) return 'Great job! All images are optimized.';
		if (pct >= 90) return 'Excellent! A few images images are not optimized.';
		if (pct >= 75) return 'Good. Some images images are not optimized.';
		if (pct >= 40) return 'Warning: several images are not optimized.';
		if (pct > 0) return 'Critical: many images are not optimized.';
		return 'Critical: no images are optimized.';
	}

	function safeTextSet( id, text ) {
		var el = document.getElementById( id );
		if ( ! el ) return;
		el.textContent = text;
		if ( ! el.classList.contains( 'cbio-visible' ) && text ) {
			el.classList.add( 'cbio-visible' );
		} else if ( ! text ) {
			el.classList.remove( 'cbio-visible' );
		}
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var optimizedPct   = cbio.optimizedPct || 0;

		createMiniDoughnut( 'cbioMiniOptimized', optimizedPct, colorForOptimized( optimizedPct ) );

		var btn = document.getElementById( 'cbio-refresh-stats' );
		if ( btn ) {
			btn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				var spinner = document.getElementById( 'cbio-stats-spinner' );
				var message = document.getElementById( 'cbio-stats-message' );
				btn.disabled = true;
				if ( spinner ) spinner.style.display = 'inline-block';
				if ( message ) message.textContent = '';

				var body = new URLSearchParams();
				body.append( 'action', 'cbio_update_image_stats' );
				body.append( 'nonce', cbio.nonce );

				fetch( cbio.ajaxurl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
					},
					body: body.toString()
				} ).then( function ( resp ) {
					return resp.json();
				} ).then( function ( data ) {
					btn.disabled = false;
					if ( spinner ) spinner.style.display = 'none';

					if ( data && data.success ) {
						if ( message ) {
							message.textContent = data.data && data.data.message ? data.data.message : 'Image statistics updated. Reloading…';
						}
						setTimeout( function () {
							try {
								var url = new URL( window.location.href );
								url.searchParams.set( '_cbio_reload', Date.now() );
								window.location.href = url.toString();
							} catch ( e ) {
								var href = window.location.href.replace( /(#.*)?$/, '' );
								href += ( href.indexOf( '?' ) === -1 ? '?' : '&' ) + '_cbio_reload=' + Date.now();
								window.location.href = href;
							}
						}, 700 );
						return;
					}

					var errMsg = 'Error updating image statistics.';
					if ( data && data.data && data.data.message ) errMsg = data.data.message;
					if ( message ) message.textContent = errMsg;
				} ).catch( function ( err ) {
					btn.disabled = false;
					if ( spinner ) spinner.style.display = 'none';
					var messageEl = document.getElementById( 'cbio-stats-message' );
					if ( messageEl ) messageEl.textContent = 'Request failed. Check your browser console or server error logs.';
					console && console.error && console.error( 'cbio_update_image_stats fetch error', err );
				} );
			} );
		}
	} );
})();
</script>
</div>
<?php
}
?>