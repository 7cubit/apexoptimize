=== Apex Optimize ===
Contributors: 7cubit
Tags: performance, speed, optimization, cache, minification
Requires at least: 6.0
Tested up to: 6.4
Stable tag: 1.0.0
Requires PHP: 8.0
License: GPLv2 or later

A lightweight, modular, and powerful performance optimization suite for WordPress.

== Description ==

Apex Optimize differs from other bloat-heavy plugins by strictly following a modular "Engine" architecture. It provides:

*   **HTML Minification**: Advanced regex-based compression.
*   **CSS Optimization**: Local file combination and minification.
*   **Javascript Control**: Defer and Delay execution for instant paint.
*   **Media Handling**: Smart Lazy Loading and WebP replacement.
*   **Rules Engine**: Strict exclusions for Logged-In users, Bots, and URL patterns.
*   **Visual Debugger**: An admin-only overlay to see real-time savings.

== Installation ==

1.  Upload the plugin files to the `/wp-content/plugins/apex-optimize` directory, or install the plugin through the WordPress plugins screen directly.
2.  Activate the plugin through the 'Plugins' screen in WordPress.
3.  Navigate to **Apex Optimize** settings to configure options.

== Frequently Asked Questions ==

= Does this support WooCommerce? =

Yes. The Rules Engine automatically detects WooCommerce cookies and pages (checkout, cart) to prevent caching issues.

= How do I clear the cache? =

You can click "Purge All Cache" in the Settings dashboard, or use the visual debugger bar on the frontend.
