<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBIO_Safe_SVG {

	private static $elements = array(
		'svg', 'g', 'defs', 'title', 'desc', 'symbol', 'use', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
		'text', 'tspan', 'textpath', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'pattern', 'marker',
		'filter', 'fegaussianblur', 'feoffset', 'feblend', 'fecolormatrix', 'fecomposite', 'feflood', 'femerge', 'femergenode',
		'femorphology', 'fedropshadow', 'feturbulence', 'fedisplacementmap', 'fecomponenttransfer', 'fefunca', 'fefuncb',
		'fefuncg', 'fefuncr', 'image', 'switch', 'metadata', 'style',
	);

	private static $attributes = array(
		'id', 'class', 'style', 'x', 'y', 'x1', 'x2', 'y1', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'fx', 'fy', 'width', 'height', 'viewbox',
		'preserveaspectratio', 'd', 'points', 'transform', 'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width',
		'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-opacity',
		'opacity', 'color', 'display', 'visibility', 'clip-path', 'clip-rule', 'clippathunits', 'mask', 'maskunits',
		'maskcontentunits', 'filter', 'filterunits', 'primitiveunits', 'gradientunits', 'gradienttransform', 'spreadmethod',
		'offset', 'stop-color', 'stop-opacity', 'patternunits', 'patterncontentunits', 'patterntransform', 'markerwidth',
		'markerheight', 'markerunits', 'orient', 'refx', 'refy', 'marker-start', 'marker-mid', 'marker-end', 'font-family',
		'font-size', 'font-weight', 'font-style', 'text-anchor', 'dominant-baseline', 'alignment-baseline', 'letter-spacing',
		'word-spacing', 'text-decoration', 'dx', 'dy', 'rotate', 'textlength', 'lengthadjust', 'startoffset', 'in', 'in2',
		'result', 'stddeviation', 'mode', 'type', 'values', 'operator', 'k1', 'k2', 'k3', 'k4', 'flood-color', 'flood-opacity',
		'radius', 'basefrequency', 'numoctaves', 'seed', 'stitchtiles', 'scale', 'xchannelselector', 'ychannelselector',
		'tablevalues', 'slope', 'intercept', 'amplitude', 'exponent', 'href', 'xlink:href', 'xmlns', 'xmlns:xlink', 'version',
		'xml:space', 'enable-background', 'mix-blend-mode', 'isolation', 'vector-effect', 'shape-rendering', 'image-rendering',
		'color-interpolation-filters', 'paint-order', 'overflow', 'aria-hidden', 'aria-label', 'role', 'focusable',
	);

	public function __construct() {
		add_filter( 'upload_mimes', array( $this, 'mimes' ) );
		add_filter( 'wp_check_filetype_and_ext', array( $this, 'check_filetype' ), 10, 4 );
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'sanitize_upload' ), 5 );
		add_filter( 'wp_handle_sideload_prefilter', array( $this, 'sanitize_upload' ), 5 );
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'metadata' ), 10, 2 );
		add_filter( 'wp_prepare_attachment_for_js', array( $this, 'prepare_js' ), 10, 3 );
		add_filter( 'wp_get_attachment_image_src', array( $this, 'image_src' ), 10, 4 );
		add_action( 'admin_head', array( $this, 'admin_css' ) );
	}

	public static function user_can_upload() {
		$allowed = current_user_can( 'unfiltered_html' ) || current_user_can( 'manage_options' );
		return (bool) apply_filters( 'cbio_svg_user_can_upload', $allowed );
	}

	public function mimes( $mimes ) {
		if ( self::user_can_upload() ) {
			$mimes['svg'] = 'image/svg+xml';
		}
		return $mimes;
	}

	public function check_filetype( $data, $file, $filename, $mimes ) {
		if ( 'svg' === strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) ) && self::user_can_upload() && empty( $data['type'] ) ) {
			$data['ext']             = 'svg';
			$data['type']            = 'image/svg+xml';
			$data['proper_filename'] = false;
		}
		return $data;
	}

	public function sanitize_upload( $file ) {
		if ( empty( $file['name'] ) || 'svg' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
			return $file;
		}
		if ( ! self::user_can_upload() ) {
			$file['error'] = __( 'You are not allowed to upload SVG files.', 'coding-bunny-image-optimizer-lite' );
			return $file;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$content = isset( $file['tmp_name'] ) && is_readable( $file['tmp_name'] ) ? file_get_contents( $file['tmp_name'] ) : false;
		$clean   = false !== $content ? self::sanitize( $content ) : false;
		if ( false === $clean ) {
			$file['error'] = __( 'This SVG file could not be made safe and was not uploaded.', 'coding-bunny-image-optimizer-lite' );
			return $file;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $file['tmp_name'], $clean );
		$file['size'] = strlen( $clean );
		return $file;
	}

	public static function sanitize( $content ) {
		if ( ! class_exists( 'DOMDocument' ) ) {
			return false;
		}
		if ( 0 === strpos( $content, "\x1f\x8b" ) ) {
			$content = function_exists( 'gzdecode' ) ? gzdecode( $content ) : false;
			if ( false === $content ) {
				return false;
			}
		}
		if ( preg_match( '/<!DOCTYPE|<!ENTITY/i', $content ) ) {
			return false;
		}
		$content = preg_replace( '/<\?xml[^>]*\?>/i', '', $content );
		$content = preg_replace( '/<\?[\s\S]*?\?>/', '', $content );

		$previous = libxml_use_internal_errors( true );
		$dom      = new DOMDocument();
		$loaded   = $dom->loadXML( trim( $content ), LIBXML_NONET | LIBXML_NOBLANKS );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( ! $loaded || ! $dom->documentElement || 'svg' !== strtolower( $dom->documentElement->localName ) ) {
			return false;
		}

		self::clean_node( $dom->documentElement );

		$output = $dom->saveXML( $dom->documentElement );
		return false === $output ? false : '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $output;
	}

	private static function safe_url( $value ) {
		$value = strtolower( preg_replace( '/[\s\x00-\x1f]+/', '', html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		if ( '' === $value || '#' === $value[0] ) {
			return true;
		}
		return (bool) preg_match( '#^data:image/(png|jpe?g|gif|webp);base64,#', $value );
	}

	private static function clean_node( DOMNode $node ) {
		$children = array();
		foreach ( $node->childNodes as $child ) {
			$children[] = $child;
		}
		foreach ( $children as $child ) {
			if ( XML_ELEMENT_NODE === $child->nodeType ) {
				if ( ! in_array( strtolower( $child->localName ), self::$elements, true ) ) {
					$node->removeChild( $child );
					continue;
				}
				self::clean_node( $child );
			} elseif ( XML_PI_NODE === $child->nodeType || XML_COMMENT_NODE === $child->nodeType ) {
				$node->removeChild( $child );
			} elseif ( XML_CDATA_SECTION_NODE === $child->nodeType && 'style' !== strtolower( $node->localName ) ) {
				$node->removeChild( $child );
			}
		}

		if ( ! ( $node instanceof DOMElement ) ) {
			return;
		}

		if ( 'style' === strtolower( $node->localName ) ) {
			$css = $node->textContent;
			if ( preg_match( '/@import|expression\s*\(|javascript:|behavior\s*:|-moz-binding|url\s*\(\s*["\']?\s*(?!#|data:image\/)/i', $css ) ) {
				$node->parentNode->removeChild( $node );
			}
			return;
		}

		$remove = array();
		foreach ( $node->attributes as $attribute ) {
			$name  = strtolower( $attribute->nodeName );
			$value = (string) $attribute->nodeValue;
			if ( 0 === strpos( $name, 'on' ) || ! in_array( $name, self::$attributes, true ) ) {
				$remove[] = $attribute->nodeName;
				continue;
			}
			if ( in_array( $name, array( 'href', 'xlink:href' ), true ) && ! self::safe_url( $value ) ) {
				$remove[] = $attribute->nodeName;
				continue;
			}
			if ( preg_match( '/javascript:|expression\s*\(|url\s*\(\s*["\']?\s*(?!#|data:image\/)/i', $value ) ) {
				$remove[] = $attribute->nodeName;
			}
		}
		foreach ( $remove as $name ) {
			$node->removeAttribute( $name );
		}
	}

	public static function dimensions( $file ) {
		if ( ! $file || ! is_readable( $file ) || ! class_exists( 'DOMDocument' ) ) {
			return array( 0, 0 );
		}
		$previous = libxml_use_internal_errors( true );
		$dom      = new DOMDocument();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$loaded = $dom->loadXML( (string) file_get_contents( $file ), LIBXML_NONET );
		libxml_use_internal_errors( $previous );
		if ( ! $loaded || ! $dom->documentElement ) {
			return array( 0, 0 );
		}
		$svg    = $dom->documentElement;
		$width  = (float) $svg->getAttribute( 'width' );
		$height = (float) $svg->getAttribute( 'height' );
		$box    = preg_split( '/[\s,]+/', trim( (string) $svg->getAttribute( 'viewBox' ) ) );
		if ( ( ! $width || ! $height ) && 4 === count( $box ) ) {
			$width  = (float) $box[2];
			$height = (float) $box[3];
		}
		return array( (int) round( $width ), (int) round( $height ) );
	}

	public function metadata( $metadata, $attachment_id ) {
		if ( 'image/svg+xml' !== get_post_mime_type( $attachment_id ) ) {
			return $metadata;
		}
		$file                = get_attached_file( $attachment_id );
		list( $w, $h )       = self::dimensions( $file );
		$metadata            = is_array( $metadata ) ? $metadata : array();
		$metadata['width']   = $w ? $w : 512;
		$metadata['height']  = $h ? $h : 512;
		$metadata['file']    = _wp_relative_upload_path( $file );
		$metadata['sizes']   = array();
		return $metadata;
	}

	public function prepare_js( $response, $attachment, $meta ) {
		if ( 'image/svg+xml' !== ( $response['mime'] ?? '' ) ) {
			return $response;
		}
		$width  = ! empty( $meta['width'] ) ? (int) $meta['width'] : 512;
		$height = ! empty( $meta['height'] ) ? (int) $meta['height'] : 512;
		$size   = array(
			'url'         => $response['url'],
			'width'       => $width,
			'height'      => $height,
			'orientation' => $width >= $height ? 'landscape' : 'portrait',
		);
		$response['image']  = array( 'src' => $response['url'], 'width' => $width, 'height' => $height );
		$response['sizes']  = array( 'full' => $size, 'medium' => $size, 'thumbnail' => $size );
		$response['width']  = $width;
		$response['height'] = $height;
		return $response;
	}

	public function image_src( $image, $attachment_id, $size, $icon ) {
		if ( ! is_array( $image ) || 'image/svg+xml' !== get_post_mime_type( $attachment_id ) ) {
			return $image;
		}
		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( ( empty( $image[1] ) || 1 >= (int) $image[1] ) && ! empty( $meta['width'] ) ) {
			$image[1] = (int) $meta['width'];
			$image[2] = (int) $meta['height'];
		}
		return $image;
	}

	public function admin_css() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->base, array( 'upload', 'post' ), true ) ) {
			return;
		}
		echo '<style>.attachment .thumbnail img[src$=".svg"],.media-icon img[src$=".svg"]{width:100%;height:auto;padding:4px;box-sizing:border-box}</style>';
	}
}

new CBIO_Safe_SVG();
