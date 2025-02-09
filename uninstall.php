<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

delete_option( 'cbio_max_width' );
delete_option( 'cbio_max_height' );
delete_option( 'cbio_convert_format' );
delete_option( 'cbio_enable_resize' );
delete_option( 'cbio_enable_conversion' );
delete_option( 'cbio_delete_original' );
delete_option( 'cbio_disable_big_image_threshold' );