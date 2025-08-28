<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once plugin_dir_path( __DIR__ ) . '/includes/image-exif.php';

function cbio_convert_images($file_path, $output_path, $format) {
    try {
        if (!file_exists($file_path) || !is_readable($file_path)) {
            return false;
        }

        $quality_webp      = get_option('cbio_quality_webp', 80);
        $quality_avif      = get_option('cbio_quality_avif', 80);
        $quality_webp_png  = get_option('cbio_quality_webp_png', 85);
        $quality_avif_png  = get_option('cbio_quality_avif_png', 65);

        $is_transparent = false;
        $image_info = getimagesize($file_path);
        if ($image_info[2] === IMAGETYPE_PNG) {
            $img = @imagecreatefrompng($file_path);
            if ($img !== false) {
                $is_transparent = (bool)imagecolortransparent($img);
                imagedestroy($img);
            }
        }

        if (extension_loaded('imagick')) {
            $imagick = new Imagick($file_path);

            if ($format === 'webp') {
                $imagick->setOption('webp:method', '6');
                $imagick->setOption('webp:low-memory', 'true');
                $imagick->setOption('webp:alpha-compression', '1');
                $imagick->setImageCompressionQuality($is_transparent ? $quality_webp_png : $quality_webp);
            } elseif ($format === 'avif') {
                $imagick->setImageCompressionQuality($is_transparent ? $quality_avif_png : $quality_avif);
                $imagick->setOption('avif:threads', '4');
            }

            $imagick->setImageFormat($format);
            $result = $imagick->writeImage($output_path);
            $imagick->clear();
            $imagick->destroy();

            if ($result) {
                if (get_option('cbio_remove_metadata', '0') === '1' && extension_loaded('imagick')) {
                    cbio_remove_image_metadata($output_path);
                }
            }

            return $result;
        }

        if (extension_loaded('gd')) {
            $image = null;
            switch ($image_info[2]) {
                case IMAGETYPE_JPEG:
                    $image = imagecreatefromjpeg($file_path);
                    break;
                case IMAGETYPE_PNG:
                    $image = imagecreatefrompng($file_path);
                    break;
                case IMAGETYPE_GIF:
                    $image = imagecreatefromgif($file_path);
                    break;
                default:
                    return false;
            }

            if (!$image) {
                return false;
            }

            $result = false;
            if ($format === 'webp' && function_exists('imagewebp')) {
                $result = imagewebp($image, $output_path, $is_transparent ? $quality_webp_png : $quality_webp);
            } elseif ($format === 'avif' && function_exists('imageavif')) {
                $result = imageavif($image, $output_path, $is_transparent ? $quality_avif_png : $quality_avif);
            }

            imagedestroy($image);

            return $result;
        }

        return false;
    } catch (Exception $e) {
        return false;
    }
}

function cbio_convert_image($upload) {
    $enable_conversion = get_option('cbio_enable_conversion', '1');
    if ($enable_conversion !== '1') {
        return $upload;
    }

    $convert_format   = get_option('cbio_convert_format', 'webp');
    $delete_original  = get_option('cbio_delete_original', '0');
    $supported_types  = ['image/jpeg', 'image/png', 'image/gif', 'image/heic'];

    if ($convert_format && isset($upload['type']) && in_array($upload['type'], $supported_types)) {
        $file_path = $upload['file'];
        $file_name = basename($file_path);
        $extension = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));

        if ($extension === $convert_format) {
            return $upload;
        }

        if (extension_loaded('imagick') || extension_loaded('gd')) {
            $output_path = pathinfo($file_path, PATHINFO_DIRNAME) . '/' . pathinfo($file_path, PATHINFO_FILENAME) . '.' . $convert_format;
            $conversion_result = cbio_convert_images($file_path, $output_path, $convert_format);

            if ($conversion_result && file_exists($output_path) && filesize($output_path) > 0) {
                $upload['file'] = $output_path;
                $upload['url'] = str_replace(basename($upload['url']), basename($output_path), $upload['url']);
                $upload['type'] = 'image/' . $convert_format;

                if ($delete_original === '1' && file_exists($file_path)) {
                    wp_delete_file($file_path);
                }
            }
        }
    }

    return $upload;
}
add_filter('wp_handle_upload', 'cbio_convert_image');