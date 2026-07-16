<?php

declare(strict_types=1);

namespace Apex\Optimize\Engine\Frontend;

use Apex\Optimize\Interfaces\ModuleInterface;
use Apex\Optimize\Utils\Logger;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class JsOptimizer
 *
 * Optimizes JavaScript loading (Defer, Delay, Move to Footer).
 */
class JsOptimizer implements ModuleInterface
{
    use Logger;

    /**
     * @var \Apex\Optimize\Engine\Core\RulesEngine|null
     */
    private ?\Apex\Optimize\Engine\Core\RulesEngine $rules_engine = null;

    /**
     * @var bool Flag if current request is from a bot (for delay exclusion)
     */
    private bool $is_bot = false;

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
        return 'js_optimizer';
    }

    /**
     * Get settings from saved options.
     *
     * @return array<string, mixed>
     */
    public function get_settings(): array
    {
        $options = get_option('apex_optimize_options', []);
        $exclude_jquery = $options['exclude_jquery'] ?? true;

        // Build excluded scripts list
        $excluded_scripts = $exclude_jquery
            ? ['jquery', 'jquery.min.js', 'jquery.js']
            : [];

        // Add handle-based exclusions
        $excluded_handles = $options['excluded_js_handles'] ?? '';
        if (!empty($excluded_handles)) {
            $handles = array_map('trim', explode("\n", $excluded_handles));
            $handles = array_filter($handles);
            $excluded_scripts = array_merge($excluded_scripts, $handles);
        }

        return [
            'enabled' => $options['enable_js'] ?? true,
            'move_to_footer' => true,
            'defer_js' => $options['defer_js'] ?? true,
            'delay_js' => $options['delay_js'] ?? false,
            'excluded_scripts' => $excluded_scripts,
        ];
    }

    /**
     * Run the module.
     */
    public function run(): void
    {
        add_action('template_redirect', [$this, 'start_buffering'], 3);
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

        // Check master enable toggle
        $settings = $this->get_settings();
        if (!$settings['enabled']) {
            return;
        }

        // Check for Bot to disable "Delay JS" (use injected RulesEngine, not new instance)
        if ($this->rules_engine && $this->rules_engine->is_bot()) {
            $this->is_bot = true;
        }

        ob_start([$this, 'process_js']);
    }

    /**
     * Process JavaScript in the HTML buffer.
     *
     * @param string $buffer
     * @return string
     */
    public function process_js(string $buffer): string
    {
        if (trim($buffer) === '') {
            return $buffer;
        }

        $settings = $this->get_settings();
        if (!$settings['enabled']) {
            return $buffer;
        }

        // Regex to capture script tags
        // <script ... src="..." ... ></script>
        // We also want to capture inline scripts if we are moving them? Usually just external.
        // Let's target src scripts primarily for now as per prompt "scan HTML for <script src...>"

        $pattern = '/<script\s+(?:[^>]*?\s+)?src\s*=\s*["\']([^"\']+)["\'][^>]*>.*?<\/script>/is';

        $matches = [];
        if (!preg_match_all($pattern, $buffer, $matches, PREG_SET_ORDER)) {
            return $buffer;
        }

        $moved_scripts = [];
        $replacements = [];

        foreach ($matches as $match) {
            $full_tag = $match[0];
            $src = $match[1];

            // Check for data-apex-exclude marker (set by HandleExclusion)
            if (strpos($full_tag, 'data-apex-exclude') !== false) {
                continue;
            }

            // Check URL-based exclusion (fallback)
            if ($this->is_excluded($src, $settings['excluded_scripts'])) {
                continue;
            }

            // Prepare Modified Tag
            $new_tag = $full_tag;

            // Strategy: Delay (Lazy) > Defer
            // Skip Delay if Bot
            if ($settings['delay_js'] && !$this->is_bot) {
                // Change type to apex/lazy and src to data-src
                $new_tag = preg_replace('/<script\b/i', '<script type="apex/lazy"', $new_tag, 1);
                // Word boundary so an existing data-src attribute isn't corrupted
                $new_tag = preg_replace('/(\s)src\s*=/i', '$1data-src=', $new_tag, 1);
                // Remove defer/async if present to avoid conflicts when swapped back
                $new_tag = preg_replace('/\s(defer|async)(?=[\s>])/i', '', $new_tag);
            } elseif ($settings['defer_js']) {
                // Add defer if not present as an attribute (don't match "defer"
                // appearing inside a src URL)
                if (!preg_match('/<script\b[^>]*\sdefer[\s>=]/i', $new_tag)) {
                    $new_tag = preg_replace('/<script\b/i', '<script defer', $new_tag, 1);
                }
            }

            // Strategy: Move to Footer
            // Regardless of Delay/Defer, moving to footer is usually good practice unless specific reasons.
            // If we delay, it doesn't matter much where it is, but footer is cleaner.
            if ($settings['move_to_footer']) {
                $moved_scripts[] = $new_tag;
                $replacements[$full_tag] = ''; // Remove from original position
            } else {
                $replacements[$full_tag] = $new_tag; // Replace in place
            }
        }

        // Apply removals/replacements
        $buffer = str_replace(array_keys($replacements), array_values($replacements), $buffer);

        // Inject moved scripts and Delay Handler
        $injection = '';

        if ($settings['delay_js']) {
            $injection .= $this->get_delay_js_script();
        }

        if (!empty($moved_scripts)) {
            $injection .= implode("\n", $moved_scripts);
        }

        if ($injection !== '') {
            $buffer = str_replace('</body>', $injection . '</body>', $buffer);
        }

        return $buffer;
    }

    /**
     * Check if script is excluded.
     *
     * @param string $src
     * @param array $exclusions
     * @return bool
     */
    private function is_excluded(string $src, array $exclusions): bool
    {
        foreach ($exclusions as $exclusion) {
            if (stripos($src, $exclusion) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Get the script to handle delayed execution.
     *
     * @return string
     */
    private function get_delay_js_script(): string
    {
        return <<<SCRIPT
<script>
(function() {
    var executed = false;
    function initApexLazy() {
        if (executed) return;
        executed = true;
        var scripts = document.querySelectorAll('script[type="apex/lazy"]');
        scripts.forEach(function(script) {
            var newScript = document.createElement('script');
            [].forEach.call(script.attributes, function(attr) {
                newScript.setAttribute(attr.name, attr.value);
            });
            newScript.setAttribute('src', script.getAttribute('data-src'));
            newScript.removeAttribute('data-src');
            newScript.removeAttribute('type');
            document.body.appendChild(newScript);
            script.remove();
        });
    }
    ['keydown','mousemove','touchstart','scroll'].forEach(function(ev){
        window.addEventListener(ev, initApexLazy, {passive: true, once: true});
    });
})();
</script>
SCRIPT;
    }
}
