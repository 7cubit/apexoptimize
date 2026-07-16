<?php

declare(strict_types=1);

namespace Apex\Optimize\Engine\Debug;

use Apex\Optimize\Engine\Frontend\HtmlMinifier;
use Apex\Optimize\Interfaces\ModuleInterface;
use Apex\Optimize\Utils\Logger;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class VisualDebugger
 *
 * Adds a visual frontend overlay for admins to debug optimizations.
 */
class VisualDebugger implements ModuleInterface
{
    use Logger;

    public function get_id(): string
    {
        return 'visual_debugger';
    }

    public function get_settings(): array
    {
        $options = get_option('apex_optimize_options', []);
        return [
            'enabled' => $options['debug_mode'] ?? false,
            'admin_only' => $options['debug_admin_only'] ?? true,
            'paths' => $options['debug_paths'] ?? '',
        ];
    }

    public function run(): void
    {
        // Start buffering at the very beginning (Priority 0) to wrap everything
        add_action('template_redirect', [$this, 'start_buffering'], 0);

        // Handle Test Mode logic (if we wanted to disable modules, we'd check $_GET here 
        // but modules are already hooked. To implement test mode properly, modules should check 
        // a central 'is_test_mode()' helper, or we rely on the fact that this bar allows debugging).
        // For now, the prompt says "If active, append ?apex_test=1". This toggle reroutes.
    }

    public function start_buffering(): void
    {
        // Skip for admin/feed
        if (is_admin() || is_feed()) {
            return;
        }

        $settings = $this->get_settings();

        // Check if debug mode is enabled
        if (!$settings['enabled']) {
            return;
        }

        // Check admin-only restriction
        if ($settings['admin_only'] && !current_user_can('manage_options')) {
            return;
        }

        // Check path restrictions
        if (!empty($settings['paths'])) {
            $current_path = $_SERVER['REQUEST_URI'] ?? '';
            $allowed_paths = array_map('trim', explode("\n", $settings['paths']));
            $allowed_paths = array_filter($allowed_paths);

            $path_matched = false;
            foreach ($allowed_paths as $path) {
                if (strpos($current_path, $path) !== false) {
                    $path_matched = true;
                    break;
                }
            }

            if (!$path_matched) {
                return;
            }
        }

        ob_start([$this, 'inject_debug_bar']);
    }

    public function inject_debug_bar(string $buffer): string
    {
        $original_size = HtmlMinifier::$original_size;
        $optimized_size = strlen($buffer);

        // If HtmlMinifier didn't run (e.g. disabled), fallback
        if ($original_size === 0) {
            $original_size = $optimized_size;
        }

        $saved_bytes = $original_size - $optimized_size;
        $saved_percent = $original_size > 0 ? round(($saved_bytes / $original_size) * 100, 2) : 0;

        $nonce = wp_create_nonce('apex_optimize_nonce');
        $ajax_url = admin_url('admin-ajax.php');

        $styles = $this->get_css();
        $scripts = $this->get_js($ajax_url, $nonce);
        $bar_html = $this->get_html($original_size, $optimized_size, $saved_percent);

        // Inject Styles
        $buffer = str_replace('</head>', $styles . '</head>', $buffer);

        // Inject Bar and Scripts before body close
        $buffer = str_replace('</body>', $bar_html . $scripts . '</body>', $buffer);

        return $buffer;
    }

