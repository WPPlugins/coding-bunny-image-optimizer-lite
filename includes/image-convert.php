<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'cbio_add_log_entry' ) ) {
    require_once plugin_dir_path( __FILE__ ) . '../includes/image-log.php';
}

/**
 * Converts images to the specified format (e.g., WEBP or AVIF).
 * Supports both Imagick and GD extensions for image processing.
 *
 * @param string $file_path Path to the input image file.
 * @param string $output_path Path to save the converted image.
 * @param string $format The desired image format (e.g., 'webp', 'avif').
 * @return bool True on success, false on failure.
 */
function cbio_convert_images($file_path, $output_path, $format) {
    try {
        if (!file_exists($file_path) || !is_readable($file_path)) {
            cbio_add_log_entry("Error: Invalid file path: {$file_path}");
            return false;
        }

        $quality_webp = get_option('cbio_quality_webp', 80);
        $quality_avif = get_option('cbio_quality_avif', 80);
        $quality_webp_png = get_option('cbio_quality_webp_png', 85);
        $quality_avif_png = get_option('cbio_quality_avif_png', 65);
        
        // Transparency check for PNGs
        $is_transparent = false;
        $image_info = getimagesize($file_path);
        if ($image_info[2] === IMAGETYPE_PNG) {
            $img = @imagecreatefrompng($file_path);
            if ($img !== false) {
                $is_transparent = (bool)imagecolortransparent($img);
                imagedestroy($img);
            }
        }

        // Imagick conversion
        if (extension_loaded('imagick')) {
            $imagick = new Imagick($file_path);
            $profiles = $imagick->getImageProfiles("icc", true);
            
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

            if (!empty($profiles)) {
                $imagick->profileImage("icc", $profiles['icc']);
            }
            
            $result = $imagick->writeImage($output_path);
            $imagick->clear();
            $imagick->destroy();

            if ($result) {
                cbio_add_log_entry("Image '" . basename($file_path) . "' successfully converted to " . strtoupper($format) . " using Imagick.");
            } else {
                cbio_add_log_entry("Error: Failed to convert '" . basename($file_path) . "' to " . strtoupper($format) . " using Imagick.");
            }

            return $result;
        }

        // GD conversion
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
                    cbio_add_log_entry("Error: Unsupported image type for GD conversion: " . $image_info[2]);
                    return false;
            }

            if (!$image) {
                cbio_add_log_entry("Error: Failed to create image resource from: {$file_path}");
                return false;
            }

            $result = false;
            if ($format === 'webp') {
                $result = imagewebp($image, $output_path, $is_transparent ? $quality_webp_png : $quality_webp);
            } elseif ($format === 'avif' && function_exists('imageavif')) {
                $result = imageavif($image, $output_path, $is_transparent ? $quality_avif_png : $quality_avif);
            }

            imagedestroy($image);

            if ($result) {
                cbio_add_log_entry("Image '" . basename($file_path) . "' successfully converted to " . strtoupper($format) . " using GD.");
            } else {
                cbio_add_log_entry("Error: Failed to convert '" . basename($file_path) . "' to " . strtoupper($format) . " using GD.");
            }

            return $result;
        }

        cbio_add_log_entry("Error: No image processing library (Imagick or GD) is available for conversion.");
        return false;
    } catch (Exception $e) {
        cbio_add_log_entry("Error in cbio_convert_images: " . $e->getMessage());
        return false;
    }
}

/**
 * Converts uploaded images to a specified format (e.g., WEBP) during the upload process.
 * Optionally deletes the original image after conversion.
 *
 * @param array $upload The upload array containing file path, URL, and type.
 * @return array Modified upload array with the converted image details.
 */
function cbio_convert_image($upload) {
    $enable_conversion = get_option('cbio_enable_conversion', '1');
    if ($enable_conversion !== '1') {
        return $upload;
    }

    $convert_format = get_option('cbio_convert_format', 'webp');
    $delete_original = get_option('cbio_delete_original', '0');
    $supported_types = ['image/jpeg', 'image/png', 'image/gif', 'image/heic'];

    if ($convert_format && isset($upload['type']) && in_array($upload['type'], $supported_types)) {
        $file_path = $upload['file'];
        $file_name = basename($file_path);
        $extension = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));

        if ($extension === $convert_format) {
            cbio_add_log_entry("Image '{$file_name}' is already in {$convert_format} format - skipping conversion during upload.");
            return $upload;
        }

        if (extension_loaded('imagick') || extension_loaded('gd')) {
            $output_path = pathinfo($file_path, PATHINFO_DIRNAME) . '/' . pathinfo($file_path, PATHINFO_FILENAME) . '.' . $convert_format;            
            $conversion_result = cbio_convert_images($file_path, $output_path, $convert_format);

            if ($conversion_result && file_exists($output_path) && filesize($output_path) > 0) {
                $upload['file'] = $output_path;
                $upload['url'] = str_replace(basename($upload['url']), basename($output_path), $upload['url']);
                $upload['type'] = 'image/' . $convert_format;

                if ($delete_original === '1' && wp_delete_file($file_path)) {
                    cbio_add_log_entry("Deleted original file '{$file_name}' after conversion.");
                }
            } else {
                cbio_add_log_entry("Error: Failed to convert '{$file_name}' during upload - keeping original file.");
            }
        } else {
            cbio_add_log_entry("Error: No image processing libraries available - skipping conversion of '{$file_name}'.");
        }
    }

    return $upload;
}
add_filter('wp_handle_upload', 'cbio_convert_image');