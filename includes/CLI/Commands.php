<?php

declare(strict_types=1);

namespace Apex\Optimize\CLI;

use Apex\Optimize\Utils\FileCache;

if (!defined('WP_CLI')) {
    return;
}

/**
 * Class Commands
 * 
 * Implements WP-CLI commands for Apex Optimize.
 */
class Commands extends \WP_CLI_Command
{
    /**
     * Purge the Apex Optimize cache.
     * 
     * ## EXAMPLES
     * 
     *     wp apex purge
     * 
     * @when after_wp_load
     */
    public function purge()
    {
        $cache = new FileCache();
        if ($cache->clear()) {
            \WP_CLI::success('Apex Optimize cache cleared successfully.');
        } else {
            \WP_CLI::error('Failed to clear Apex Optimize cache.');
        }
    }
}
