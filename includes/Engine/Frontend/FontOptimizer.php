<?php

declare(strict_types=1);

namespace Apex\Optimize\Engine\Frontend;

use Apex\Optimize\Core\Plugin;
use Apex\Optimize\Interfaces\ModuleInterface;
use Apex\Optimize\Utils\Logger;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class FontOptimizer
 *
 * Optimizes Fonts (Google Fonts, Preload, Local Host) and Preconnections.
 */
class FontOptimizer implements ModuleInterface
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
        return 'font_optimizer';
    }

    /**
     * Get settings from saved options.
     * Note: No UI toggles currently exist for font settings, so using defaults.
     *
     * @return array<string, mixed>
     */
    public function get_settings(): array
    {
        // No UI toggles for font settings yet, using sensible defaults
        return [
            'enabled' => true,
            'google_fonts_swap' => true,
            'google_fonts_self_host' => false, // Default off - not yet implemented
            'preconnect' => true,
            'remove_dashicons' => true,
            'remove_fontawesome' => false,
            'preload_logo' => '', // URL to logo
        ];
    }

    /**
     * Run the module.
     */
    public function run(): void
    {
        add_action('template_redirect', [$this, 'start_buffering'], 5); // Priority 5
        add_action('wp_enqueue_scripts', [$this, 'dequeue_assets'], 100);
        add_action('wp_head', [$this, 'inject_resource_hints'], 1);
    }

    /**
     * Dequeue assets (Dashicons, FontAwesome).
     */
    public function dequeue_assets(): void
    {
        if (is_user_logged_in()) {
            return;
        }

        $settings = $this->get_settings();

        if ($settings['remove_dashicons']) {
            wp_dequeue_style('dashicons');
        }

        // FontAwesome is tricky as handle names vary. Common ones:
        if ($settings['remove_fontawesome']) {
            wp_dequeue_style('font-awesome');
            wp_dequeue_style('fontawesome');
            wp_dequeue_style('fa');
        }
    }

    /**
     * Inject resource hints (Preload Logo).
     * Preconnect/DNS-prefetch are done in buffer to catch all domains.
     */
    public function inject_resource_hints(): void
    {
        $settings = $this->get_settings();
        if (!empty($settings['preload_logo'])) {
            echo '<link rel="preload" href="' . esc_url($settings['preload_logo']) . '" as="image">' . "\n";
        }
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

        ob_start([$this, 'process_fonts']);
    }

    /**
     * Process fonts in the HTML.
     *
     * @param string $buffer
     * @return string
     */
    public function process_fonts(string $buffer): string
    {
        if (trim($buffer) === '') {
            return $buffer;
        }

        $settings = $this->get_settings();
        if (!$settings['enabled']) {
            return $buffer;
        }

        // 1. Google Fonts Optimization
        // Find links to fonts.googleapis.com
        $buffer = preg_replace_callback(
            '/<link[^>]+href=["\'](https:\/\/fonts\.googleapis\.com[^"\']+)["\'][^>]*>/i',
            function ($matches) use ($settings) {
                $full_tag = $matches[0];
                $url = $matches[1];

                if ($settings['google_fonts_self_host']) {
                    return $this->self_host_google_font($full_tag, $url);
                }

                if ($settings['google_fonts_swap']) {
                    // Add display=swap if not present
                    if (strpos($url, 'display=') === false) {
                        $separator = strpos($url, '?') !== false ? '&' : '?';
                        $new_url = $url . $separator . 'display=swap';
                        $full_tag = str_replace($url, $new_url, $full_tag);
                    }
                }

                return $full_tag;
            },
            $buffer
        );

        // 2. Preconnect / DNS Prefetch
        // If we found Google Fonts, we should preconnect to fonts.gstatic.com
        if ($settings['preconnect'] && strpos($buffer, 'fonts.googleapis.com') !== false) {
            $hint = '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
            if (strpos($buffer, 'fonts.gstatic.com') === false) {
                $buffer = str_replace('<head>', "<head>\n" . $hint, $buffer);
            }
        }

        // 3. DNS Prefetch for 3rd parties
        // Basic scan for other domains?
        // Let's just do it for google fonts for now as per prompt "Preconnect: Inject ... into <head>"
        // The regex scan for all 3rd parties is expensive.

        return $buffer;
    }

    /**
     * Self-host Google Font.
     * 
     * IMPLEMENTATION ROADMAP:
     * =======================
     * This feature requires downloading Google Fonts CSS and font files locally.
     * 
     * Steps to implement:
     * 1. Download CSS from fonts.googleapis.com URL
     *    - Use wp_remote_get() with modern browser User-Agent to get woff2 format
     *    - Example UA: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
     * 
     * 2. Parse the CSS to extract @font-face declarations
     *    - Extract font URLs (woff2, woff) using regex or CSS parser
     *    - Handle unicode-range subsets if present
     * 
     * 3. Download font files
     *    - Save to wp-content/uploads/apex-fonts/ directory
     *    - Use unique filename based on font family + style + weight + hash
     * 
     * 4. Rewrite CSS URLs
     *    - Replace remote font URLs with local paths
     *    - Update src: declarations in each @font-face block
     * 
     * 5. Save processed CSS
     *    - Store in cache directory (wp-content/cache/apex/fonts/)
     *    - Use content hash for cache key
     * 
     * 6. Return local <link> tag
     *    - Replace original Google Fonts link with local CSS link
     * 
     * Cache considerations:
     *    - Cache CSS + fonts for extended period (fonts rarely change)
     *    - Provide manual purge option in admin
     *    - Consider versioning based on original URL hash
     * 
     * @param string $full_tag The original <link> tag
     * @param string $url The Google Fonts CSS URL
     * @return string The replacement <link> tag (or original if self-hosting fails)
     */
    private function self_host_google_font(string $full_tag, string $url): string
    {
        // STUB: Feature not yet implemented
        // When google_fonts_self_host is enabled, this method will:
        // 1. Check if we have a cached local version
        // 2. If not, download and process the fonts
        // 3. Return a <link> to the local CSS

        $cache_key = 'gfont_' . md5($url);
        $file_cache = Plugin::get_instance()->get_file_cache();

        // Check if we already have cached version
        $cached_css_file = $file_cache->get($cache_key . '.css');
        if ($cached_css_file !== null) {
            // Return local link (to be implemented)
            // return '<link rel="stylesheet" href="' . content_url('cache/apex/fonts/' . $cache_key . '.css') . '">';
        }

        // TODO: Implement download_google_fonts_css($url)
        // TODO: Implement parse_font_urls($css)
        // TODO: Implement download_font_files($font_urls)
        // TODO: Implement rewrite_css_urls($css, $local_paths)
        // TODO: Implement save_local_css($processed_css, $cache_key)

        // For now, return original tag unchanged
        return $full_tag;
    }
}

