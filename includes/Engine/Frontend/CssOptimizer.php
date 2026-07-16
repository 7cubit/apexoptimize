<?php

declare(strict_types=1);

namespace Apex\Optimize\Engine\Frontend;

use Apex\Optimize\Core\Plugin;
use Apex\Optimize\Interfaces\ModuleInterface;
use Apex\Optimize\Utils\Logger;
use MatthiasMullie\Minify;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class CssOptimizer
 *
 * Combines and minifies CSS files.
 */
class CssOptimizer implements ModuleInterface
{
    use Logger;

    /**
     * @var \Apex\Optimize\Engine\Core\RulesEngine|null
     */
    private ?\Apex\Optimize\Engine\Core\RulesEngine $rules_engine = null;

    /**
     * Set the RulesEngine instance.
     *
     * @param \Apex\Optimize\Engine\Core\RulesEngine $rules_engine
     */
    public function set_rules_engine(\Apex\Optimize\Engine\Core\RulesEngine $rules_engine): void
    {
        $this->rules_engine = $rules_engine;
    }

    /**
     * @return string
     */
    public function get_id(): string
    {
        return 'css_optimizer';
    }

    /**
     * Get settings from saved options.
     *
     * @return array<string, mixed>
     */
    public function get_settings(): array
    {
        $options = get_option('apex_optimize_options', []);

        // Parse excluded CSS handles
        $excluded_handles = [];
        $excluded_handles_str = $options['excluded_css_handles'] ?? '';
        if (!empty($excluded_handles_str)) {
            $excluded_handles = array_map('trim', explode("\n", $excluded_handles_str));
            $excluded_handles = array_filter($excluded_handles);
        }

        return [
            'enabled' => $options['combine_css'] ?? true,
            'excluded_handles' => $excluded_handles,
        ];
    }

    /**
     * Run the module.
     */
    public function run(): void
    {
        // Priority 2 ensures this runs BEFORE HtmlMinifier (priority 1) in the stack?
        // Wait, ob_start stack:
        // 1. HtmlMinifier (p:1) -> Buffer A starts.
        // 2. CssOptimizer (p:2) -> Buffer B starts inside A.
        // Flush:
        // Buffer B flushes first -> process_css() -> returns CSS-optimized HTML.
        // Buffer A flushes next -> minify_html(CSS-optimized HTML).
        // Correct.
        add_action('template_redirect', [$this, 'start_buffering'], 2);
    }

    /**
     * Start output buffering.
     */
    public function start_buffering(): void
    {
        if (is_admin() || is_feed()) {
            return;
        }

        // Check RulesEngine exclusions (URL, cookies, logged-in users, etc.)
        if ($this->rules_engine && !$this->rules_engine->can_run()) {
            return;
        }

        $settings = $this->get_settings();
        if (!$settings['enabled']) {
            return;
        }

        ob_start([$this, 'process_css']);
    }

