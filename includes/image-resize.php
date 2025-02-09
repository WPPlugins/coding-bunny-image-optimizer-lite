<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Resize images on upload
function cbio_lite_resize_image( $file ) {
    $enable_resize = get_option( 'cbio_enable_resize', '1' );
    if ( $enable_resize !== '1' ) {
        return $file;
    }

    $max_width = get_option( 'cbio_max_width', 1000 );
    $max_height = get_option( 'cbio_max_height', 1000 );

    $mime_type = mime_content_type( $file['file'] );
    if ( strpos( $mime_type, 'image' ) === false ) {
        return $file;
    }

    $image_size = getimagesize( $file['file'] );

    if ( ! $image_size ) {
        add_action('admin_notices', function() use ($file) {
            ?>
            <div class="notice notice-error is-dismissible">
                <?php // translators: %s is replaced with the file URL that couldn't be processed ?>
                <p><?php echo esc_html__('Error: Unable to get image dimensions for file %s', 'coding-bunny-image-optimizer-lite') . ' ' . esc_html( esc_url( $file['file'] ) ); ?></p>
            </div>
            <?php
        });
        return $file;
    }

    if ( $image_size[0] <= $max_width && $image_size[1] <= $max_height ) {
        return $file;
    }

    $image_editor = wp_get_image_editor( $file['file'] );
    if ( is_wp_error( $image_editor ) ) {
        add_action('admin_notices', function() use ($file) {
            ?>
            <div class="notice notice-error is-dismissible">
                <?php // translators: %s is replaced with the file URL that couldn't be processed ?>
                <p><?php echo esc_html__('Error: Unable to create image editor for file %s', 'coding-bunny-image-optimizer-lite') . ' ' . esc_html( esc_url( $file['file'] ) ); ?></p>
            </div>
            <?php
        });
        return $file;
    }

    $result = $image_editor->resize( $max_width, $max_height, false );
    if ( is_wp_error( $result ) ) {
        add_action('admin_notices', function() use ($file) {
            ?>
            <div class="notice notice-error is-dismissible">
                <?php // translators: %s is replaced with the file URL that couldn't be processed ?>
                <p><?php echo esc_html__('Error: Unable to get image dimensions for file %s', 'coding-bunny-image-optimizer-lite') . ' ' . esc_html( esc_url( $file['file'] ) ); ?></p>
            </div>
            <?php
        });
        return $file;
    }

    $saved = $image_editor->save( $file['file'] );
    if ( is_wp_error( $saved ) ) {
        add_action('admin_notices', function() use ($file) {
            ?>
            <div class="notice notice-error is-dismissible">
                <?php // translators: %s is replaced with the file URL that couldn't be processed ?>
                <p><?php echo esc_html__('Error: Unable to save resized image for file %s', 'coding-bunny-image-optimizer-lite') . ' ' . esc_html( esc_url( $file['file'] ) ); ?></p>
            </div>
            <?php
        });
    }

    return $file;
}

add_filter( 'wp_handle_upload', 'cbio_lite_resize_image' );

?>