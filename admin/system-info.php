<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

include_once plugin_dir_path(__DIR__) . '/includes/image-stats.php';

function cbio_system_info_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$using_gd = extension_loaded( 'gd' );
	$using_imagick = extension_loaded( 'imagick' );
	$image_stats = cbio_get_cached_image_stats();

	$gd_version = '';
	$gd_webp_support = false;
	$gd_avif_support = false;
	if ($using_gd) {
		$gd_info = gd_info();
		$gd_version = isset($gd_info['GD Version']) ? $gd_info['GD Version'] : '';
		if (function_exists('imagewebp')) $gd_webp_support = true;
		if (function_exists('imageavif')) $gd_avif_support = true;
	}

	$imagick_version = '';
	$imagick_webp_support = false;
	$imagick_avif_support = false;
	if ($using_imagick && class_exists('Imagick')) {
		$imagick = new Imagick();
		$imagick_version = $imagick->getVersion()['versionString'];
		$formats = $imagick->queryFormats();
		$imagick_webp_support = in_array('WEBP', $formats);
		$imagick_avif_support = in_array('AVIF', $formats);
	}

	$server_name = isset($_SERVER['SERVER_NAME']) ? sanitize_text_field(wp_unslash($_SERVER['SERVER_NAME'])) : '';
	$server_software = isset($_SERVER['SERVER_SOFTWARE']) ? sanitize_text_field(wp_unslash($_SERVER['SERVER_SOFTWARE'])) : '';

	$web_server = '';
	if (stripos($server_software, 'Apache') !== false) {
		$web_server = 'Apache';
	} elseif (stripos($server_software, 'nginx') !== false) {
		$web_server = 'nginx';
	} elseif (stripos($server_software, 'LiteSpeed') !== false) {
		$web_server = 'LiteSpeed';
	} elseif (stripos($server_software, 'Microsoft-IIS') !== false) {
		$web_server = 'IIS';
	} else {
		$web_server = $server_software;
	}

	$memory_limit = ini_get('memory_limit');
	$memory_usage = function_exists('memory_get_usage') ? round(memory_get_usage() / 1024 / 1024, 2) . ' MB' : 'N/A';
	$memory_peak = function_exists('memory_get_peak_usage') ? round(memory_get_peak_usage() / 1024 / 1024, 2) . ' MB' : 'N/A';

	$active_theme = wp_get_theme();
	$active_plugins = get_option('active_plugins');
	$plugin_strings = [];
	if (is_array($active_plugins)) {
		foreach ($active_plugins as $plugin) {
			$plugin_path = WP_PLUGIN_DIR . '/' . $plugin;
			if (file_exists($plugin_path)) {
				if (!function_exists('get_plugin_data')) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
				}
				$plugin_data = get_plugin_data($plugin_path, false, false);
				$name = isset($plugin_data['Name']) && $plugin_data['Name'] ? $plugin_data['Name'] : basename($plugin);
				$version = isset($plugin_data['Version']) && $plugin_data['Version'] ? $plugin_data['Version'] : '';
				$plugin_strings[] = trim($name . ' ' . $version);
			} else {
				$plugin_strings[] = basename($plugin);
			}
		}
	}
	$active_plugins_list = implode(', ', $plugin_strings);

	$home_url = get_home_url();
	$rewrite_rules_working = cbio_check_rewrite_rules();
	$rewrite_rules_status = is_array($rewrite_rules_working) ? $rewrite_rules_working['status'] : $rewrite_rules_working;
	$rewrite_rules_message = is_array($rewrite_rules_working) && isset($rewrite_rules_working['message']) ? $rewrite_rules_working['message'] : '';

	// Expose nonce and ajaxurl for vanilla JS
	echo '<script>
		window.cbioStatsNonce = "' . esc_js(wp_create_nonce('cbio_update_image_stats')) . '";
		window.ajaxurl = "' . esc_js(admin_url('admin-ajax.php')) . '";
	</script>';
	?>

	<div class="wrap">
		<h1><?php esc_html_e( 'CodingBunny Image Optimizer LITE', 'coding-bunny-image-optimizer-lite-lite' ); ?> 
			<span>v<?php echo defined('CBIO_LITE_VERSION') ? esc_html( CBIO_LITE_VERSION ) : ''; ?></span>
		</h1>

		<div class="cbio-content-info">
			<div class="cbio-section">
				<div class="cbio-header-section">
					<h3><?php esc_html_e('System Information', 'coding-bunny-image-optimizer-lite-lite'); ?></h3>
					<p><?php esc_html_e('Technical information about your WordPress installation and server environment.', 'coding-bunny-image-optimizer-lite-lite'); ?></p>
				</div>

				<table class="widefat" cellspacing="0">
					<thead>
						<tr>
							<th colspan="2"><?php esc_html_e('Server Environment', 'coding-bunny-image-optimizer-lite-lite'); ?></th>
						</tr>
					</thead>
					<tbody>
						<tr><td><?php esc_html_e('Home URL', 'coding-bunny-image-optimizer-lite-lite'); ?></td><td><?php echo esc_html($home_url); ?></td></tr>
						<tr><td><?php esc_html_e('Server Name', 'coding-bunny-image-optimizer-lite-lite'); ?></td><td><?php echo esc_html($server_name); ?></td></tr>
						<tr><td><?php esc_html_e('Web Server', 'coding-bunny-image-optimizer-lite-lite'); ?></td><td><?php echo esc_html($web_server); ?></td></tr>
						<tr><td><?php esc_html_e('PHP Version', 'coding-bunny-image-optimizer-lite-lite'); ?></td><td><?php echo esc_html(phpversion()); ?></td></tr>
						<tr><td><?php esc_html_e('Memory Limit', 'coding-bunny-image-optimizer-lite-lite'); ?></td><td><?php echo esc_html($memory_limit); ?></td></tr>
						<tr><td><?php esc_html_e('Current Memory Usage', 'coding-bunny-image-optimizer-lite-lite'); ?></td><td><?php echo esc_html($memory_usage); ?></td></tr>
						<tr><td><?php esc_html_e('Peak Memory Usage', 'coding-bunny-image-optimizer-lite-lite'); ?></td><td><?php echo esc_html($memory_peak); ?></td></tr>
						<tr>
							<td><?php esc_html_e('Rewrite Rules Test', 'coding-bunny-image-optimizer-lite-lite'); ?></td>
							<td>
								<?php if ($rewrite_rules_status): ?>
									<span><?php esc_html_e('Success', 'coding-bunny-image-optimizer-lite-lite'); ?></span>
								<?php else: ?>
									<span><?php esc_html_e('Failed', 'coding-bunny-image-optimizer-lite-lite'); ?><?php if($rewrite_rules_message) echo ' (' . esc_html($rewrite_rules_message) . ')'; ?></span>
								<?php endif; ?>
							</td>
						</tr>
					</tbody>
				</table>

				<table class="widefat" cellspacing="0" style="margin-top: 20px;">
					<thead>
						<tr><th colspan="2"><?php esc_html_e('WordPress Environment', 'coding-bunny-image-optimizer-lite-lite'); ?></th></tr>
					</thead>
					<tbody>
						<tr><td><?php esc_html_e('WordPress Version', 'coding-bunny-image-optimizer-lite-lite'); ?></td><td><?php echo esc_html(get_bloginfo('version')); ?></td></tr>
						<tr><td><?php esc_html_e('Active Theme', 'coding-bunny-image-optimizer-lite-lite'); ?></td><td><?php echo esc_html($active_theme->get('Name')); ?> (<?php echo esc_html($active_theme->get('Version')); ?>)</td></tr>
					</tbody>
				</table>

				<table class="widefat" cellspacing="0" style="margin-top: 20px;">
					<thead>
						<tr><th colspan="2"><?php esc_html_e('Image Processing Libraries', 'coding-bunny-image-optimizer-lite-lite'); ?></th></tr>
					</thead>
					<tbody>
						<tr>
							<td><?php esc_html_e('GD Extension', 'coding-bunny-image-optimizer-lite-lite'); ?></td>
							<td>
								<?php if ($using_gd): ?>
									<span><?php esc_html_e('The GD extension has been properly installed.', 'coding-bunny-image-optimizer-lite-lite'); ?></span>
								<?php else: ?>
									<span><?php esc_html_e('The GD extension is not available.', 'coding-bunny-image-optimizer-lite-lite'); ?></span>
								<?php endif; ?>
							</td>
						</tr>
						<tr><td><?php esc_html_e('GD Version', 'coding-bunny-image-optimizer-lite-lite'); ?></td><td><?php echo esc_html($gd_version); ?></td></tr>
						<tr><td><?php esc_html_e('GD WebP Support', 'coding-bunny-image-optimizer-lite-lite'); ?></td><td><?php echo $gd_webp_support ? 'true' : 'false'; ?></td></tr>
						<tr><td><?php esc_html_e('GD AVIF Support', 'coding-bunny-image-optimizer-lite-lite'); ?></td><td><?php echo $gd_avif_support ? 'true' : 'false'; ?></td></tr>
						<tr>
							<td><?php esc_html_e('Imagick Extension', 'coding-bunny-image-optimizer-lite-lite'); ?></td>
							<td>
								<?php if ($using_imagick): ?>
									<span><?php esc_html_e('The imagick extension has been properly installed.', 'coding-bunny-image-optimizer-lite-lite'); ?></span>
								<?php else: ?>
									<span><?php esc_html_e('The imagick extension is not available.', 'coding-bunny-image-optimizer-lite-lite'); ?></span>
								<?php endif; ?>
							</td>
						</tr>
						<tr><td><?php esc_html_e('Imagick Version', 'coding-bunny-image-optimizer-lite-lite'); ?></td><td><?php echo esc_html($imagick_version); ?></td></tr>
						<tr><td><?php esc_html_e('Imagick WebP Support', 'coding-bunny-image-optimizer-lite-lite'); ?></td><td><?php echo $imagick_webp_support ? 'true' : 'false'; ?></td></tr>
						<tr><td><?php esc_html_e('Imagick AVIF Support', 'coding-bunny-image-optimizer-lite-lite'); ?></td><td><?php echo $imagick_avif_support ? 'true' : 'false'; ?></td></tr>
					</tbody>
				</table>

				<table class="widefat" cellspacing="0" style="margin-top: 20px;">
					<thead>
						<tr><th colspan="2"><?php esc_html_e('Active Plugins', 'coding-bunny-image-optimizer-lite-lite'); ?></th></tr>
					</thead>
					<tbody>
						<tr>
							<td colspan="2" style="font-weight:normal;"><?php echo esc_html($active_plugins_list); ?></td>
						</tr>
					</tbody>
				</table>
				<p style="margin-top: 20px;">
					<button id="copy-system-info" class="button"><?php esc_html_e('Copy System Information', 'coding-bunny-image-optimizer-lite-lite'); ?></button>
				</p>
			</div>

			<div class="cbio-section">
				<div class="cbio-header-section">
					<h3><?php esc_html_e('Image Statistics', 'coding-bunny-image-optimizer-lite-lite'); ?></h3>
					<p><?php esc_html_e('Statistics about images in your /wp-content/uploads/ folder.', 'coding-bunny-image-optimizer-lite-lite'); ?></p>
				</div>
				<?php if ($image_stats): ?>
					<p>
    <strong><?php esc_html_e('Last update:', 'coding-bunny-image-optimizer-lite-lite'); ?></strong>
    <?php
    if (isset($image_stats['last_updated'])) {
        echo esc_html(date_i18n('d/m/Y H:i', $image_stats['last_updated']));
    } else {
        esc_html_e('Unknown', 'coding-bunny-image-optimizer-lite-lite');
    }
    ?>
