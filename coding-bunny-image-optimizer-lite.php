<?php

/**
* Plugin Name: CodingBunny Image Optimizer Lite
* Plugin URI:  https://coding-bunny.com/image-optimizer/
* Description: Speed up your site! Compress and optimize images automatically.
* Version:     1.4.5
* Requires at least: 6.0
* Requires PHP: 8.0
* Author:      CodingBunny
* Author URI:  https://coding-bunny.com
* Text Domain: coding-bunny-image-optimizer-lite
* Domain Path: /languages
* License: GPLv2 or later
*/

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'CBIO_LITE_VERSION', '1.4.5' );

class CBIO_ImageOptimizerLite {

    private $inc_dir;
    private $files_to_include;

    public function __construct() {
        $this->inc_dir = plugin_dir_path( __FILE__ ) . 'admin/';
        $this->files_to_include = [
            'admin-menu.php',
            'settings-page.php',
            'enqueue-scripts.php'
        ];

        $this->load_included_files();
        $this->add_hooks();
    }

    private function load_included_files() {
        foreach ( $this->files_to_include as $file ) {
            $file_path = $this->inc_dir . $file;
            if ( file_exists( $file_path ) ) {
                require_once $file_path;
            } 
        }
    }

    private function add_hooks() {
        add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), [ $this, 'cbio_lite_action_links' ] );
    }

    public function cbio_lite_action_links( $links ) {
        if ( is_array( $links ) ) {
            $settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=coding-bunny-image-optimizer-lite' ) ) . '">' . esc_html__( 'Settings', 'coding-bunny-image-optimizer-lite' ) . '</a>';
            array_unshift( $links, $settings_link );
        }
        return $links;
    }
}

new CBIO_ImageOptimizerLite();