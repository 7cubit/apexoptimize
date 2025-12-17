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
            }
        }
    }

    /**
     * Write content to a file in the cache directory.
     *
     * @param string $filename
     * @param string $content
     * @return bool
     */
    public function set(string $filename, string $content): bool
    {
        $file_path = $this->cache_dir . $filename;
        $result = file_put_contents($file_path, $content);

        if ($result === false) {
            $this->log('Failed to write to cache file: ' . $filename);
            return false;
        }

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
            $todo($fileinfo->getRealPath());
        }

        return true;
    }
}
