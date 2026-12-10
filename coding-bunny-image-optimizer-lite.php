<?php

/**
 * Plugin Name: CodingBunny Image Optimizer
 * Description: Convert images to WebP or AVIF, resize them and generate alt text automatically. Optional extensions to clean up, watermark, organize into folders and protect your images.
 * Version:     4.2.1
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Author:      CodingBunny
 * Text Domain: coding-bunny-image-optimizer-lite
 * Domain Path: /languages
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'CBIO_VERSION', '4.2.1' );
define( 'CBIO_PLUGIN_FILE', __FILE__ );
define( 'CBIO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

class CodingBunnyImageOptimizer {

    private $admin_dir;

    public function __construct() {
        $this->admin_dir = plugin_dir_path( __FILE__ ) . 'admin/';
        $this->load_dependencies();
        $this->register_hooks();
    }

    private function load_dependencies() {
        $files_to_include = [
            'header.php',
            'admin-menu.php',
            'modules.php',
            'attachment-panel.php',
            'image-optimizer.php',
            'bulk-edit.php',
            'enqueue-scripts.php',
            'script-loader.php',
        ];

        foreach ( $files_to_include as $file ) {
            $file_path = $this->admin_dir . $file;
            if ( file_exists( $file_path ) ) {
                require_once $file_path;
            }
        }
    }

    private function register_hooks() {
        add_action( 'admin_init', [ $this, 'remove_legacy_data' ] );
        add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), [ $this, 'add_action_links' ] );
        add_filter( 'plugin_row_meta', [ $this, 'add_row_meta' ], 10, 2 );
    }

    public function remove_legacy_data() {
        if ( '1' === get_option( 'cbio_legacy_data_removed', '0' ) ) {
            return;
        }

        wp_clear_scheduled_hook( 'cbio_check_license' );

        $data = get_option( 'cbio_licence_data', [] );
        if ( is_array( $data ) && ! empty( $data['key'] ) ) {
            $key    = (string) $data['key'];
            $email  = isset( $data['email'] ) ? (string) $data['email'] : '';
            $domain = (string) wp_parse_url( get_site_url(), PHP_URL_HOST );
            delete_transient( 'cbio_licence_validation_' . md5( $key . $email ) );
            delete_transient( 'cbio_domain_status_' . md5( $key . $domain ) );
        }

        delete_option( 'cbio_licence_data' );
        delete_transient( 'cbio_deactivated_addons_checked' );

        delete_option( 'cbio_image_stats_persistent' );
        delete_option( 'cbio_image_stats_persistent_light' );
        delete_option( 'cbio_total_images_persistent' );
        delete_option( 'cbio_stats_last_updated' );
        delete_transient( 'cbio_image_stats_full' );
        delete_transient( 'cbio_image_stats_light' );

        update_option( 'cbio_legacy_data_removed', '1', false );
    }

    public function add_action_links( $links ) {
        if ( is_array( $links ) ) {
            $settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=coding-bunny-image-optimizer' ) ) . '">' . esc_html__( 'Settings', 'coding-bunny-image-optimizer-lite' ) . '</a>';
            array_unshift( $links, $settings_link );
        }
        return $links;
    }

    public function add_row_meta( $links, $file ) {
        if ( plugin_basename( __FILE__ ) !== $file || ! is_array( $links ) ) {
            return $links;
        }

        $links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=cbio-extensions' ) ) . '">' . esc_html__( 'Extensions', 'coding-bunny-image-optimizer-lite' ) . '</a>';
        $links[] = '<a href="' . esc_url( CBIO_SPONSOR_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Sponsor', 'coding-bunny-image-optimizer-lite' ) . '</a>';

        return $links;
    }
}

$cbio_coding_bunny_image_optimizer = new CodingBunnyImageOptimizer();
