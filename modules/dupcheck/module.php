<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBIO_Duplicate_Check {

	const META      = '_cbio_file_hash';
	const SRC_META  = '_cbio_source_hash';
	const CRON      = 'cbio_dupcheck_index';
	const CURSOR    = 'cbio_dupcheck_last_id';

	private $pending_hash = '';

	public function __construct() {
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'check_upload' ), 3 );
		add_filter( 'wp_handle_sideload_prefilter', array( $this, 'check_upload' ), 3 );
		add_action( 'add_attachment', array( $this, 'store_hash' ), 5 );
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'refresh_hash' ), 99, 2 );
		add_action( self::CRON, array( $this, 'index_batch' ) );
		add_filter( 'cron_schedules', array( $this, 'schedule' ) );

		add_action( 'init', array( $this, 'maybe_schedule' ) );
	}

	public function maybe_schedule() {
		if ( ! wp_next_scheduled( self::CRON ) && false === get_option( self::CURSOR . '_done', false ) ) {
			wp_schedule_event( time() + 30, 'cbio_minute', self::CRON );
		}
	}

	public function schedule( $schedules ) {
		$schedules['cbio_minute'] = array(
			'interval' => MINUTE_IN_SECONDS,
			'display'  => __( 'Every minute', 'coding-bunny-image-optimizer-lite' ),
		);
		return $schedules;
	}

	private static function is_image_name( $name ) {
		return (bool) preg_match( '/\.(jpe?g|jpe|png|gif|webp|avif|heic|bmp|tiff?)$/i', (string) $name );
	}

	public static function find( $hash, $exclude = 0 ) {
		global $wpdb;
		if ( '' === (string) $hash ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key IN (%s, %s) AND pm.meta_value = %s AND p.post_type = 'attachment' AND p.post_status IN ('inherit','private') AND p.ID <> %d
				ORDER BY p.ID ASC LIMIT 1",
				self::META,
				self::SRC_META,
				$hash,
				(int) $exclude
			)
		);
	}

	public function check_upload( $file ) {
		if ( ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_readable( $file['tmp_name'] ) || ! self::is_image_name( $file['name'] ?? '' ) ) {
			return $file;
		}
		$hash               = (string) hash_file( 'sha256', $file['tmp_name'] );
		$this->pending_hash = $hash;
		$existing           = self::find( $hash );
		if ( $existing && apply_filters( 'cbio_dupcheck_block', true, $existing, $file ) ) {
			$title = get_the_title( $existing );
			$file['error'] = sprintf(
				/* translators: 1: image title, 2: attachment ID, 3: upload date. */
				__( 'This image is already in the Media Library as "%1$s" (ID %2$d, uploaded on %3$s). Use the existing image instead of uploading it again.', 'coding-bunny-image-optimizer-lite' ),
				'' !== $title ? $title : wp_basename( (string) get_attached_file( $existing ) ),
				$existing,
				get_the_date( '', $existing )
			);
		}
		return $file;
	}

	public function store_hash( $attachment_id ) {
		if ( '' !== $this->pending_hash ) {
			update_post_meta( $attachment_id, self::SRC_META, $this->pending_hash );
			$this->pending_hash = '';
		}
	}

	public function refresh_hash( $metadata, $attachment_id ) {
		$file = get_attached_file( $attachment_id, true );
		if ( $file && is_file( $file ) && self::is_image_name( $file ) ) {
			update_post_meta( $attachment_id, self::META, hash_file( 'sha256', $file ) );
		}
		return $metadata;
	}

	public function index_batch() {
		global $wpdb;
		$last = (int) get_option( self::CURSOR, 0 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE %s AND ID > %d ORDER BY ID ASC LIMIT 100", 'image/%', $last ) );
		if ( empty( $ids ) ) {
			update_option( self::CURSOR . '_done', 1, false );
			wp_clear_scheduled_hook( self::CRON );
			return;
		}
		foreach ( $ids as $id ) {
			$id   = (int) $id;
			$file = get_attached_file( $id, true );
			if ( $file && is_file( $file ) && ! get_post_meta( $id, self::META, true ) ) {
				update_post_meta( $id, self::META, hash_file( 'sha256', $file ) );
			}
			$meta = wp_get_attachment_metadata( $id );
			if ( $file && is_array( $meta ) && ! empty( $meta['original_image'] ) && ! get_post_meta( $id, self::SRC_META, true ) ) {
				$original = trailingslashit( dirname( $file ) ) . wp_basename( $meta['original_image'] );
				if ( is_file( $original ) ) {
					update_post_meta( $id, self::SRC_META, hash_file( 'sha256', $original ) );
				}
			}
			$last = $id;
		}
		update_option( self::CURSOR, $last, false );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
	}
}

new CBIO_Duplicate_Check();

function cbio_dupcheck_module_deactivate() {
	CBIO_Duplicate_Check::deactivate();
}
