<?php

defined('ABSPATH') || exit;

function cbio_cbip_is_protected_image_request() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $cbip_prot   = isset( $_GET['cbip-prot'] ) ? sanitize_text_field( wp_unslash( $_GET['cbip-prot'] ) ) : '';

    return strpos( $request_uri, '/protect-image/' ) !== false || $cbip_prot === '1';
}

function cbio_cbip_add_uncached_urls( $urls ) {
    $urls[] = '/protect-image/'; 
    $urls[] = '/protect-image/(.*)'; 
    $urls[] = '/cbip-prot=1(.*)';
    $urls[] = 'cbip-prot=1';
    return $urls;
}

function cbio_cbip_maybe_do_cache( $do_cache ) {
    return cbio_cbip_is_protected_image_request() ? false : $do_cache;
}

function cbio_cbip_maybe_bypass_cache( $bypass ) {
     return cbio_cbip_is_protected_image_request() ? true : $bypass;
}

function cbio_cbip_generate_blank_image( $width = 300, $height = 300 ) {
    if ( ! function_exists( 'imagecreatetruecolor' ) ) {
        status_header( 404 );
        return;
    }
    if ( ! headers_sent() ) {
        header( 'Content-Type: image/png' );
        header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
    }
    $image = imagecreatetruecolor($width, $height);
    $backgroundColor = imagecolorallocate($image, 240, 240, 240);
    imagefill($image, 0, 0, $backgroundColor);
    imagepng($image);
    imagedestroy($image);    
}

function cbio_cbip_get_image_size_by_id( $id, $url ) {
    $meta = wp_get_attachment_metadata( $id );
    if ( ! $meta || empty( $meta['sizes'] ) ) {
        return 'full';
    }
    if ( preg_match('/-(\d+)x(\d+)\.(jpg|jpeg|png|gif|webp|avif)$/i', $url, $m) ) {
        $w = (int) $m[1];
        $h = (int) $m[2];

        foreach ( $meta['sizes'] as $name => $data ) {
            if ( $data['width'] == $w && $data['height'] == $h ) {
                return $name;
            }
        }
    }
    return 'full';
}
function cbio_cbip_get_image_dimensions( $attachment_id, $size = 'full' ) {
    if ( is_array( $size ) && isset( $size[0], $size[1] ) && (int) $size[0] > 0 && (int) $size[1] > 0 ) {
        return array( (int) $size[0], (int) $size[1] );
    }

    $meta = wp_get_attachment_metadata( $attachment_id );

    if ( is_string( $size ) && isset( $meta['sizes'][ $size ]['width'], $meta['sizes'][ $size ]['height'] ) ) {
        return array( (int) $meta['sizes'][ $size ]['width'], (int) $meta['sizes'][ $size ]['height'] );
    }

    if ( ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
        return array( (int) $meta['width'], (int) $meta['height'] );
    }

    return array( 800, 600 );
}

function cbio_cbip_get_preview_data( $attachment_id ) {
    $file = get_attached_file( $attachment_id );
    if ( ! $file || ! file_exists( $file ) ) {
        return '';
    }

    $mtime  = (int) filemtime( $file );
    $cached = get_post_meta( $attachment_id, '_cbip_preview', true );
    if ( is_array( $cached ) && isset( $cached['mtime'], $cached['data'] ) && (int) $cached['mtime'] === $mtime ) {
        return (string) $cached['data'];
    }

    $data   = '';
    $editor = wp_get_image_editor( $file );
    if ( ! is_wp_error( $editor ) && ! is_wp_error( $editor->resize( 20, 20, false ) ) ) {
        $editor->set_quality( 50 );
        $target = trailingslashit( get_temp_dir() ) . 'cbip-preview-' . $attachment_id . '-' . wp_generate_password( 8, false ) . '.jpg';
        $saved  = $editor->save( $target, 'image/jpeg' );
        if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) && file_exists( $saved['path'] ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
            $contents = file_get_contents( $saved['path'] );
            if ( false !== $contents ) {
                $data = 'data:image/jpeg;base64,' . base64_encode( $contents );
            }
            wp_delete_file( $saved['path'] );
        }
    }

    update_post_meta( $attachment_id, '_cbip_preview', array( 'mtime' => $mtime, 'data' => $data ) );

    return $data;
}

