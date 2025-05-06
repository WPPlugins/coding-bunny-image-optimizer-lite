<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
* Adds a message to the log registry and removes entries older than 24 hours.
*
* @param string $message The message to add to the log.
*/

function cbio_add_log_entry( $message ) {
	$log = get_option( 'cbio_url_conversion_log', [] );
	if ( ! is_array( $log ) ) {
		$log = [];
	}

	$current_time = time();

	$log = array_filter( $log, function( $entry ) use ( $current_time ) {
		preg_match( '/^\[([^\]]+)\]/', $entry, $matches );
		if ( isset( $matches[1] ) ) {
			$entry_time = strtotime( $matches[1] );
			return ( $current_time - $entry_time ) <= 86400; 
		}
		return false;
	});

	$timestamp = '[' . current_time( 'Y-m-d H:i:s' ) . '] ';
	$log[] = $timestamp . $message;

	$max_logs = 500;
	if ( count( $log ) > $max_logs ) {
		$log = array_slice( $log, -$max_logs );
	}

	update_option( 'cbio_url_conversion_log', $log );
}

/**
* Renders the log page with a copy logs feature and delete logs button side by side.
*/

function cbio_render_image_log_page() {
	$logs = get_option( 'cbio_url_conversion_log', [] );
	if ( ! is_array( $logs ) ) {
		$logs = [];
	}

	if ( isset( $_POST['cbio_clear_logs'] ) && check_admin_referer( 'cbio_clear_logs_action', 'cbio_clear_logs_nonce' ) ) {
		update_option( 'cbio_url_conversion_log', [] );
		$logs = [];
		echo '<div class="updated"><p>'; esc_html_e( 'Logs successfully deleted.', 'coding-bunny-image-optimizer-lite' ); echo '</p></div>';
	}

	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'CodingBunny Image Optimizer LITE', 'coding-bunny-image-optimizer-lite' ); ?> 
			<span>v<?php echo esc_html( CBIO_VERSION ); ?></span>
		</h1>
		<div class="cbio-content">
			<div class="cbio-section">
				<div class="cbio-header-section">
					<h3><?php esc_html_e( 'Logs', 'coding-bunny-image-optimizer-lite' ); ?></h3>
					<p>
						<?php esc_html_e( 'This section displays the logs of image optimization processes. You can copy and paste logs, manually delete them, and note that logs older than 24 hours will be automatically removed.', 'coding-bunny-image-optimizer-lite' ); ?>
					</p>
					<textarea id="cbio_logs_textarea" rows="30" style="width: 100%; resize: none;" readonly><?php echo esc_textarea( implode( "\n", $logs ) ); ?></textarea>

					<div style="margin-top: 10px;">
						<button id="cbio_copy_logs_button" class="button" style="margin-right: 10px;">
							<?php esc_html_e( 'Copy Logs', 'coding-bunny-image-optimizer-lite' ); ?>
						</button>

						<form method="post" style="display: inline;">
							<?php wp_nonce_field( 'cbio_clear_logs_action', 'cbio_clear_logs_nonce' ); ?>
							<button type="submit" name="cbio_clear_logs" class="button button-primary">
								<?php esc_html_e( 'Empty Logs', 'coding-bunny-image-optimizer-lite' ); ?>
							</button>
						</form>
					</div>
				</div>
			</div>
		</div>
		<p>
			© <?php echo esc_html(gmdate('Y')); ?> - 
			<?php esc_html_e('Powered by CodingBunny', 'coding-bunny-image-optimizer-lite'); ?> |
			<a href="https://coding-bunny.com/support/" target="_blank" rel="noopener"><?php esc_html_e('Support', 'coding-bunny-image-optimizer-lite'); ?></a> |
			<a href="https://coding-bunny.com/documentation/image-optimizer-doc/" target="_blank" rel="noopener"><?php esc_html_e('Documentation', 'coding-bunny-image-optimizer-lite'); ?></a> |
			<a href="https://coding-bunny.com/changelog/" target="_blank" rel="noopener"><?php esc_html_e('Changelog', 'coding-bunny-image-optimizer-lite'); ?></a> |
			<a href="https://coding-bunny.com/image-optimizer/" target="_blank" rel="noopener" style="font-weight: bold; color: red;"><?php esc_html_e('Upgrade to PRO', 'coding-bunny-image-optimizer-lite'); ?></a>	
		</p>

		<script>
			document.getElementById('cbio_copy_logs_button').addEventListener('click', function() {
				const textarea = document.getElementById('cbio_logs_textarea');
				textarea.select();
				textarea.setSelectionRange(0, textarea.value.length);
				document.execCommand('copy');
				alert('<?php esc_html_e( 'Logs copied to clipboard.', 'coding-bunny-image-optimizer-lite' ); ?>');
			});
			</script>
		</div>
		<?php
	}