    /**
     * Process CSS in the HTML buffer.
     *
     * @param string $buffer
     * @return string
     */
    public function process_css(string $buffer): string
    {
        if (trim($buffer) === '') {
            return $buffer;
        }

        // Find all <link ... href="..."> tags
        // We capture the full tag [0] and the href [1].
        // This pattern matches <link followed by anything, then href="...", then anything, closing with > or />.
        $pattern = '/<link\s+(?:[^>]*?\s+)?href\s*=\s*["\']([^"\']+)["\'][^>]*\/?>/i';

        // We need to iterate and filter only local stylesheets (wp-content/themes or plugins)
        // and ignore external or excluded.

        $matches = [];
        if (!preg_match_all($pattern, $buffer, $matches, PREG_SET_ORDER)) {
            return $buffer;
        }

        $local_files = [];
        $tags_to_remove = [];

        // Base URL for relative check / local domain check
        $site_url = site_url();
        $site_host = parse_url($site_url, PHP_URL_HOST);
        $settings = $this->get_settings();

        foreach ($matches as $match) {
            $full_tag = $match[0];
            $href = $match[1];

            // Check if stylesheet (simple check if rel="stylesheet" is present)
            if (stripos($full_tag, 'rel="stylesheet"') === false && stripos($full_tag, "rel='stylesheet'") === false) {
                continue;
            }

            // Skip handles marked as excluded by HandleExclusion
            if (strpos($full_tag, 'data-apex-exclude') !== false) {
                continue;
            }

            // Skip print media if not handled (we'll assume all for simplicity or only standard)
            // Ideally we check media attribute. If media exists and is not 'all', skipping for now implies safety.
            if (preg_match('/media=["\'](?!all|screen)([^"\']+)["\']/', $full_tag)) {
                continue;
            }

            // Check if local
            if ($this->is_local($href, $site_host)) {
                // Check if excluded by handle/filename
                $excluded = false;
                foreach ($settings['excluded_handles'] as $handle) {
                    if (stripos($href, $handle) !== false) {
                        $excluded = true;
                        break;
                    }
                }
                if ($excluded) {
                    continue;
                }

                $file_path = $this->get_file_path($href);
                if ($file_path && file_exists($file_path)) {
                    $local_files[] = $file_path;
                    $tags_to_remove[] = $full_tag;
                }
            }
        }

        if (empty($local_files)) {
            return $buffer;
        }

        // Combine and Minify
        // Cache key includes ALL file mtimes to ensure any file change busts cache
        $mtimes = array_map(static fn(string $f) => @filemtime($f) ?: 0, $local_files);
        $cache_filename = 'style-head-' . md5(implode('|', $local_files) . implode('|', $mtimes)) . '.css';
        $cached_url = $this->generate_cached_css($local_files, $cache_filename);

        if (!$cached_url) {
            return $buffer;
        }

        // Replace tags
        // We replace the first tag with the new link, and remove the rest.
        $first_tag = $tags_to_remove[0];
        $new_link = '<link rel="stylesheet" href="' . esc_url($cached_url) . '" type="text/css" media="all" />';

        // Replace first
        $buffer = str_replace($first_tag, $new_link, $buffer);

        // Remove others
        for ($i = 1; $i < count($tags_to_remove); $i++) {
            $buffer = str_replace($tags_to_remove[$i], '', $buffer);
        }

        return $buffer;
    }

    /**
     * Check if URL is local.
     *
     * @param string $url
     * @param string|null $site_host
     * @return bool
     */
    private function is_local(string $url, ?string $site_host): bool
    {
        // If starts with /, it's local
        if (strpos($url, '//') === 0) {
            $url_host = parse_url('http:' . $url, PHP_URL_HOST);
            return $url_host === $site_host;
        }
        if (strpos($url, '/') === 0) {
            return true;
        }
        // If absolute
        $url_host = parse_url($url, PHP_URL_HOST);
        return $url_host === $site_host;
    }

    /**
     * Map URL to file path.
     *
     * @param string $url
     * @return string|null
     */
    private function get_file_path(string $url): ?string
    {
        // Strip query string
        $url = strtok($url, '?');

        // Use WP function if available, or manual logic
        // We'll use naive ABSPATH mapping

        $site_url = site_url();
        // Remove scheme/host
        $rel_path = str_replace($site_url, '', $url);

        // If it starts with //, assume matches site logic
        if (strpos($rel_path, '//') === 0 && strpos($rel_path, '//' . parse_url($site_url, PHP_URL_HOST)) === 0) {
            $rel_path = substr($rel_path, strlen('//' . parse_url($site_url, PHP_URL_HOST)));
        }

        if (file_exists(ABSPATH . ltrim($rel_path, '/'))) {
            return ABSPATH . ltrim($rel_path, '/');
        }

        return null;
    }

    /**
     * Generate cached CSS file.
     * 
     * @param array<string> $files
     * @param string $filename
     * @return string|null URL to cached file
     */
    private function generate_cached_css(array $files, string $filename): ?string
    {
        $cache = Plugin::get_instance()->get_file_cache();

        // Check if exists
        $cached_content = $cache->get($filename);
        if ($cached_content !== null) {
            return content_url('cache/apex/' . $filename);
        }

        // Minify (guard against missing vendor lib or minifier errors —
        // a failure here must never take down the page)
        if (!class_exists(Minify\CSS::class)) {
            $this->log('matthiasmullie/minify not installed; skipping CSS combine.', [], 'error');
            return null;
        }

        try {
            $minifier = new Minify\CSS();
            foreach ($files as $file) {
                $minifier->add($file);
            }

            $minified_css = $minifier->minify();
        } catch (\Throwable $e) {
            $this->log('CSS minification failed', ['error' => $e->getMessage()], 'error');
            return null;
        }

        if ($cache->set($filename, $minified_css)) {
            return content_url('cache/apex/' . $filename);
        }

        return null;
    }
}
