=== CodingBunny Image Optimizer ===
Contributors: codingbunny
Tags: webp, avif, image optimization, lazy load, resize
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 4.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Optimize, convert to WebP or AVIF and resize your images automatically on upload. All features are free.

== Description ==

CodingBunny Image Optimizer is a powerful and easy-to-use image optimization plugin for WordPress. It improves your site's performance by converting images to WebP or AVIF, resizing them and cleaning up what you don't need, automatically on upload.

Starting from version 4.0.0 all the features of the former PRO version are included for free, with no license required.

= Conversion and compression =

* Automatic conversion to WebP or AVIF on upload.
* Server-side conversion (Imagick or GD) or browser-side conversion to save server resources.
* Adjustable WebP and AVIF quality, with Lossy / Glossy / Lossless presets.
* Option to delete original images after a successful conversion.
* Remove unnecessary metadata from images (requires Imagick).

= Resizing and thumbnails =

* Automatic resizing to a maximum width and height.
* Disable the WordPress default big image threshold.
* Choose which thumbnail sizes WordPress should generate.

= Bulk tools =

* Optimize all images in the Media Library in batches, with adjustable batch size.
* "Optimize Selected Images" in both the list and grid views of the Media Library.
* Fix image attachments across posts and pages.

= Alternative text =

* Automatic ALT text generation on upload.
* Customizable template with {post_title}, {title}, {caption}, {filename}, {site_title} and {sku} (WooCommerce).
* Bulk generation and a "Generate ALT TEXT" button in the Media Library.

= Performance =

* Lazy loading: images load only when visible.
* Preload of the critical (LCP) image for better Core Web Vitals.

= Clear admin interface =

* Settings organized in a sidebar, with an "ON" badge on the features that are active.
* Server information at a glance: image library in use (Imagick or GD), WebP and AVIF support, output format and conversion engine.

= Add-ons =

Image Cleaner, Image Watermarker, Image Protector and Image Organizer are available as free add-ons on GitHub.

== Installation ==

1. Upload the `coding-bunny-image-optimizer-lite` folder to the `/wp-content/plugins/` directory, or install the plugin from the Plugins screen in WordPress.
2. Activate the plugin through the Plugins screen.
3. Go to Image Optimizer in the admin menu to configure it.

If you were using the former PRO version from GitHub, deactivate and delete it before activating this one. Your settings are kept.

== Frequently Asked Questions ==

= How do I enable automatic image conversion? =

Open the Conversion tab in the plugin settings and turn on "Automatic Conversion".

= Can I keep the original images after conversion? =

Yes. Leave the "Delete Original Images" option off.

= How do I set the maximum dimensions for image resizing? =

Set the maximum width and height in the Resizing tab of the settings.

= How do I know if my server supports AVIF? =

The sidebar of the plugin settings shows whether WebP and AVIF are supported by your server. If the selected output format is not supported, it is highlighted in yellow.

= Do I still need a license? =

No. Since version 4.0.0 every feature is free and the plugin no longer has a license system.

== Changelog ==

= 4.0.3: 2026-10-04 =
* Fix: Lazy loading is now also applied to content images without width and height attributes, which WordPress skipped.
* Fix: The featured image of the current post or page is no longer lazy loaded when the theme displays it outside the loop.
* Fix: Turning lazy loading off no longer disables the native WordPress lazy loading.
* Improvement: Images marked as high priority are never lazy loaded.

= 4.0.2: 2026-09-30 =
* Fix: The "Optimize All Images", "Fix Image Attachments" and "Generate Alt Text" buttons did nothing because their scripts were not loaded on the settings page.
* Fix: "Optimize All Images" no longer stops working when the media library bulk action is disabled.
* Fix: The main admin script is no longer loaded twice on the settings page.

= 4.0.1: 2026-09-29 =
* Improvement: Redesigned admin interface.
* New: Sidebar navigation with an "ON" badge on active features.
* New: Server information panel showing the image library in use, WebP and AVIF support, output format and conversion engine.
* Improvement: Restyled Free Add-ons page, now integrated in the same layout as the settings.
* Improvement: Invalid tab parameters now fall back to the Conversion tab.
* Improvement: Updated styles for the free add-ons, including result counters in the sidebar and a restyled pagination.

= 4.0.0: 2026-09-27 =
* New: All former PRO features are now included for free: quality settings, thumbnail sizes, bulk optimization, fix image attachments, ALT text generator and metadata removal.
* New: The Image Cleaner, Image Watermarker, Image Protector and Image Organizer add-ons are now free on GitHub.
* Removed: License system and "Account" page.
* Removed: "Dashboard" page and image statistics.
* Improvement: Obsolete license and statistics data is removed from the database on update.

== Upgrade Notice ==

= 4.0.3 =
Lazy loading fixes: more images are lazy loaded and the main image of the page is always loaded immediately.

= 4.0.2 =
Fixes the Optimize All Images, Fix Image Attachments and Generate Alt Text buttons. Recommended update.

= 4.0.1 =
New admin interface with sidebar navigation and a server information panel. No settings are changed.

= 4.0.0 =
All PRO features are now free. The Dashboard page has been removed. If you use the add-ons, update them to the latest version from GitHub.
