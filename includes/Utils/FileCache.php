<?php

declare(strict_types=1);

namespace Apex\Optimize\Utils;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class FileCache
 *
 * Handles file-based caching in wp-content/cache/apex/.
 */
class FileCache
{
    use Logger;

    private string $cache_dir;

    public function __construct()
    {
        $this->cache_dir = WP_CONTENT_DIR . '/cache/apex/';
        $this->ensure_cache_dir_exists();
    }

    /**
     * Ensure the cache directory exists and is writable.
     */
    private function ensure_cache_dir_exists(): void
    {
        if (!file_exists($this->cache_dir)) {
            if (!mkdir($this->cache_dir, 0755, true) && !is_dir($this->cache_dir)) {
                $this->log('Failed to create cache directory: ' . $this->cache_dir);
                return;
            }
        }

        // Prevent directory listing on servers that allow it
        $index = $this->cache_dir . 'index.php';
        if (!file_exists($index)) {
            @file_put_contents($index, "<?php // Silence is golden.\n");
        }
    }

    /**
     * Sanitize a cache filename: no directory components, safe charset only.
     *
     * @param string $filename
     * @return string|null Null if the name is invalid.
     */
    private function sanitize_filename(string $filename): ?string
    {
        $safe = basename($filename);

        if ($safe === '' || $safe !== $filename || !preg_match('/^[A-Za-z0-9._-]+$/', $safe) || strpos($safe, '..') !== false) {
            $this->log('Rejected unsafe cache filename', ['filename' => $filename], 'error');
            return null;
        }

        return $safe;
    }

    /**
     * Write content to a file in the cache directory (atomically).
     *
     * @param string $filename
     * @param string $content
     * @return bool
     */
    public function set(string $filename, string $content): bool
    {
        $filename = $this->sanitize_filename($filename);
        if ($filename === null) {
            return false;
        }

        $file_path = $this->cache_dir . $filename;

        // Write to a temp file then rename: readers never see a partial file.
        $tmp_path = $file_path . '.' . uniqid('tmp', true);
        if (file_put_contents($tmp_path, $content) === false) {
            $this->log('Failed to write to cache file: ' . $filename);
            return false;
        }

        if (!rename($tmp_path, $file_path)) {
            @unlink($tmp_path);
            $this->log('Failed to finalize cache file: ' . $filename);
            return false;
        }

        @chmod($file_path, 0644);

        return true;
    }

    /**
     * Read content from a file in the cache directory.
     *
     * @param string $filename
     * @return string|null Content or null if not found.
     */
    public function get(string $filename): ?string
    {
        $filename = $this->sanitize_filename($filename);
        if ($filename === null) {
            return null;
        }

        $file_path = $this->cache_dir . $filename;

        if (!file_exists($file_path)) {
            return null;
        }

        $content = file_get_contents($file_path);

        return $content !== false ? $content : null;
    }

    /**
     * Delete a file from the cache directory.
     *
     * @param string $filename
     * @return bool
     */
    public function delete(string $filename): bool
    {
        $filename = $this->sanitize_filename($filename);
        if ($filename === null) {
            return false;
        }

        $file_path = $this->cache_dir . $filename;

        if (file_exists($file_path)) {
            return unlink($file_path);
        }

        return true;
    }

    /**
     * Get the full path to the cache directory.
     * 
     * @return string
     */
    public function get_cache_dir(): string
    {
        return $this->cache_dir;
    }

    /**
     * Clear all files in the cache directory.
     *
     * @return bool
     */
    public function clear(): bool
    {
        if (!is_dir($this->cache_dir)) {
            return false;
        }

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->cache_dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($files as $fileinfo) {
            $todo = ($fileinfo->isDir() ? 'rmdir' : 'unlink');
            @$todo($fileinfo->getRealPath());
        }

        // Restore the index.php listing guard
        $this->ensure_cache_dir_exists();

        return true;
    }
}
