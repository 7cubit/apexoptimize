<?php

declare(strict_types=1);

namespace Apex\Optimize\Admin;

/**
 * Cache Health & Housekeeping
 * 
 * Shows cache stats and provides cleanup functionality.
 */
class CacheHealth
{
    private const CRON_HOOK = 'apex_optimize_cache_cleanup';
    private const CACHE_DIR = 'cache/apex';

    /**
     * Initialize cache health features.
     */
    public function init(): void
    {
        // Add weekly cron schedule (WordPress doesn't have one by default)
        add_filter('cron_schedules', [$this, 'add_weekly_schedule']);

        // Register cron hook
        add_action(self::CRON_HOOK, [$this, 'run_scheduled_cleanup']);

        // Schedule weekly cleanup if not already scheduled
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time(), 'apex_weekly', self::CRON_HOOK);
        }

        // Add admin notices for cache actions
        add_action('admin_notices', [$this, 'render_cache_notices']);

        // Handle cache clear AJAX
        add_action('wp_ajax_apex_get_cache_stats', [$this, 'ajax_get_cache_stats']);
    }

    /**
     * Add weekly schedule to cron.
     */
    public function add_weekly_schedule(array $schedules): array
    {
        $schedules['apex_weekly'] = [
            'interval' => WEEK_IN_SECONDS,
            'display' => __('Weekly (Apex Optimize)', 'apex-optimize'),
        ];
        return $schedules;
    }

    /**
     * Run scheduled cleanup and set transient for admin notice.
     */
    public function run_scheduled_cleanup(): void
    {
        $result = $this->cleanup_stale_files();

        // Only set transient if something was cleaned
        if ($result['deleted'] > 0) {
            set_transient('apex_cache_cleanup_result', $result, HOUR_IN_SECONDS);
        }
    }

    /**
     * Get the cache directory path.
     */
    public function get_cache_dir(): string
    {
        return WP_CONTENT_DIR . '/' . self::CACHE_DIR;
    }

    /**
     * Get cache statistics.
     * 
     * @return array{size: int, size_formatted: string, file_count: int, oldest_file: int|null, newest_file: int|null}
     */
    public function get_stats(): array
    {
        $cache_dir = $this->get_cache_dir();

        if (!is_dir($cache_dir)) {
            return [
                'size' => 0,
                'size_formatted' => '0 B',
                'file_count' => 0,
                'oldest_file' => null,
                'newest_file' => null,
            ];
        }

        $size = 0;
        $count = 0;
        $oldest = null;
        $newest = null;

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($cache_dir, \RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $size += $file->getSize();
                $count++;
                $mtime = $file->getMTime();

                if ($oldest === null || $mtime < $oldest) {
                    $oldest = $mtime;
                }
                if ($newest === null || $mtime > $newest) {
                    $newest = $mtime;
                }
            }
        }

        return [
            'size' => $size,
            'size_formatted' => size_format($size),
            'file_count' => $count,
            'oldest_file' => $oldest,
            'newest_file' => $newest,
        ];
    }

    /**
     * Clean up cache files older than specified days.
     * 
     * @param int $days_old Files older than this will be deleted
     * @return array{deleted: int, freed_bytes: int}
     */
    public function cleanup_stale_files(int $days_old = 30): array
    {
        $cache_dir = $this->get_cache_dir();

        if (!is_dir($cache_dir)) {
            return ['deleted' => 0, 'freed_bytes' => 0];
        }

        $deleted = 0;
        $freed = 0;
        $threshold = time() - ($days_old * DAY_IN_SECONDS);

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($cache_dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getMTime() < $threshold) {
                $size = $file->getSize();
                if (@unlink($file->getPathname())) {
                    $deleted++;
                    $freed += $size;
                }
            }
        }

        // Clean up empty directories
        $this->cleanup_empty_dirs($cache_dir);

        // Log cleanup results
        if (defined('WP_DEBUG') && WP_DEBUG && $deleted > 0) {
            error_log(sprintf(
                '[Apex Optimize] Cache cleanup: Deleted %d files, freed %s',
                $deleted,
                size_format($freed)
            ));
        }

        return ['deleted' => $deleted, 'freed_bytes' => $freed];
    }

    /**
     * Remove empty directories recursively.
     */
    private function cleanup_empty_dirs(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $files = scandir($dir);
        $files = array_diff($files, ['.', '..']);

        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            if (is_dir($path)) {
                $this->cleanup_empty_dirs($path);
            }
        }

        // Recheck after cleaning subdirs
        $files = scandir($dir);
        $files = array_diff($files, ['.', '..']);

        if (empty($files) && $dir !== $this->get_cache_dir()) {
            @rmdir($dir);
        }
    }

    /**
     * Render cache action notices.
     */
    public function render_cache_notices(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        // Check for cache cleared message
        if (get_transient('apex_cache_cleared')) {
            delete_transient('apex_cache_cleared');
            ?>
            <div class="notice notice-success is-dismissible">
                <p><strong>Apex Optimize:</strong> Cache cleared successfully!</p>
            </div>
            <?php
        }

        // Check for cleanup results
        $cleanup_result = get_transient('apex_cache_cleanup_result');
        if ($cleanup_result) {
            delete_transient('apex_cache_cleanup_result');
            ?>
            <div class="notice notice-info is-dismissible">
                <p>
                    <strong>Apex Optimize:</strong>
                    Cache cleanup completed. Deleted <?php echo esc_html($cleanup_result['deleted']); ?> old files,
                    freed <?php echo esc_html(size_format($cleanup_result['freed_bytes'])); ?>.
                </p>
            </div>
            <?php
        }
    }

    /**
     * AJAX handler to get cache stats.
     */
    public function ajax_get_cache_stats(): void
    {
        check_ajax_referer('apex_admin', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }

        wp_send_json_success($this->get_stats());
    }

    /**
     * Deactivation cleanup - remove scheduled cron.
     */
    public static function deactivate(): void
    {
        $timestamp = wp_next_scheduled(self::CRON_HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::CRON_HOOK);
        }
    }
}