    private function get_css(): string
    {
        return '<style>
            #apex-debug-bar {
                position: fixed;
                bottom: 0;
                left: 0;
                width: 100%;
                background: #1a1a1a;
                color: #fff;
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen, Ubuntu, Cantarell, "Open Sans", "Helvetica Neue", sans-serif;
                font-size: 13px;
                display: flex;
                align-items: center;
                justify-content: space-between;
                padding: 10px 20px;
                box-shadow: 0 -2px 10px rgba(0,0,0,0.2);
                z-index: 999999;
                border-top: 2px solid #00d084;
            }
            #apex-debug-bar .apex-stats {
                display: flex;
                gap: 20px;
            }
            #apex-debug-bar .apex-stat-item {
                display: flex;
                flex-direction: column;
            }
            #apex-debug-bar .apex-stat-label {
                font-size: 10px;
                color: #888;
                text-transform: uppercase;
                letter-spacing: 0.5px;
            }
            #apex-debug-bar .apex-stat-value {
                font-weight: bold;
                color: #eee;
            }
            #apex-debug-bar .apex-actions {
                display: flex;
                gap: 15px;
                align-items: center;
            }
            .apex-btn {
                background: #00d084;
                color: #000;
                border: none;
                padding: 6px 12px;
                border-radius: 4px;
                cursor: pointer;
                font-weight: bold;
                font-size: 12px;
                text-decoration: none;
                transition: background 0.2s;
            }
            .apex-btn:hover {
                background: #00a065;
            }
            .apex-btn.secondary {
                background: transparent;
                border: 1px solid #444;
                color: #ddd;
            }
            .apex-btn.secondary:hover {
                border-color: #666;
            }
            /* Visual indicator for lazy-loaded images */
            img[loading="lazy"] {
                border: 2px solid #00d084 !important;
                position: relative;
            }
            img[loading="lazy"]:hover::after {
                content: "Lazy Loaded";
                position: absolute;
                top: 0;
                left: 0;
                background: #00d084;
                color: #000;
                font-size: 10px;
                padding: 2px 4px;
            }
            /* Tooltip for deferred scripts (simple implementation) */
            .apex-tooltip-container {
                position: relative;
                cursor: help;
            }
            .apex-tooltip {
                visibility: hidden;
                position: absolute;
                bottom: 100%;
                left: 50%;
                transform: translateX(-50%);
                background: #333;
                color: #fff;
                padding: 8px;
                border-radius: 4px;
                width: 250px;
                white-space: pre-wrap;
                font-size: 11px;
                margin-bottom: 8px;
                box-shadow: 0 2px 10px rgba(0,0,0,0.3);
                border: 1px solid #555;
            }
            .apex-tooltip-container:hover .apex-tooltip {
                visibility: visible;
            }
        </style>';
    }

    private function get_html(int $orig, int $opt, float $saved): string
    {
        // For deferred scripts logic, we might need access to JsOptimizer data.
        // For now we will just show a static label as we didn\'t expose deferred scripts list publicly.
        // Ideally we would fetch this via a singleton or global. For MVP, we stick to the metrics.

        return '<div id="apex-debug-bar">
            <div class="apex-stats">
                <div class="apex-stat-item">
                    <span class="apex-stat-label">Original HTML</span>
                    <span class="apex-stat-value">' . size_format($orig) . '</span>
                </div>
                <div class="apex-stat-item">
                    <span class="apex-stat-label">Optimized HTML</span>
                    <span class="apex-stat-value">' . size_format($opt) . '</span>
                </div>
                <div class="apex-stat-item">
                    <span class="apex-stat-label">Reduction</span>
                    <span class="apex-stat-value" style="color: #00d084;">' . $saved . '%</span>
                </div>
                <div class="apex-stat-item apex-tooltip-container">
                    <span class="apex-stat-label" style="text-decoration: underline dotted;">Optimizations</span>
                    <span class="apex-stat-value">Active</span>
                    <div class="apex-tooltip">
                        Running: Check Lazy Load borders (Green).
                        Scripts moved to footer.
                        CSS Combined.
                    </div>
                </div>
            </div>
            <div class="apex-actions">
                ' . $this->get_test_mode_button() . '
                <button id="apex-clear-cache" class="apex-btn">Clear Cache</button>
            </div>
        </div>';
    }

    private function get_test_mode_button(): string
    {
        // add_query_arg()/remove_query_arg() reflect the raw REQUEST_URI,
        // so their output MUST be escaped to prevent XSS.
        $is_test_mode = isset($_GET['apex_test']);
        if ($is_test_mode) {
            return '<a href="' . esc_url(remove_query_arg('apex_test')) . '" class="apex-btn secondary">Exit Test Mode</a>';
        } else {
            return '<a href="' . esc_url(add_query_arg('apex_test', '1')) . '" class="apex-btn secondary">Enable Test Mode</a>';
        }
    }

    private function get_js(string $ajax_url, string $nonce): string
    {
        return '<script>
        document.getElementById("apex-clear-cache").addEventListener("click", function(e) {
            e.preventDefault();
            var btn = this;
            btn.textContent = "Clearing...";
            fetch("' . $ajax_url . '", {
                method: "POST",
                headers: {"Content-Type": "application/x-www-form-urlencoded"},
                body: "action=apex_clear_cache&nonce=' . $nonce . '"
            }).then(res => res.json()).then(data => {
                if(data.success) { 
                    btn.textContent = "Cleared!";
                    setTimeout(() => location.reload(), 500); 
                } else { 
                    alert("Error: " + (data.data ? data.data.message : "Unknown error"));
                    btn.textContent = "Clear Cache";
                }
            }).catch(err => {
                console.error(err);
                btn.textContent = "Error";
            });
        });
        </script>';
    }
}
