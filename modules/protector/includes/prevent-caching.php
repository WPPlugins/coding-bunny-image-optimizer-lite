<?php

defined('ABSPATH') || exit;


add_action( 'litespeed_api_control', function() {
    if ( cbio_cbip_is_protected_image_request() ) {
         // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
         do_action('litespeed_control_set_uncacheable');
    }
} );

add_action('template_redirect', function() {
    if( function_exists('nitropack_force_no_cache' ) && cbio_cbip_is_protected_image_request()) {
        nitropack_force_no_cache();
    }
} );

add_action('template_redirect', function() {
    if ( function_exists( 'wpfc_exclude_current_page' ) && cbio_cbip_is_protected_image_request() ) {
         wpfc_exclude_current_page();
    }   
} );

add_filter( 'autoptimize_filter_noptimize', 'cbio_cbip_is_protected_image_request' );
add_filter( 'rocket_cache_reject_uri', 'cbio_cbip_add_uncached_urls' );
add_filter( 'sgo_exclude_urls_from_cache', 'cbio_cbip_add_uncached_urls' );
add_filter( 'wpsupercache_exclude_uri', 'cbio_cbip_add_uncached_urls' );
add_filter( 'wpo_cache_urls_to_exclude', 'cbio_cbip_add_uncached_urls' );
add_filter( 'swcfpc_uri_excludes', 'cbio_cbip_add_uncached_urls' );
add_filter( 'breeze_exclude_url', 'cbio_cbip_add_uncached_urls' );
add_filter( 'speedycache_excluded_uris', 'cbio_cbip_add_uncached_urls' );
add_filter( 'sgo_exclude_urls_from_cache', 'cbio_cbip_add_uncached_urls' );
add_filter( 'comet_cache_exclude_uri', 'cbio_cbip_add_uncached_urls' );
add_filter( 'powered_cache_excluded_pages', 'cbio_cbip_add_uncached_urls' );
add_filter( 'w3tc_pagecache_do_cache', 'cbio_cbip_maybe_do_cache' );
add_filter( 'wphb_should_optimize_page', 'cbio_cbip_maybe_do_cache' );
add_filter( 'ahsc_do_cache', 'cbio_cbip_maybe_do_cache' );
add_filter( 'cache_enabler_bypass_cache', 'cbio_cbip_maybe_bypass_cache' );
add_filter( 'tenweb_booster_skip_page_optimization', 'cbio_cbip_maybe_bypass_cache' );