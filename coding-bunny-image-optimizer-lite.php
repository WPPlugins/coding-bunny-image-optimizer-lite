<?php

/**
 * Plugin Name: CodingBunny Image Optimizer LITE
 * Plugin URI:  https://coding-bunny.com/image-optimizer/
 * Description: Speed up your site! Compress and optimize images automatically.
 * Version:     3.0.0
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

define( 'CBIO_VERSION', '3.0.0' );
define( 'CBIO_PLUGIN_FILE', __FILE__ );

class CodingBunnyImageOptimizer {

    private $admin_dir;
    private $includes_dir;

    public function __construct() {
        $this->admin_dir = plugin_dir_path( __FILE__ ) . 'admin/';
        $this->includes_dir = plugin_dir_path( __FILE__ ) . 'includes/';
        $this->load_dependencies();
        $this->register_hooks();
    }

    private function load_dependencies() {
        $image_stats_file = $this->includes_dir . 'image-stats.php';
        if ( file_exists( $image_stats_file ) ) {
            require_once $image_stats_file;
        }
		
        $files_to_include = [
            'admin-menu.php',
            'image-optimizer.php',
            'enqueue-scripts.php',
			'dashboard.php',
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
        add_action( 'plugins_loaded', [ $this, 'load_textdomain' ] );
        add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), [ $this, 'add_action_links' ] );
    }

    public function load_textdomain() {
		// phpcs:ignore
        load_plugin_textdomain( 'coding-bunny-image-optimizer', false, dirname( plugin_basename( __FILE__ ) ) . '/languages/' );
    }

    public function add_action_links( $links ) {
        if ( is_array( $links ) ) {
            $settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=coding-bunny-image-optimizer' ) ) . '">' . esc_html__( 'Settings', 'coding-bunny-image-optimizer-lite' ) . '</a>';
            array_unshift( $links, $settings_link );
        }
        return $links;
    }
}

add_action( 'admin_enqueue_scripts', 'cbio_enqueue_chartjs_for_admin_stats' );
function cbio_enqueue_chartjs_for_admin_stats( $hook ) {
    if (strpos($hook, 'cbio-system-info') === false) {
        return;
    }
    $plugin_dir = plugin_dir_url( __FILE__ );

    wp_enqueue_script(
        'chartjs',
        $plugin_dir . 'assets/js/charts/chart.umd.min.js',
        array(),
        '4.4.1',
        true
    );
    wp_enqueue_script(
        'chartjs-plugin-datalabels',
        $plugin_dir . 'assets/js/charts/chartjs-plugin-datalabels.min.js',
        array('chartjs'),
        '2.2.0',
        true
    );
}

$cbio_coding_bunny_image_optimizer = new CodingBunnyImageOptimizer();