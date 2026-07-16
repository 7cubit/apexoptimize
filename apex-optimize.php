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
 * Requires at least: 6.0
 * Requires PHP: 8.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('APEX_OPTIMIZE_VERSION', '1.0.0');
define('APEX_OPTIMIZE_PATH', plugin_dir_path(__FILE__));
define('APEX_OPTIMIZE_URL', plugin_dir_url(__FILE__));

// Composer Autoloader
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

// Initialize the Plugin
function apex_optimize_init(): void
{
    if (!class_exists(\Apex\Optimize\Core\Plugin::class)) {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-error"><p>';
            esc_html_e('Apex Optimize: missing dependencies. Please run "composer install" or reinstall the plugin from a release build.', 'apex-optimize');
            echo '</p></div>';
        });
        return;
    }

    \Apex\Optimize\Core\Plugin::get_instance()->run();
}

add_action('plugins_loaded', 'apex_optimize_init');

// Deactivation hook to clean up cron
register_deactivation_hook(__FILE__, function () {
    if (class_exists(\Apex\Optimize\Admin\CacheHealth::class)) {
        \Apex\Optimize\Admin\CacheHealth::deactivate();
    }
});
