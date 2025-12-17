<?php

declare(strict_types=1);

namespace Apex\Optimize\Engine\Core;

use Apex\Optimize\Utils\FileCache;
use Apex\Optimize\Utils\Logger;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class RulesEngine
 *
 * Determins if optimizations should run based on context (User, URL, Bot, etc).
 */
class RulesEngine
{
    use Logger;

    private FileCache $file_cache;

    public function __construct(FileCache $file_cache)
    {
        $this->file_cache = $file_cache;
        $this->init_hooks();
    }

    /**
     * Initialize automatic hooks (Auto Purge, Safe Mode).
     */
    private function init_hooks(): void
    {
        // Auto Purge
        add_action('save_post', [$this, 'auto_purge']);
        add_action('comment_post', [$this, 'auto_purge']);
        add_action('switch_theme', [$this, 'auto_purge']);

        // Error Handler for Safe Mode
        add_action('shutdown', [$this, 'check_shutdown_error']);
    }

    /**
     * Check if optimizations can run for the current request.
     *
     * @return bool
     */
    public function can_run(): bool
    {
        if (is_admin()) {
            return false;
        }

        $options = get_option('apex_optimize_options', []);

        // 0. Check Test Mode - if enabled, only run when condition is met
        if (!$this->passes_test_mode($options)) {
            return false;
        }

        // 1. Check Logged In
        if (!empty($options['disable_logged_in']) && is_user_logged_in()) {
            return false;
        }

        // 2. Check URL Exclusions
        if ($this->is_excluded_url($options)) {
            return false;
        }

        // 3. Check Cookies (e.g. WooCommerce Cart)
        if ($this->has_excluded_cookie()) {
            return false;
        }

        // 4. Check Query Strings (Skip if query params exist, unless allowed)
        if ($this->has_excluded_query_params()) {
            return false;
        }

        return true;
    }

    /**
     * Check if test mode conditions are met.
     * 
     * @param array $options
     * @return bool True if optimizations should run, false to skip
     */
    private function passes_test_mode(array $options): bool
    {
        $test_mode = $options['test_mode'] ?? 'off';

        if ($test_mode === 'off') {
            return true; // No test mode, always run
        }

        if ($test_mode === 'query_param') {
            $param = $options['test_mode_param'] ?? 'apex_test';
            // Only run if query param is present and equals 1
            return isset($_GET[$param]) && $_GET[$param] === '1';
        }

        if ($test_mode === 'ip_based') {
            $allowed_ips = $options['test_mode_ips'] ?? '';
            if (empty($allowed_ips)) {
                return false; // No IPs configured, don't run
            }

            $ips = array_map('trim', explode("\n", $allowed_ips));
            $ips = array_filter($ips);

            $client_ip = $this->get_client_ip();
            return in_array($client_ip, $ips, true);
        }

        return true;
    }

    /**
     * Get client IP address.
     */
    private function get_client_ip(): string
    {
        // Check for proxied IP first
        $headers = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'];

        foreach ($headers as $header) {
            if (!empty($_SERVER[$header])) {
                $ip = $_SERVER[$header];
                // X-Forwarded-For can contain multiple IPs, take the first one
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }

        return '';
    }

    /**
     * Check if current URL matches excluded patterns.
     */
    private function is_excluded_url(array $options): bool
    {
        if (empty($options['excluded_urls'])) {
            return false;
        }

        $current_url = $_SERVER['REQUEST_URI'] ?? '';
        $patterns = explode("\n", $options['excluded_urls']);

        foreach ($patterns as $pattern) {
            $pattern = trim($pattern);
            if (empty($pattern)) {
                continue;
            }
            // Simple keyword match or wildcard
            if (strpos($current_url, $pattern) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check for specific exclusion cookies.
     */
    private function has_excluded_cookie(): bool
    {
        $excluded_cookies = [
            'woocommerce_items_in_cart',
            'woocommerce_cart_hash',
            'wordpress_logged_in_',
            'comment_author_',
        ];

        foreach ($_COOKIE as $key => $val) {
            foreach ($excluded_cookies as $excluded) {
                if (strpos($key, $excluded) !== false) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Check for query parameters that should bypass cache/optimization.
     * We allow marketing params like utm_*, gclid, fbclid.
     */
    private function has_excluded_query_params(): bool
    {
        if (empty($_GET)) {
            return false;
        }

        $allowed_params = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid'];

        foreach (array_keys($_GET) as $param) {
            if (!in_array($param, $allowed_params)) {
                return true; // Found a non-allowed param, so exclude optimization
            }
        }

        return false;
    }

    /**
     * Check if the current user is a bot.
     */
    public function is_bot(): bool
    {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $bots = [
            'Googlebot',
            'Bingbot',
            'Slurp',
            'DuckDuckBot',
            'Baiduspider',
            'YandexBot',
            'Sogou',
            'Exabot',
            'facebot',
            'ia_archiver'
        ];

        foreach ($bots as $bot) {
            if (stripos($ua, $bot) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Auto purge cache on content update.
     */
    public function auto_purge(): void
    {
        // Debounce logic could go here, but for now direct purge
        $this->file_cache->clear();
        $this->log('Cache auto-purged due to content update.');
    }

    /**
     * Shutdown function to detect fatal errors and potentially disable safe mode.
     */
    public function check_shutdown_error(): void
    {
        $error = error_get_last();
        if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR])) {
            // Check if error file is within our plugin
            if (strpos($error['file'], 'apex-optimize') !== false) {
                // Log fatal error for debugging
                error_log('[Apex Optimize Safe Mode] Critical error detected: ' . $error['message']);
                // Potential Logic: update_option('apex_optimize_safe_mode', true);
            }
        }
    }
}
