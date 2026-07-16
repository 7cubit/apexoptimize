<?php

/**
 * Apex Optimize uninstall cleanup.
 *
 * Removes all options, transients, scheduled events, and cached files
 * created by the plugin.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// 1. Delete options
delete_option('apex_optimize_options');
delete_option('apex_onboarding_complete');
delete_option('apex_onboarding_dismissed');

// 2. Delete transients
delete_transient('apex_safe_mode_active');
delete_transient('apex_cache_cleared');
delete_transient('apex_cache_cleanup_result');
delete_transient('apex_import_error');
delete_transient('apex_import_success');

// 3. Unschedule cron events
$timestamp = wp_next_scheduled('apex_optimize_cache_cleanup');
if ($timestamp) {
    wp_unschedule_event($timestamp, 'apex_optimize_cache_cleanup');
}

// 4. Clear cache directory
$cache_dir = WP_CONTENT_DIR . '/cache/apex';

if (is_dir($cache_dir)) {
    $it = new RecursiveDirectoryIterator($cache_dir, RecursiveDirectoryIterator::SKIP_DOTS);
    $files = new RecursiveIteratorIterator($it, RecursiveIteratorIterator::CHILD_FIRST);

    foreach ($files as $file) {
        if ($file->isDir()) {
            @rmdir($file->getRealPath());
        } else {
            @unlink($file->getRealPath());
        }
    }
    @rmdir($cache_dir);
}
