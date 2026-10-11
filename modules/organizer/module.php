<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-cborg.php';
require_once __DIR__ . '/includes/class-cborg-ajax-handler.php';

new CBORG_AJAX_Handler();
CodingBunny_Image_Organizer::instance();

function cbio_organizer_module_activate() {
	CodingBunny_Image_Organizer::instance()->on_activation();
}
