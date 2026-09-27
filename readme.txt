=== CodingBunny Image Optimizer ===
Contributors: codingbunny
Tags: webp, avif, image optimization, lazy load, resize
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 4.0.0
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

= Add-ons =

Image Cleaner, Image Watermarker, Image Protector and Image Organizer are available as free add-ons on GitHub.

== Installation ==

1. Upload the `coding-bunny-image-optimizer-lite` folder to the `/wp-content/plugins/` directory, or install the plugin from the Plugins screen in WordPress.
2. Activate the plugin through the Plugins screen.
3. Go to Image Optimizer in the admin menu to configure it.

If you were using the former PRO version from GitHub, deactivate and delete it before activating this one. Your settings are kept.

== Frequently Asked Questions ==

= How do I enable automatic image conversion? =

Open the plugin settings and turn on "Enable Conversion".

= Can I keep the original images after conversion? =

Yes. Leave the "Delete Original Images" option off.

= How do I set the maximum dimensions for image resizing? =

Set the maximum width and height in the resizing section of the settings.

= Do I still need a license? =

No. Since version 4.0.0 every feature is free and the plugin no longer has a license system.

== Changelog ==

= 4.0.0: 2026-09-27 =
* New: All former PRO features are now included for free: quality settings, thumbnail sizes, bulk optimization, fix image attachments, ALT text generator and metadata removal.
* New: The Image Cleaner, Image Watermarker, Image Protector and Image Organizer add-ons are now free on GitHub.
* Removed: License system and "Account" page.
* Removed: "Dashboard" page and image statistics.
* Improvement: Obsolete license and statistics data is removed from the database on update.

== Upgrade Notice ==

= 4.0.0 =
All PRO features are now free. The Dashboard page has been removed. If you use the add-ons, update them to the latest version from GitHub.
