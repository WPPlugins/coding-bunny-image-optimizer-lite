<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CBIP_VERSION', CBIO_VERSION );
define( 'CBIP_PLUGIN_DIR', untrailingslashit( __DIR__ ) );

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/class-cbip-image-protector.php';

new CBIP_Image_Protector();

if ( is_admin() ) {
	require_once __DIR__ . '/includes/admin-page.php';
	new CBIO_Protector_Settings();
}
