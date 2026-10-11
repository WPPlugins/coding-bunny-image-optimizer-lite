<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/watermark-cache-buster.php';

if ( is_admin() ) {
	require_once __DIR__ . '/admin/image-watermark.php';
} else {
	add_action(
		'rest_api_init',
		static function () {
			require_once __DIR__ . '/admin/image-watermark.php';
			if ( empty( $GLOBALS['cbio_watermarker'] ) ) {
				$GLOBALS['cbio_watermarker'] = new CBIO_Watermarker();
			}
		}
	);
}
