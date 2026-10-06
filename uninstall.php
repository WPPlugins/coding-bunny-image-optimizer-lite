<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

delete_option( 'cbio_convert_format' );
delete_option( 'cbio_enable_conversion' );
delete_option( 'cbio_quality_webp' );
delete_option( 'cbio_quality_avif' );
delete_option( 'cbio_delete_original' );
delete_option( 'cbio_max_width' );
delete_option( 'cbio_max_height' );
delete_option( 'cbio_enable_resize' );
delete_option( 'cbio_disable_big_image_threshold' );
delete_option( 'cbio_enabled_image_sizes' );
delete_option( 'cbio_show_bulk_options' );
delete_option( 'cbio_batch_size' );
delete_option( 'cbio_enable_auto_alt_text' );
delete_option( 'cbio_remove_metadata' );
delete_option( 'cbio_enable_lazyload' );
delete_option( 'cbio_disable_unused_images' );
delete_option( 'cbio_delete_product_images' );
delete_option( 'watermark_options' );
delete_option( 'cbio_licence_data' );
delete_option( 'cbio_enable_log' );

delete_option( 'cbio_show_bulk_toolbar' ); // legacy

delete_option( 'cbio_alt_method' );
delete_option( 'cbio_ai_provider' );
delete_option( 'cbio_ai_api_key' );
delete_option( 'cbio_ai_model' );
delete_option( 'cbio_ai_language' );
delete_option( 'cbio_ai_max_length' );
delete_option( 'cbio_ai_last_error' );
delete_option( 'cbio_ai_instructions' );
delete_option( 'cbio_ai_prefix' );
delete_option( 'cbio_ai_suffix' );
delete_option( 'cbio_ai_use_keyphrase' );
delete_option( 'cbio_alt_update_title' );
delete_option( 'cbio_alt_update_caption' );
delete_option( 'cbio_alt_update_description' );
delete_option( 'cbio_alt_sync_content' );
delete_option( 'cbio_alt_protected_words' );
delete_transient( 'cbio_alt_coverage' );
delete_post_meta_by_key( '_cbio_alt_force' );
delete_post_meta_by_key( '_cbio_alt_pending_ai' );
wp_unschedule_hook( 'cbio_ai_alt_for_attachment' );

delete_transient( 'cbio_image_stats' );
delete_transient( 'cbio_plugin_update_info' );

?>