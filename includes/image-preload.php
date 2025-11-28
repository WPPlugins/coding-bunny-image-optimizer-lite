<?php

if ( ! defined( 'ABSPATH' ) ) exit;

function cbio_preload_lcp_image() {
    if ( ! is_singular() ) return;

    $preload_enabled = get_option( 'cbio_enable_lcp_preload', '0' );
    if ( $preload_enabled !== '1' ) return;

    global $post;

    $image_url = '';
    $srcset    = '';
    $sizes     = '100vw';

    $thumb_id = get_post_thumbnail_id( $post->ID );
    if ( $thumb_id ) {
        $image_data = wp_get_attachment_image_src( $thumb_id, 'full' );
        if ( $image_data && ! empty( $image_data[0] ) ) {
            $image_url = $image_data[0];
            $srcset    = wp_get_attachment_image_srcset( $thumb_id, 'full' );
        }
    } else {
        if ( preg_match( '/<img[^>]+src=[\'"]([^\'"]+)[\'"][^>]*>/i', $post->post_content, $matches ) ) {
            $image_url = $matches[1];

            if ( preg_match( '/srcset=[\'"]([^\'"]+)[\'"]/', $matches[0], $srcset_matches ) ) {
                $srcset = $srcset_matches[1];
            }
            if ( preg_match( '/sizes=[\'"]([^\'"]+)[\'"]/', $matches[0], $sizes_matches ) ) {
                $sizes = $sizes_matches[1];
            }
        }
    }

    if ( $image_url ) {
        echo '<link rel="preload" as="image" href="' . esc_url( $image_url ) . '"';
        if ( $srcset ) {
            echo ' imagesrcset="' . esc_attr( $srcset ) . '"';
        }
        if ( $sizes ) {
            echo ' imagesizes="' . esc_attr( $sizes ) . '"';
        }
        echo ' fetchpriority="high" />' . "\n";
    }
}
add_action( 'wp_head', 'cbio_preload_lcp_image', 1 );

function cbio_add_fetchpriority_high_to_featured_image( $attr, $attachment, $size ) {
    if ( is_admin() || ! is_singular() ) return $attr;

    $preload_enabled = get_option( 'cbio_enable_lcp_preload', '0' );
    if ( $preload_enabled !== '1' ) return $attr;

    if ( $attachment->ID === get_post_thumbnail_id( get_the_ID() ) ) {
        $attr['fetchpriority'] = 'high';
        if ( isset( $attr['loading'] ) ) unset( $attr['loading'] );
    }
    return $attr;
}
add_filter( 'wp_get_attachment_image_attributes', 'cbio_add_fetchpriority_high_to_featured_image', 10, 3 );

function cbio_add_fetchpriority_to_first_img_in_content( $content ) {
    if ( ! is_singular() || is_admin() ) return $content;

    $preload_enabled = get_option( 'cbio_enable_lcp_preload', '0' );
    if ( $preload_enabled !== '1' ) return $content;

    $content = preg_replace_callback(
        '/<img(?![^>]*fetchpriority)[^>]+>/i',
        function ( $match ) {
            $img = $match[0];
            $img = preg_replace( '/\sloading=("|\')lazy\1/i', '', $img );
            $img = preg_replace( '/\/?>$/', ' fetchpriority="high"$0', $img, 1 );
            return $img;
        },
        $content,
        1
    );

    return $content;
}
add_filter( 'the_content', 'cbio_add_fetchpriority_to_first_img_in_content', 20 );