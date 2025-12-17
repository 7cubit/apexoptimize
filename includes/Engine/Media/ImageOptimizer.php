<?php

declare(strict_types=1);

namespace Apex\Optimize\Engine\Media;

use Apex\Optimize\Interfaces\ModuleInterface;
use Apex\Optimize\Utils\Logger;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class ImageOptimizer
 *
 * Handles Lazy Loading, WebP Replacement, CLS Protection, and SVG Sanitization.
 */
class ImageOptimizer implements ModuleInterface
{
    use Logger;

    /**
     * @var int Limits the number of images to check for LCP.
     */
    private int $image_counter = 0;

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
        return 'image_optimizer';
    }

    /**
     * Get settings from saved options.
     *
     * @return array<string, mixed>
     */
    public function get_settings(): array
    {
        $options = get_option('apex_optimize_options', []);
        return [
            'enabled' => true,
            'lazy_load' => $options['lazy_load'] ?? true,
            'lcp_protection' => 3, // Skip first 3 images
            'webp_rewrite' => $options['webp_replace'] ?? false,
            'fix_missing_dims' => true,
            'allow_svg' => true,
        ];
    }

    /**
     * Run the module.
     */
    public function run(): void
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            file_put_contents(
                WP_CONTENT_DIR . '/apex_image_debug.log',
                date('Y-m-d H:i:s') . " ImageOptimizer::run() executed.\n",
                FILE_APPEND
            );
        }

        add_action('template_redirect', [$this, 'start_buffering'], 4); // Priority 4: Runs first on raw HTML

        // SVG Support
        add_filter('upload_mimes', [$this, 'allow_svg_upload']);
        add_filter('wp_handle_upload_prefilter', [$this, 'sanitize_upload']);
    }

    /**
     * Start output buffering.
     */
    public function start_buffering(): void
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            file_put_contents(
                WP_CONTENT_DIR . '/apex_image_debug.log',
                date('Y-m-d H:i:s') . " start_buffering called. is_admin: " . (is_admin() ? 'YES' : 'NO') . ", is_feed: " . (is_feed() ? 'YES' : 'NO') . "\n",
                FILE_APPEND
            );
        }

        if (is_admin() || is_feed()) {
            return;
        }

        // Check RulesEngine exclusions (URL, cookies, logged-in users, etc.)
        if ($this->rules_engine && !$this->rules_engine->can_run()) {
            return;
        }

        ob_start([$this, 'process_images']);
    }

    /**
     * Process images in the HTML.
     *
     * @param string $buffer
     * @return string
     */
    public function process_images(string $buffer): string
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            // DEBUG: Uncomment to verify this is called
            file_put_contents(
                WP_CONTENT_DIR . '/apex_image_debug.log',
                date('Y-m-d H:i:s') . " process_images called. Buffer length: " . strlen($buffer) . "\n",
                FILE_APPEND
            );
        }

        if (trim($buffer) === '') {
            return $buffer;
        }

        $settings = $this->get_settings();
        if (!$settings['enabled']) {
            return $buffer;
        }

        $this->image_counter = 0;

        // Find all <img> tags
        // <img ... >
        $result = preg_replace_callback(
            '/<img\s+([^>]+)>/i',
            function ($matches) use ($settings) {
                return $this->process_single_image($matches[0], $matches[1], $settings);
            },
            $buffer
        );

        if (defined('WP_DEBUG') && WP_DEBUG) {
            // DEBUG: Log replacement count
            file_put_contents(
                WP_CONTENT_DIR . '/apex_image_debug.log',
                date('Y-m-d H:i:s') . " Processed " . $this->image_counter . " images.\n",
                FILE_APPEND
            );
        }

        return $result;
    }

    /**
     * Process a single image tag.
     *
     * @param string $full_tag
     * @param string $attributes_str
     * @param array $settings
     * @return string
     */
    private function process_single_image(string $full_tag, string $attributes_str, array $settings): string
    {
        $this->image_counter++;

        // DEBUG: Log image processing
        // file_put_contents(WP_CONTENT_DIR . '/apex_debug.log', "Processing: " . substr($full_tag, 0, 50) . "...\n", FILE_APPEND);

        // Parse attributes
        $attributes = [];
        if (preg_match_all('/(\w+)=["\']([^"\']*)["\']/i', $attributes_str, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $attributes[strtolower($match[1])] = $match[2];
            }
        }

        $src = $attributes['src'] ?? '';
        $srcset = $attributes['srcset'] ?? ''; // Capture srcset

        if (!$src) {
            return $full_tag;
        }

        // 1. Fix Missing Dimensions (CLS)
        if ($settings['fix_missing_dims'] && (!isset($attributes['width']) || !isset($attributes['height']))) {
            $dims = $this->get_image_dimensions($src);
            if ($dims) {
                if (!isset($attributes['width'])) {
                    $attributes['width'] = $dims[0];
                    $full_tag = str_replace('<img ', '<img width="' . $dims[0] . '" ', $full_tag);
                }
                if (!isset($attributes['height'])) {
                    $attributes['height'] = $dims[1];
                    $full_tag = str_replace('<img ', '<img height="' . $dims[1] . '" ', $full_tag);
                }
            }
        }

        // 2. WebP Rewrite
        if ($settings['webp_rewrite']) {
            // Handle primary SRC
            $webp_src = $this->get_webp_src($src);
            if ($webp_src) {
                $full_tag = str_replace($src, $webp_src, $full_tag);
            }

            // Handle SRCSET
            if ($srcset) {
                $new_srcset = $this->process_srcset($srcset);
                if ($new_srcset !== $srcset) {
                    $full_tag = str_replace($srcset, $new_srcset, $full_tag);
                }
            }
        }

        // 3. Lazy Load
        if ($settings['lazy_load']) {
            // LCP Protection: Skip first N images
            if ($this->image_counter > $settings['lcp_protection']) {
                if (!isset($attributes['loading'])) {
                    $full_tag = str_replace('<img ', '<img loading="lazy" ', $full_tag);
                }
                if (isset($attributes['fetchpriority']) && $attributes['fetchpriority'] === 'high') {
                    // Remove fetchpriority if lazy loading (conflict)
                    $full_tag = str_replace('fetchpriority="high"', '', $full_tag);
                }
            } else {
                // Ensure eager for LCP
                $full_tag = str_replace('loading="lazy"', '', $full_tag);
                if (!isset($attributes['fetchpriority'])) {
                    $full_tag = str_replace('<img ', '<img fetchpriority="high" ', $full_tag);
                }
            }
        }

        return $full_tag;
    }

    /**
     * Process srcset string and replace URLs with WebP if possible.
     * 
     * @param string $srcset
     * @return string
     */
    private function process_srcset(string $srcset): string
    {
        // Split by comma
        $parts = explode(',', $srcset);
        $new_parts = [];

        foreach ($parts as $part) {
            $part = trim($part);
            if (empty($part))
                continue;

            // Structure: URL [descriptor]
            // explode by space, limit 2
            $segments = preg_split('/\s+/', $part, 2);
            $url = $segments[0] ?? '';
            $descriptor = $segments[1] ?? '';

            if ($url) {
                $webp_url = $this->get_webp_src($url);
                if ($webp_url) {
                    $new_parts[] = $webp_url . ($descriptor ? ' ' . $descriptor : '');
                    continue; // processed
                }
            }
            // Fallback to original if no webp found/created
            $new_parts[] = $part;
        }

        return implode(', ', $new_parts);
    }

    /**
     * Get dimensions of a local image.
     *
     * @param string $src
     * @return array|null [width, height]
     */
    private function get_image_dimensions(string $src): ?array
    {
        $path = $this->get_local_path($src);
        if ($path && file_exists($path)) {
            $size = $this->read_image_size($path);
            if ($size) {
                return [$size[0], $size[1]];
            }
        }
        return null;
    }

    /**
     * Wrapper for getimagesize to allow testing mock.
     *
     * @param string $path
     * @return array|false
     */
    protected function read_image_size(string $path)
    {
        return @getimagesize($path);
    }

    /**
     * Check if WebP exists and return URL.
     *
     * @param string $src
     * @return string|null
     */
    private function get_webp_src(string $src): ?string
    {
        $ext = pathinfo($src, PATHINFO_EXTENSION);
        if (!in_array(strtolower($ext), ['jpg', 'jpeg', 'png'])) {
            return null;
        }

        $path = $this->get_local_path($src);
        if ($path && file_exists($path)) {
            $webp_path = preg_replace('/\.' . $ext . '$/i', '.webp', $path);

            // Return existing WebP
            if (file_exists($webp_path)) {
                return preg_replace('/\.' . $ext . '$/i', '.webp', $src);
            }

            // Attempt Conversion
            if ($this->convert_to_webp($path, $webp_path)) {
                return preg_replace('/\.' . $ext . '$/i', '.webp', $src);
            }
        }
        return null;
    }

    /**
     * Convert image to WebP.
     *
     * @param string $source
     * @param string $destination
     * @return bool
     */
    private function convert_to_webp(string $source, string $destination): bool
    {
        if (!function_exists('imagewebp')) {
            return false;
        }

        $info = getimagesize($source);
        if (!$info) {
            return false;
        }

        $mime = $info['mime'];
        $image = null;

        switch ($mime) {
            case 'image/jpeg':
                $image = @imagecreatefromjpeg($source);
                break;
            case 'image/png':
                $image = @imagecreatefrompng($source);
                break;
        }

        if ($image) {
            // Convert to WebP with 80% quality
            $result = @imagewebp($image, $destination, 80);
            @imagedestroy($image);
            return $result;
        }

        return false;
    }

    /**
     * Convert URL to local path.
     * 
     * @param string $url
     * @return string|null
     */
    /**
     * Convert URL to local path.
     * 
     * @param string $url
     * @return string|null
     */
    private function get_local_path(string $url): ?string
    {
        // 1. Try standard site_url matching
        $site_url = site_url();

        // 2. Fallback: Parse path directly to handle port mismatches (localhost:8000 vs localhost:8080)
        $url_path = parse_url($url, PHP_URL_PATH);
        if (!$url_path)
            return null;

        // Normalize: /wp-content/...
        // Check if it starts with wp-content or standard upload path
        if (strpos($url_path, '/wp-content/') !== false) {
            // content_url() usually ends in /wp-content. 
            // We want everything after /wp-content/ to append to WP_CONTENT_DIR

            $rel_path = strstr($url_path, '/wp-content/'); // returns /wp-content/uploads/...
            // WP_CONTENT_DIR is /var/www/html/wp-content
            // We need to map /wp-content/xyz -> WP_CONTENT_DIR . /xyz

            // Remove /wp-content/ prefix from path
            $rel_args = substr($rel_path, strlen('/wp-content/'));

            return WP_CONTENT_DIR . '/' . ltrim($rel_args, '/');
        }

        return null;
    }

    /**
     * Allow SVG in Media Library.
     *
     * @param array $mimes
     * @return array
     */
    public function allow_svg_upload(array $mimes): array
    {
        if ($this->get_settings()['allow_svg']) {
            $mimes['svg'] = 'image/svg+xml';
        }
        return $mimes;
    }

    /**
     * Sanitize uploaded file (SVG).
     */
    public function sanitize_upload(array $file): array
    {
        if ($file['type'] === 'image/svg+xml') {
            $path = $file['tmp_name'];
            if (file_exists($path)) {
                $content = file_get_contents($path);
                // Strip <script> tags
                // Basic sanitization
                $clean = preg_replace('/<script[\s\S]*?>[\s\S]*?<\/script>/i', '', $content);
                // remove on* attributes
                $clean = preg_replace('/\son\w+="[^"]*"/', '', $clean);
                file_put_contents($path, $clean);
            }
        }
        return $file;
    }

    /**
     * Placeholder: Bulk Convert
     */
    public function bulk_convert(): void
    {
        // Placeholder
    }
}