</p>
					<div class="cbio-stats-overview">
						<div class="cbio-stat-card"><div class="cbio-stat-value"><?php echo esc_html(isset($image_stats['optimized_percentage']) ? number_format($image_stats['optimized_percentage'], 2) : '0.00'); ?>%</div><div class="cbio-stat-label"><?php esc_html_e('Optimized', 'coding-bunny-image-optimizer-lite-lite'); ?></div></div>
						<div class="cbio-stat-card"><div class="cbio-stat-value"><?php echo esc_html(isset($image_stats['total_count']) ? $image_stats['total_count'] : '0'); ?></div><div class="cbio-stat-label"><?php esc_html_e('Total Images', 'coding-bunny-image-optimizer-lite-lite'); ?></div></div>
						<div class="cbio-stat-card"><div class="cbio-stat-value"><?php echo esc_html(isset($image_stats['total_size']) ? number_format($image_stats['total_size'], 2) : '0.00'); ?> MB</div><div class="cbio-stat-label"><?php esc_html_e('Total Size', 'coding-bunny-image-optimizer-lite-lite'); ?></div></div>
						<div class="cbio-stat-card"><div class="cbio-stat-value"><?php echo esc_html(isset($image_stats['estimated_saving']) ? number_format($image_stats['estimated_saving'], 2) : '0.00'); ?> MB</div><div class="cbio-stat-label"><?php esc_html_e('Estimated Saving', 'coding-bunny-image-optimizer-lite-lite'); ?></div></div>
					</div>

					<table class="widefat" cellspacing="0">
						<thead>
							<tr>
								<th colspan="6"><?php esc_html_e('Image Format Distribution', 'coding-bunny-image-optimizer-lite-lite'); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if (isset($image_stats['image_counts']) && is_array($image_stats['image_counts']) && count($image_stats['image_counts'])): ?>
								<?php foreach ($image_stats['image_counts'] as $format => $count): ?>
									<tr>
										<td><?php echo esc_html(strtoupper($format)); ?></td>
										<td><?php echo esc_html($count); ?></td>
									</tr>
								<?php endforeach; ?>
							<?php else: ?>
								<tr>
									<td colspan="2"><?php esc_html_e('No image formats found.', 'coding-bunny-image-optimizer-lite-lite'); ?></td>
								</tr>
							<?php endif; ?>
						</tbody>
					</table>
				<?php else: ?>
					<p><?php esc_html_e('Image statistics are not yet available or being recalculated.', 'coding-bunny-image-optimizer-lite-lite'); ?></p>
				<?php endif; ?>

				<button id="cbio-refresh-stats" class="button button-primary" style="margin-top: 14px;">
					<?php esc_html_e('Update Image Statistics', 'coding-bunny-image-optimizer-lite-lite'); ?>
				</button>
				<span id="cbio-stats-spinner" style="display:none;vertical-align:middle;">
					<img src="<?php echo esc_url(admin_url('images/spinner.gif')); ?>" alt="loading" />
				</span>
				<div id="cbio-stats-message" style="margin-top:10px;"></div>
			</div>
		</div>
		<p>
			© <?php echo esc_html(gmdate('Y')); ?> - 
			<?php esc_html_e('Powered by CodingBunny', 'coding-bunny-image-optimizer-lite-lite'); ?> |
			<a href="https://coding-bunny.com/support/" target="_blank" rel="noopener"><?php esc_html_e('Support', 'coding-bunny-image-optimizer-lite-lite'); ?></a> |
			<a href="https://coding-bunny.com/documentation/image-optimizer-doc/" target="_blank" rel="noopener"><?php esc_html_e('Documentation', 'coding-bunny-image-optimizer-lite-lite'); ?></a> |
			<a href="https://coding-bunny.com/changelog/" target="_blank" rel="noopener"><?php esc_html_e('Changelog', 'coding-bunny-image-optimizer-lite-lite'); ?></a>
		</p>
	</div>

	<textarea id="system-info-text" style="position:absolute; left:-9999px;" readonly>
