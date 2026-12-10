<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function cbio_attachment_panel_keys() {
	return (array) apply_filters(
		'cbio_attachment_panel_fields',
		array( 'image_category', 'cbio_rename', 'cbio_cbip_prot', 'cbio_watermark_status', 'cbio_replace', 'cbio_usage' )
	);
}

function cbio_attachment_panel( $form_fields, $post ) {
	if ( ! is_array( $form_fields ) || ! $post ) {
		return $form_fields;
	}

	$rows = '';
	foreach ( cbio_attachment_panel_keys() as $key ) {
		if ( empty( $form_fields[ $key ] ) || ! isset( $form_fields[ $key ]['html'] ) ) {
			continue;
		}
		$field = $form_fields[ $key ];
		unset( $form_fields[ $key ] );

		$rows .= '<div class="cbio-ap-row cbio-ap-row--' . esc_attr( $key ) . '">';
		$rows .= '<div class="cbio-ap-label">' . esc_html( (string) ( $field['label'] ?? '' ) ) . '</div>';
		$rows .= '<div class="cbio-ap-field">' . $field['html'];
		if ( ! empty( $field['helps'] ) ) {
			$rows .= '<p class="cbio-ap-help">' . esc_html( (string) $field['helps'] ) . '</p>';
		}
		$rows .= '</div></div>';
	}

	if ( '' === $rows ) {
		return $form_fields;
	}

	$style = '<style>'
		. '.compat-field-cbio_panel>th,.compat-field-cbio_panel .label{display:none!important}'
		. '.compat-field-cbio_panel>td,.compat-field-cbio_panel .field{display:block!important;float:none!important;width:100%!important;max-width:none!important;margin:0!important;padding:0!important}'
		. '.compat-field-cbio_panel{display:block;width:100%}'
		. '.cbio-ap-field .cbio-rename-input{width:calc(100% - 50px)!important}'
		. '.cbio-attachment-panel{margin:12px 0 4px;border:1px solid #dcdcde;border-left:3px solid #873eff;border-radius:4px;background:#fbf8ff;overflow:hidden}'
		. '.cbio-ap-title{display:flex;align-items:center;gap:6px;padding:8px 10px;border-bottom:1px solid #ece4fb;background:#f4ecff;font-size:12px;font-weight:600;color:#3c1a78}'
		. '.cbio-ap-title .dashicons{width:16px;height:16px;font-size:16px;color:#873eff}'
		. '.cbio-ap-row{display:flex;flex-wrap:wrap;gap:4px 10px;padding:8px 10px;border-top:1px solid #f0eaf9}'
		. '.cbio-ap-row:first-of-type{border-top:0}'
		. '.cbio-ap-label{flex:0 0 90px;padding-top:4px;font-size:12px;font-weight:600;color:#50575e}'
		. '.cbio-ap-field{flex:1 1 160px;min-width:0;font-size:12px}'
		. '.cbio-ap-field select,.cbio-ap-field input[type=text]{max-width:100%}'
		. '.cbio-ap-field p{margin:4px 0 0}'
		. '.cbio-ap-field ul{margin:4px 0 0;padding:0;list-style:none}'
		. '.cbio-ap-field li{margin:0 0 3px}'
		. '.cbio-ap-help{color:#646970;font-style:italic}'
		. '.cbio-attachment-panel .button{display:inline-flex;align-items:center;min-height:28px;padding:0 10px;border:1px solid #1d2327;border-radius:3px;background:#fff;color:#1d2327;box-shadow:none;font-size:12px;line-height:1.4}'
		. '.cbio-attachment-panel .button:hover,.cbio-attachment-panel .button:focus{opacity:.7;background:#fff;color:#1d2327;border-color:#1d2327}'
		. '</style>';

	$form_fields['cbio_panel'] = array(
		'label' => '',
		'input' => 'html',
		'html'  => $style . '<div class="cbio-attachment-panel"><div class="cbio-ap-title"><span class="dashicons dashicons-images-alt2" aria-hidden="true"></span>' . esc_html__( 'CodingBunny Image Optimizer', 'coding-bunny-image-optimizer-lite' ) . '</div>' . $rows . '</div>',
	);

	return $form_fields;
}
add_filter( 'attachment_fields_to_edit', 'cbio_attachment_panel', 999, 2 );
