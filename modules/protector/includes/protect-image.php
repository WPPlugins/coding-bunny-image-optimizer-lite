<?php
defined( 'ABSPATH' ) || exit;

$cbio_pi_referer  = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
$cbio_pi_dest     = isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) : '';
$cbio_pi_mode     = isset( $_SERVER['HTTP_SEC_FETCH_MODE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_MODE'] ) ) : '';
// phpcs:disable WordPress.Security.NonceVerification.Recommended
$cbio_pi_image_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
$cbio_pi_key      = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
$cbio_pi_size     = isset( $_GET['size'] ) ? wp_unslash( $_GET['size'] ) : 'full'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
// phpcs:enable

if (
	'' === $cbio_pi_referer
	|| 0 !== strpos( $cbio_pi_referer, get_home_url() )
	|| ! $cbio_pi_image_id
	|| 'image' !== $cbio_pi_dest
	|| 'navigate' === $cbio_pi_mode
	|| 'attachment' !== get_post_type( $cbio_pi_image_id )
	|| ! cbio_cbip_is_valid_key( $cbio_pi_image_id, $cbio_pi_key )
) {
	status_header( 403 );
	nocache_headers();
	exit;
}

$cbio_pi_file = get_attached_file( $cbio_pi_image_id );
$cbio_pi_meta = wp_get_attachment_metadata( $cbio_pi_image_id );
$cbio_pi_dir  = $cbio_pi_file ? dirname( $cbio_pi_file ) : '';

if ( is_array( $cbio_pi_size ) && isset( $cbio_pi_size[0], $cbio_pi_size[1] ) ) {
	$cbio_pi_named = image_get_intermediate_size( $cbio_pi_image_id, array( absint( $cbio_pi_size[0] ), absint( $cbio_pi_size[1] ) ) );
	if ( $cbio_pi_named && ! empty( $cbio_pi_named['file'] ) && is_file( $cbio_pi_dir . '/' . wp_basename( $cbio_pi_named['file'] ) ) ) {
		$cbio_pi_file = $cbio_pi_dir . '/' . wp_basename( $cbio_pi_named['file'] );
	}
} elseif ( is_string( $cbio_pi_size ) ) {
	$cbio_pi_size = sanitize_key( $cbio_pi_size );
	if ( 'full' !== $cbio_pi_size && ! empty( $cbio_pi_meta['sizes'][ $cbio_pi_size ]['file'] ) ) {
		$cbio_pi_candidate = $cbio_pi_dir . '/' . wp_basename( $cbio_pi_meta['sizes'][ $cbio_pi_size ]['file'] );
		if ( is_file( $cbio_pi_candidate ) ) {
			$cbio_pi_file = $cbio_pi_candidate;
		}
	}
}

if ( ! $cbio_pi_file || ! is_file( $cbio_pi_file ) ) {
	cbio_cbip_generate_blank_image();
	exit;
}

$cbio_pi_type = wp_check_filetype( $cbio_pi_file );
$cbio_pi_mime = ! empty( $cbio_pi_type['type'] ) ? $cbio_pi_type['type'] : 'application/octet-stream';

while ( ob_get_level() > 0 ) {
	ob_end_clean();
}

status_header( 200 );
header( 'Coding-Bunny-Image-Protector: Protected' );
header( 'Content-Type: ' . $cbio_pi_mime );
header( 'Content-Length: ' . filesize( $cbio_pi_file ) );
header( 'Content-Disposition: inline' );
header( 'X-Content-Type-Options: nosniff' );
header( 'Expires: Thu, 01 Jan 1970 00:00:00 GMT' );
header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
header( 'Pragma: no-cache' );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
readfile( $cbio_pi_file );
exit;
