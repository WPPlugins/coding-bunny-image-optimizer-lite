<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function cbio_lazyload_images($content) {
    if (get_option('cbio_enable_lazyload', '0') !== '1') {
        return $content;
    }
    $img_count = 0;
    $content = preg_replace_callback(
        '/<img([^>]*)>/i',
        function ($matches) use (&$img_count) {
            $img_count++;
            $attrs = $matches[1];

            if ($img_count === 1) {
                return '<img' . $attrs . '>';
            }
            
            if (strpos($attrs, 'loading=') === false) {
                $attrs .= ' loading="lazy"';
            }

            if (preg_match('/class=["\']([^"\']*)["\']/', $attrs, $classMatch)) {
                $classes = $classMatch[1];
                if (strpos($classes, 'lazyload') === false) {
                    $newClasses = trim($classes . ' lazyload');
                    $attrs = preg_replace('/class=["\']([^"\']*)["\']/', 'class="' . $newClasses . '"', $attrs);
                }
            } else {
                $attrs .= ' class="lazyload"';
            }

            return '<img' . $attrs . '>';
        },
        $content
    );
    return $content;
}
add_filter('the_content', 'cbio_lazyload_images', 99);
add_filter('widget_text', 'cbio_lazyload_images', 99);
add_filter('get_post_gallery', 'cbio_lazyload_images', 99);