Home URL: <?php echo esc_html($home_url); ?>

Server name: <?php echo esc_html($server_name); ?>

Web Server: <?php echo esc_html($web_server); ?>

CodingBunny Image Optimizer version: <?php echo defined('CBIO_VERSION') ? esc_html( CBIO_VERSION ) : ''; ?>

WordPress version: <?php echo esc_html(get_bloginfo('version')); ?>

PHP version: <?php echo esc_html(phpversion()); ?>

GD extension: <?php echo $using_gd ? 'The GD extension has been properly installed.' : 'The GD extension is not available.'; ?>

GD Version: <?php echo esc_html($gd_version); ?>

GD WebP Support: <?php echo $gd_webp_support ? 'true' : 'false'; ?>

GD AVIF Support: <?php echo $gd_avif_support ? 'true' : 'false'; ?>

Imagick extension: <?php echo $using_imagick ? 'The imagick extension has been properly installed.' : 'The imagick extension is not available.'; ?>

Imagick Version: <?php echo esc_html($imagick_version); ?>

Imagick WebP Support: <?php echo $imagick_webp_support ? 'true' : 'false'; ?>

Imagick AVIF Support: <?php echo $imagick_avif_support ? 'true' : 'false'; ?>

Active theme: <?php echo esc_html($active_theme->get('Name')); ?> (<?php echo esc_html($active_theme->get('Version')); ?>)

