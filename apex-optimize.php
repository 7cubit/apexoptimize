<?php
/**
 * Plugin Name: Apex Optimize
 * Plugin URI: https://example.com/apex-optimize
 * Description: Advanced WordPress Optimization Plugin with Modular Architecture.
 * Version: 1.0.0
 * Author: Apex Team
 * Author URI: https://example.com
 * License: GPL-2.0-or-later
 * Text Domain: apex-optimize
 * Requires PHP: 8.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

// Composer Autoloader
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

define('APEX_OPTIMIZE_PATH', plugin_dir_path(__FILE__));
define('APEX_OPTIMIZE_URL', plugin_dir_url(__FILE__));

// DEBUG: Confirm plugin loads (only when WP_DEBUG is enabled)
if (defined('WP_DEBUG') && WP_DEBUG) {
    file_put_contents(
        WP_CONTENT_DIR . '/apex_main_debug.log',
        date('Y-m-d H:i:s') . " apex-optimize.php loaded.\n",
        FILE_APPEND
    );
}

// Initialize the Plugin
function apex_optimize_init(): void
{
    \Apex\Optimize\Core\Plugin::get_instance()->run();
}

add_action('plugins_loaded', 'apex_optimize_init');

// Deactivation hook to clean up cron
register_deactivation_hook(__FILE__, function () {
    \Apex\Optimize\Admin\CacheHealth::deactivate();
});
