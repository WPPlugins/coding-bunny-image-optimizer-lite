<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function cbio_add_log_entry( $message ) {
    $enable_log = get_option('cbio_enable_log', '1');
    if ($enable_log !== '1') {
        return;
    }
    $upload_dir = wp_upload_dir();
    $log_file = trailingslashit($upload_dir['basedir']) . 'cbio-logs.log';
    $timestamp = '[' . current_time( 'Y-m-d H:i:s' ) . '] ';
    @file_put_contents( $log_file, $timestamp . $message . PHP_EOL, FILE_APPEND | LOCK_EX );
}

function cbio_ajax_get_log_content() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => 'Unauthorized' ], 403 );
    }
    $upload_dir = wp_upload_dir();
    $log_file = trailingslashit($upload_dir['basedir']) . 'cbio-logs.log';
    $max_lines = 1000;
    if ( !file_exists( $log_file ) ) {
        wp_send_json_success( [ 'log' => '' ] );
    }
    $lines = @file( $log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
    $output = $lines ? array_slice( $lines, -$max_lines ) : [];
    wp_send_json_success( [ 'log' => implode( "\n", $output ) ] );
}
add_action( 'wp_ajax_cbio_get_log_content', 'cbio_ajax_get_log_content' );

function cbio_ajax_clear_log_content() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => 'Unauthorized' ], 403 );
    }
    $upload_dir = wp_upload_dir();
    $log_file = trailingslashit($upload_dir['basedir']) . 'cbio-logs.log';
    if ( file_exists($log_file) ) {
        @unlink($log_file);
        if ( file_exists($log_file) ) {
            @file_put_contents($log_file, '');
        }
    }
    wp_send_json_success( [ 'message' => 'Log successfully cleared.' ] );
}
add_action( 'wp_ajax_cbio_clear_log_content', 'cbio_ajax_clear_log_content' );

function cbio_ajax_set_log_enabled() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => 'Unauthorized' ], 403 );
    }
    $enabled = isset($_POST['enabled']) && $_POST['enabled'] === '1' ? '1' : '0';
    update_option('cbio_enable_log', $enabled);
    wp_send_json_success(['enabled' => $enabled]);
}
add_action('wp_ajax_cbio_set_log_enabled', 'cbio_ajax_set_log_enabled');

function cbio_render_image_log_page() {
    $enable_log = get_option('cbio_enable_log', '1');
    ?>
    <div class="wrap">
        <h1><?php esc_html_e( 'CodingBunny Image Optimizer PRO', 'coding-bunny-image-optimizer' ); ?> 
            <span>v<?php echo defined('CBIO_VERSION') ? esc_html( CBIO_VERSION ) : ''; ?></span>
        </h1>
        <div class="cbio-content">
            <div class="cbio-section">
                <div class="cbio-header-section">
                    <h3><?php esc_html_e( 'Logs', 'coding-bunny-image-optimizer' ); ?></h3>
                    <p>
                        <?php esc_html_e( 'Enable or disable log file creation. Click "Show Log" to display the log content. You can also copy or clear the log.', 'coding-bunny-image-optimizer' ); ?>
                    </p>
                    <label style="display:inline-block;margin-bottom:10px;">
                        <input type="checkbox" id="cbio_enable_log_checkbox" value="1" <?php checked($enable_log, '1'); ?> />
                        <?php esc_html_e('Enable log file creation (recommended for debugging)', 'coding-bunny-image-optimizer'); ?>
                    </label>
                    <br/>
                    <button id="cbio_show_logs_button" class="button" style="margin-right: 10px;">
                        <?php esc_html_e( 'Show Log', 'coding-bunny-image-optimizer' ); ?>
                    </button>
                    <button id="cbio_copy_logs_button" class="button" style="margin-right: 10px;" disabled>
                        <?php esc_html_e( 'Copy Log', 'coding-bunny-image-optimizer' ); ?>
                    </button>
                    <button id="cbio_clear_logs_button" class="button button-danger" style="margin-right: 10px;">
                        <?php esc_html_e( 'Clear Log', 'coding-bunny-image-optimizer' ); ?>
                    </button>
                    <textarea id="cbio_logs_textarea" rows="30" style="width: 100%; resize: none; margin-top:10px;" readonly placeholder="No log loaded yet..."></textarea>
                </div>
            </div>
        </div>
        <script>
        jQuery(document).ready(function($){
            $('#cbio_enable_log_checkbox').on('change', function(){
                var enabled = $(this).is(':checked') ? '1' : '0';
                $.post(ajaxurl, { action: 'cbio_set_log_enabled', enabled: enabled }, function(response){
                    if(response.success) {
                        // Optionally show a notice
                    }
                });
            });
            $('#cbio_show_logs_button').on('click', function(){
                $('#cbio_logs_textarea').val("Loading log...");
                $.post(ajaxurl, { action: 'cbio_get_log_content' }, function(response){
                    if(response.success) {
                        $('#cbio_logs_textarea').val(response.data.log);
                        $('#cbio_copy_logs_button').prop('disabled', !response.data.log.length);
                    } else {
                        $('#cbio_logs_textarea').val("Error: " + (response.data && response.data.message ? response.data.message : ''));
                        $('#cbio_copy_logs_button').prop('disabled', true);
                    }
                });
            });
            $('#cbio_copy_logs_button').on('click', function(){
                const textarea = document.getElementById('cbio_logs_textarea');
                textarea.select();
                textarea.setSelectionRange(0, textarea.value.length);
                document.execCommand('copy');
                alert('<?php esc_html_e( 'Logs copied to clipboard.', 'coding-bunny-image-optimizer' ); ?>');
            });
            $('#cbio_clear_logs_button').on('click', function(){
                if( confirm('Are you sure you want to clear the log?') ){
                    $.post(ajaxurl, { action: 'cbio_clear_log_content' }, function(response){
                        if(response.success) {
                            $('#cbio_logs_textarea').val('');
                            $('#cbio_copy_logs_button').prop('disabled', true);
                            alert(response.data.message);
                        }
                    });
                }
            });
        });
        </script>
    </div>
    <?php
}