function cbio_cbip_build_placeholder( $width, $height, $label, $preview = '' ) {
    $width   = max( 1, (int) $width );
    $height  = max( 1, (int) $height );
    $min     = min( $width, $height );
    $icon    = max( 10, min( 28, $min / 12 ) );
    $pill_h  = $icon * 1.8;
    $font    = $icon * 0.62;
    $length  = function_exists( 'mb_strlen' ) ? mb_strlen( $label ) : strlen( $label );
    $show    = $min >= 140 && '' !== $label;
    $text_w  = $show ? $length * $font * 0.62 : 0;
    $pad_l   = $pill_h * 0.32;
    $gap     = $show ? $icon * 0.35 : 0;
    $pad_r   = $show ? $pill_h * 0.45 : $pill_h * 0.32;
    $pill_w  = $pad_l + $icon + $gap + $text_w + $pad_r;
    $pill_x  = ( $width - $pill_w ) / 2;
    $pill_y  = ( $height - $pill_h ) / 2;
    $icon_x  = $pill_x + $pad_l;
    $icon_y  = $pill_y + ( $pill_h - $icon ) / 2;
    $blur    = max( 2, round( max( $width, $height ) / 25 ) );
    $f       = static function ( $n ) {
        return rtrim( rtrim( number_format( (float) $n, 2, '.', '' ), '0' ), '.' );
    };

    $svg  = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="' . $width . '" height="' . $height . '" viewBox="0 0 ' . $width . ' ' . $height . '">';
    $svg .= '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#eef1f5"/><stop offset="1" stop-color="#d9dee6"/></linearGradient>';
    $svg .= '<filter id="b" x="0" y="0" width="100%" height="100%"><feGaussianBlur stdDeviation="' . $blur . '"/></filter></defs>';
    $svg .= '<rect width="100%" height="100%" fill="url(#g)"/>';

    if ( '' !== $preview ) {
        $svg .= '<image x="-' . ( 2 * $blur ) . '" y="-' . ( 2 * $blur ) . '" width="' . ( $width + 4 * $blur ) . '" height="' . ( $height + 4 * $blur ) . '" preserveAspectRatio="none" filter="url(#b)" href="' . $preview . '" xlink:href="' . $preview . '"/>';
        $svg .= '<rect width="100%" height="100%" fill="#0f172a" fill-opacity="0.12"/>';
    }

    $svg .= '<rect x="' . $f( $pill_x ) . '" y="' . $f( $pill_y ) . '" width="' . $f( $pill_w ) . '" height="' . $f( $pill_h ) . '" rx="' . $f( $pill_h / 2 ) . '" fill="#ffffff" fill-opacity="0.9"/>';
    $svg .= '<g transform="translate(' . $f( $icon_x ) . ' ' . $f( $icon_y ) . ') scale(' . $f( $icon / 24 ) . ')" fill="none" stroke="#1f2937" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="10.5" width="14" height="10.5" rx="2.5"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/><path d="M12 15v2"/></g>';

    if ( $show ) {
        $svg .= '<text x="' . $f( $icon_x + $icon + $gap ) . '" y="' . $f( $pill_y + $pill_h / 2 ) . '" dominant-baseline="central" font-family="system-ui,-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif" font-size="' . $f( $font ) . '" font-weight="600" fill="#1f2937">' . htmlspecialchars( $label, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '</text>';
    }

    $svg .= '</svg>';

    return 'data:image/svg+xml;base64,' . base64_encode( $svg );
}

function cbio_cbip_get_placeholder( $attachment_id, $size = 'full' ) {
    list( $width, $height ) = cbio_cbip_get_image_dimensions( $attachment_id, $size );

    return cbio_cbip_build_placeholder( $width, $height, cbio_cbip_get_label(), cbio_cbip_get_preview_data( $attachment_id ) );
}

function cbio_cbip_build_badge( $label ) {
    $icon   = 20;
    $font   = 13;
    $length = function_exists( 'mb_strlen' ) ? mb_strlen( $label ) : strlen( $label );
    $height = 36;
    $width  = (int) ceil( 14 + $icon + 8 + $length * $font * 0.62 + 16 );
    $svg    = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="' . $height . '" viewBox="0 0 ' . $width . ' ' . $height . '">';
    $svg   .= '<rect width="' . $width . '" height="' . $height . '" rx="18" fill="#ffffff" fill-opacity="0.9"/>';
    $svg   .= '<g transform="translate(14 8) scale(' . ( $icon / 24 ) . ')" fill="none" stroke="#1f2937" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="10.5" width="14" height="10.5" rx="2.5"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/><path d="M12 15v2"/></g>';
    $svg   .= '<text x="' . ( 14 + $icon + 8 ) . '" y="18" dominant-baseline="central" font-family="system-ui,-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif" font-size="' . $font . '" font-weight="600" fill="#1f2937">' . htmlspecialchars( $label, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '</text>';
    $svg   .= '</svg>';

    return 'data:image/svg+xml;base64,' . base64_encode( $svg );
}

function cbio_cbip_get_settings() {
    $defaults = array(
        'window_blur'     => 1,
        'devtools'        => 1,
        'shortcuts'       => 1,
        'print'           => 1,
        'exclude_editors' => 0,
        'auto_protect'    => 0,
        'label'           => '',
    );
    $saved = get_option( 'cbip_settings', array() );
    return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
}

function cbio_cbip_get_label() {
    $settings = cbio_cbip_get_settings();
    return '' !== trim( (string) $settings['label'] ) ? (string) $settings['label'] : __( 'Image protected', 'coding-bunny-image-optimizer-lite' );
}

function cbio_cbip_image_key( $attachment_id ) {
    return substr( hash_hmac( 'sha256', 'cbip|' . (int) $attachment_id, wp_salt( 'nonce' ) ), 0, 20 );
}

function cbio_cbip_is_valid_key( $attachment_id, $key ) {
    $key = (string) $key;
    if ( '' === $key ) {
        return false;
    }
    return hash_equals( cbio_cbip_image_key( $attachment_id ), $key );
}

function cbio_cbip_count_protected() {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    return (int) $wpdb->get_var(
        "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm
        INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
        WHERE pm.meta_key = '_cbio_cbip_protection' AND pm.meta_value = '1'
        AND p.post_type = 'attachment' AND p.post_status IN ('inherit', 'private')"
    );
}
