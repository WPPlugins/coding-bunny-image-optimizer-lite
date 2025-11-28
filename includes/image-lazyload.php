<?php
if (!defined('ABSPATH')) {
    exit;
}

function cbio_filter_wp_lazyload($value, $image, $context) {
    if (get_option('cbio_enable_lazyload', '0') !== '1') {
        return false;
    }
    return $value;
}
add_filter('wp_img_tag_add_loading_attr', 'cbio_filter_wp_lazyload', 10, 3);
add_filter('wp_get_attachment_image_tag_add_loading_attr', 'cbio_filter_wp_lazyload', 10, 3);

function cbio_lazyload_images($content) {
    if (get_option('cbio_enable_lazyload', '0') !== '1') {
        $content = preg_replace('/\sloading=("|\')lazy\1/i', '', $content);
        return $content;
    }

    libxml_use_internal_errors(true);

    $doc = new DOMDocument();
    $encoding = '<?xml encoding="utf-8" ?>';
    $doc->loadHTML($encoding . '<div>' . $content . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

    $img_count = 0;

    foreach ($doc->getElementsByTagName('img') as $img) {
        $img_count++;
        if ($img_count === 1) {
            continue;
        }
        if (!$img->hasAttribute('loading')) {
            $img->setAttribute('loading', 'lazy');
        }
        if (!$img->hasAttribute('decoding')) {
            $img->setAttribute('decoding', 'async');
        }
        if (!$img->hasAttribute('width') || !$img->hasAttribute('height')) {
            $src = $img->getAttribute('src');
            if ($src && (strpos($src, home_url()) !== false || strpos($src, '/') === 0)) {
                $base_url = home_url();
                $base_path = ABSPATH;
                if (strpos($src, $base_url) === 0) {
                    $relative = str_replace($base_url, '', $src);
                } else {
                    $relative = $src;
                }
                $relative = strtok($relative, '?');
                $file_path = realpath($base_path . ltrim($relative, '/'));
                if ($file_path && is_file($file_path)) {
                    $size = @getimagesize($file_path);
                    if ($size) {
                        if (!$img->hasAttribute('width')) {
                            $img->setAttribute('width', $size[0]);
                        }
                        if (!$img->hasAttribute('height')) {
                            $img->setAttribute('height', $size[1]);
                        }
                    }
                }
            }
        }
    }

    foreach ($doc->getElementsByTagName('source') as $source) {
        if (!$source->hasAttribute('loading')) {
            $source->setAttribute('loading', 'lazy');
        }
    }

    $newContent = $doc->saveHTML($doc->getElementsByTagName('div')->item(0));
    $newContent = preg_replace('~^<div>|</div>$~i', '', $newContent);

    libxml_clear_errors();

    return $newContent;
}

add_filter('the_content', 'cbio_lazyload_images', 99);
add_filter('widget_text', 'cbio_lazyload_images', 99);
add_filter('get_post_gallery', 'cbio_lazyload_images', 99);