Active plugins: <?php echo esc_html($active_plugins_list); ?>

Memory current: <?php echo esc_html($memory_usage); ?>

Memory peak: <?php echo esc_html($memory_peak); ?>

Memory limit: <?php echo esc_html($memory_limit); ?>

Rewrite rules test: <?php echo $rewrite_rules_status ? 'success' : 'failed'; ?><?php if($rewrite_rules_message) echo ' (' . esc_html($rewrite_rules_message) . ')'; ?>

<?php if($image_stats): ?>
Total Images: <?php echo esc_html(isset($image_stats['total_count']) ? $image_stats['total_count'] : 0); ?>

Total Size: <?php echo esc_html(isset($image_stats['total_size']) ? number_format($image_stats['total_size'], 2) : '0.00'); ?> MB

Optimized: <?php echo esc_html(isset($image_stats['optimized_percentage']) ? number_format($image_stats['optimized_percentage'], 2) : '0.00'); ?>%
<?php endif; ?>
	</textarea>

	<?php
}

function cbio_check_rewrite_rules() {
	global $wp_rewrite;

	$results = array(
		'status' => false,
		'message' => '',
	);

	$permalink_structure = get_option('permalink_structure');
	if (empty($permalink_structure)) {
		$results['status'] = false;
		$results['message'] = __('Permalinks are set to Plain', 'coding-bunny-image-optimizer-lite-lite');
		return $results;
	}

	if (empty($wp_rewrite->rules)) {
		$results['status'] = false;
		$results['message'] = __('Rewrite rules are empty', 'coding-bunny-image-optimizer-lite-lite');
		return $results;
	}

	$server_software = isset($_SERVER['SERVER_SOFTWARE']) ? sanitize_text_field(wp_unslash($_SERVER['SERVER_SOFTWARE'])) : '';

	if (stripos($server_software, 'apache') !== false || stripos($server_software, 'litespeed') !== false) {
		$home_path = function_exists('get_home_path') ? get_home_path() : ABSPATH;
		$htaccess_file = $home_path . '.htaccess';

		if (!file_exists($htaccess_file)) {
			$results['status'] = false;
			$results['message'] = __('.htaccess file does not exist', 'coding-bunny-image-optimizer-lite-lite');
			return $results;
		}

		global $wp_filesystem;
		if (!function_exists('WP_Filesystem')) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		if (is_object($wp_filesystem) && !$wp_filesystem->is_writable($htaccess_file)) {
			$results['status'] = false;
			$results['message'] = __('.htaccess file is not writable', 'coding-bunny-image-optimizer-lite-lite');
			return $results;
		}
	}

	$results['status'] = true;
	return $results;
}