<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/db-manager.php';
require_once __DIR__ . '/admin/image-cleaner.php';

function cbio_cleaner_module_maybe_upgrade_db() {
	CBIC_DB_Manager::instance()->maybe_upgrade();
}
add_action( 'admin_init', 'cbio_cleaner_module_maybe_upgrade_db' );

function cbio_cleaner_module_activate() {
	CBIC_DB_Manager::instance()->maybe_upgrade();
}

function cbio_cleaner_module_deactivate() {
	wp_clear_scheduled_hook( 'cbic_orphan_scan_cron_step' );
	delete_option( 'cbic_orphan_in_progress_' . ( is_multisite() ? get_current_blog_id() : 0 ) );
}
