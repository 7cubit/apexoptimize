<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// 1. Delete Option
delete_option('apex_optimize_options');

// 2. Clear Cache Directory
$cache_dir = WP_CONTENT_DIR . '/cache/apex';

if (is_dir($cache_dir)) {
    // Recursive delete helper
    $it = new RecursiveDirectoryIterator($cache_dir, RecursiveDirectoryIterator::SKIP_DOTS);
    $files = new RecursiveIteratorIterator($it, RecursiveIteratorIterator::CHILD_FIRST);

    foreach ($files as $file) {
        if ($file->isDir()) {
            rmdir($file->getRealPath());
        } else {
            unlink($file->getRealPath());
        }
    }
    rmdir($cache_dir);
}
