<?php

declare(strict_types=1);

namespace Apex\Optimize\Engine\Frontend;

use Apex\Optimize\Interfaces\ModuleInterface;
use Apex\Optimize\Utils\Logger;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class HtmlMinifier
 *
 * Minifies HTML output and removes unnecessary scripts.
 */
class HtmlMinifier implements ModuleInterface
{
    use Logger;

    public static int $original_size = 0;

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
        return 'html_minifier';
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
            'enabled' => $options['minify_html'] ?? true,
            'remove_comments' => $options['remove_comments'] ?? true,
            'remove_emoji' => true,  // Always on (no UI toggle)
            'remove_embed' => true,
            'remove_jquery_migrate' => true,
        ];
    }

    /**
     * Run the module.
     */
    public function run(): void
    {
        add_action('template_redirect', [$this, 'start_buffering'], 1);

        // Optimization tweaks
        add_action('init', [$this, 'cleanup_head']);
        add_action('wp_default_scripts', [$this, 'remove_jquery_migrate']);
    }

    /**
     * Start output buffering.
     */
    public function start_buffering(): void
    {
        // Don't minify for admin, feed, or if not enabled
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

        ob_start([$this, 'minify_html']);
    }

    /**
     * Minify HTML content.
     *
     * @param string $buffer
     * @return string
     */
    public function minify_html(string $buffer): string
    {
        if (trim($buffer) === '') {
            return $buffer;
        }

        self::$original_size = strlen($buffer);

        // 1. Remove HTML comments, but preserve IE conditional comments
        // Matches <!-- ... -->, avoiding <![if ...]> and <![endif]>
        $buffer = preg_replace('/<!--(?!\s*(?:\[if [^\]]+]|<!|>))(?:(?!-->).)*-->/s', '', $buffer);

        // 2. Collapse whitespace
        // We need to be careful not to touch <pre>, <textarea>, <script>, <style>
        // A robust regex approach is complex, but requested.

        $protected_tags = ['pre', 'textarea', 'script', 'style', 'code'];
        $placeholders = [];

        // Extract protected tags and replace with placeholders
        foreach ($protected_tags as $tag) {
            $buffer = preg_replace_callback(
                '#<' . $tag . '[^>]*>.*?</' . $tag . '>#is',
                function ($matches) use (&$placeholders) {
                    $placeholder = '___APEX_PROTECTED_' . count($placeholders) . '___';
                    $placeholders[$placeholder] = $matches[0];
                    return $placeholder;
                },
                $buffer
            );
        }

        // Collapse whitespace in the rest
        // Replace multiple spaces/newlines with a single space, but handle > < connections
        $buffer = preg_replace('/\s+/', ' ', $buffer);
        $buffer = preg_replace('/> \s+</', '><', $buffer);
        $buffer = preg_replace('/> </', '><', $buffer);

        // Restore protected tags
        if (!empty($placeholders)) {
            $buffer = str_replace(array_keys($placeholders), array_values($placeholders), $buffer);
        }

        return $buffer;
    }

    /**
     * Remove Emoji and WP Embed scripts.
     */
    public function cleanup_head(): void
    {
        // Remove Emoji
        remove_action('wp_head', 'print_emoji_detection_script', 7);
        remove_action('admin_print_scripts', 'print_emoji_detection_script');
        remove_action('wp_print_styles', 'print_emoji_styles');
        remove_action('admin_print_styles', 'print_emoji_styles');
        remove_filter('the_content_feed', 'wp_staticize_emoji');
        remove_filter('comment_text_rss', 'wp_staticize_emoji');
        remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
        add_filter('tiny_mce_plugins', function ($plugins) {
            if (is_array($plugins)) {
                return array_diff($plugins, ['wpemoji']);
            }
            return [];
        });
        add_filter('emoji_svg_url', '__return_false');

        // Remove WP Embed
        add_action('wp_footer', function () {
            wp_dequeue_script('wp-embed');
        });
    }

    /**
     * Remove jQuery Migrate.
     *
     * @param \WP_Scripts $scripts
     */
    public function remove_jquery_migrate($scripts): void
    {
        if (!is_admin() && !empty($scripts->registered['jquery'])) {
            $script = $scripts->registered['jquery'];
            if ($script->deps) {
                $script->deps = array_diff($script->deps, ['jquery-migrate']);
            }
        }
    }
}
