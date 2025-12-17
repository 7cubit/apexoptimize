<?php

declare(strict_types=1);

namespace Apex\Optimize\Core;

use Apex\Optimize\Utils\FileCache;
use Apex\Optimize\Utils\Logger;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Ajax
 *
 * Handles AJAX requests for the plugin.
 */
class Ajax
{
    use Logger;

    private FileCache $file_cache;

    public function __construct(FileCache $file_cache)
    {
        $this->file_cache = $file_cache;
        $this->init();
    }

    private function init(): void
    {
        add_action('wp_ajax_apex_clear_cache', [$this, 'handle_clear_cache']);
    }

    public function handle_clear_cache(): void
    {
        if (!check_ajax_referer('apex_optimize_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => 'Invalid nonce']);
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized']);
        }

        if ($this->file_cache->clear()) {
            wp_send_json_success(['message' => 'Cache cleared successfully']);
        } else {
            wp_send_json_error(['message' => 'Failed to clear cache']);
        }
    }
}
