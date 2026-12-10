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
delete_metadata( 'term', 0, 'cborg_order', '', true );
delete_metadata( 'term', 0, '_cborg_term_color', '', true );
wp_unschedule_hook( 'cbio_ai_alt_for_attachment' );

delete_transient( 'cbio_image_stats' );
delete_transient( 'cbio_plugin_update_info' );

delete_option( 'cbio_active_modules' );
delete_option( 'cbio_legacy_data_removed' );
delete_transient( 'cbio_legacy_addons_deactivated' );

global $wpdb;

wp_clear_scheduled_hook( 'cbic_orphan_scan_cron_step' );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( 'cbic_' ) . '%',
		$wpdb->esc_like( '_transient_cbic_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_cbic_' ) . '%'
	)
);

foreach ( array( 'cbic_scan_runs', 'cbic_scan_items', 'cbic_attachment_usage' ) as $cbio_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$cbio_table_name = esc_sql( $wpdb->prefix . $cbio_table );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS {$cbio_table_name}" );
}

delete_option( 'cborg_color_meta_migrated' );
delete_option( 'cborg_uncategorized_term_id' );

delete_post_meta_by_key( '_cbio_cbip_protection' );
delete_option( 'cbip_settings' );
delete_option( 'cbio_renamer_settings' );
delete_option( 'cbio_upload_rules' );
delete_option( 'cbio_featured_settings' );
delete_option( 'cbio_external_scan' );
delete_option( 'cbio_external_state' );
delete_option( 'cbio_external_exclude' );
delete_option( 'cbio_dupcheck_last_id' );
delete_option( 'cbio_dupcheck_last_id_done' );
delete_option( 'cbic_scan_state_unused' );
delete_option( 'cbic_scan_state_duplicate' );
wp_clear_scheduled_hook( 'cbio_dupcheck_index' );
delete_post_meta_by_key( '_cbio_file_hash' );
delete_post_meta_by_key( '_cbic_keep' );
delete_metadata( 'user', 0, 'cbic_unused_per_page', '', true );
delete_metadata( 'user', 0, 'cbic_unused_view', '', true );
delete_post_meta_by_key( '_cbio_source_hash' );
delete_post_meta_by_key( '_cbio_media_version' );
delete_post_meta_by_key( '_cbip_preview' );

delete_option( 'watermark_options' );
if ( is_multisite() ) {
	delete_site_option( 'watermark_options' );
}
delete_transient( 'cbio_backup_stats' );
delete_post_meta_by_key( '_cbio_watermarked' );
delete_post_meta_by_key( '_cbio_watermark_version' );

$cbio_upload_dir = wp_get_upload_dir();
if ( ! empty( $cbio_upload_dir['basedir'] ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	global $wp_filesystem;
	if ( empty( $wp_filesystem ) ) {
		WP_Filesystem();
	}

	$cbio_backup_dir = trailingslashit( $cbio_upload_dir['basedir'] ) . 'cbio_watermark_backups/';
	if ( ! empty( $wp_filesystem ) && $wp_filesystem->is_dir( $cbio_backup_dir ) ) {
		$wp_filesystem->rmdir( $cbio_backup_dir, true );
	}
}

wp_cache_flush();
