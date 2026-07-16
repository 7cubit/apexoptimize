<?php

declare(strict_types=1);

namespace Apex\Optimize\Admin;

/**
 * Diagnostics Page
 * 
 * Shows system health checks and provides copy-to-clipboard for support.
 */
class Diagnostics
{
    /**
     * Initialize diagnostics page.
     */
    public function init(): void
    {
        add_action('admin_menu', [$this, 'add_submenu_page']);
    }

    /**
     * Add submenu page under Apex Optimize.
     */
    public function add_submenu_page(): void
    {
        add_submenu_page(
            'apex-optimize',
            __('Diagnostics', 'apex-optimize'),
            __('Diagnostics', 'apex-optimize'),
            'manage_options',
            'apex-diagnostics',
            [$this, 'render_page']
        );
    }

    /**
     * Get all diagnostic checks.
     * 
     * @return array<string, array{status: string, value: string, message: string}>
     */
    public function get_checks(): array
    {
        $checks = [];

        // PHP Version (plugin requires 8.0)
        $php_version = PHP_VERSION;
        $php_ok = version_compare($php_version, '8.0', '>=');
        $checks['php_version'] = [
            'label' => 'PHP Version',
            'status' => $php_ok ? 'good' : 'warning',
            'value' => $php_version,
            'message' => $php_ok ? '' : 'PHP 8.0+ required',
        ];

        // GD Extension
        $gd_loaded = extension_loaded('gd');
        $checks['gd_extension'] = [
            'label' => 'GD Extension',
            'status' => $gd_loaded ? 'good' : 'warning',
            'value' => $gd_loaded ? 'Installed' : 'Not installed',
            'message' => $gd_loaded ? '' : 'Required for WebP conversion',
        ];

        // Imagick Extension
        $imagick_loaded = extension_loaded('imagick');
        $checks['imagick_extension'] = [
            'label' => 'Imagick Extension',
            'status' => $imagick_loaded ? 'good' : 'info',
            'value' => $imagick_loaded ? 'Installed' : 'Not installed',
            'message' => 'Optional, improves image processing',
        ];

        // mbstring Extension
        $mbstring_loaded = extension_loaded('mbstring');
        $checks['mbstring_extension'] = [
            'label' => 'mbstring Extension',
            'status' => $mbstring_loaded ? 'good' : 'warning',
            'value' => $mbstring_loaded ? 'Installed' : 'Not installed',
            'message' => $mbstring_loaded ? '' : 'Required for proper text handling',
        ];

        // Cache Directory
        $cache_dir = WP_CONTENT_DIR . '/cache/apex';
        $cache_exists = is_dir($cache_dir);
        $cache_writable = $cache_exists ? is_writable($cache_dir) : is_writable(WP_CONTENT_DIR);
        $checks['cache_directory'] = [
            'label' => 'Cache Directory',
            'status' => $cache_writable ? 'good' : 'error',
            'value' => $cache_exists ? 'Exists' : 'Will be created',
            'message' => $cache_writable ? '' : 'Not writable! Check permissions.',
        ];

        // Cache Size
        $cache_size = $this->get_directory_size($cache_dir);
        $cache_files = $this->count_files($cache_dir);
        $checks['cache_stats'] = [
            'label' => 'Cache Stats',
            'status' => 'info',
            'value' => sprintf('%s (%d files)', size_format($cache_size), $cache_files),
            'message' => '',
        ];

        // WP_DEBUG
        $debug_on = defined('WP_DEBUG') && WP_DEBUG;
        $checks['wp_debug'] = [
            'label' => 'WP_DEBUG',
            'status' => $debug_on ? 'warning' : 'good',
            'value' => $debug_on ? 'Enabled' : 'Disabled',
            'message' => $debug_on ? 'Disable in production for performance' : '',
        ];

        // Memory Limit
        $memory_limit = ini_get('memory_limit');
        $memory_bytes = wp_convert_hr_to_bytes($memory_limit);
        $memory_ok = $memory_bytes >= 128 * MB_IN_BYTES;
        $checks['memory_limit'] = [
            'label' => 'Memory Limit',
            'status' => $memory_ok ? 'good' : 'warning',
            'value' => $memory_limit,
            'message' => $memory_ok ? '' : '128M+ recommended',
        ];

        // Max Execution Time
        $max_exec = ini_get('max_execution_time');
        $exec_ok = (int) $max_exec >= 30 || $max_exec === '0';
        $checks['max_execution_time'] = [
            'label' => 'Max Execution Time',
            'status' => $exec_ok ? 'good' : 'warning',
            'value' => $max_exec === '0' ? 'Unlimited' : $max_exec . 's',
            'message' => $exec_ok ? '' : '30s+ recommended',
        ];

        // WordPress Version (plugin requires 6.0)
        global $wp_version;
        $wp_ok = version_compare($wp_version, '6.0', '>=');
        $checks['wordpress_version'] = [
            'label' => 'WordPress Version',
            'status' => $wp_ok ? 'good' : 'warning',
            'value' => $wp_version,
            'message' => $wp_ok ? '' : 'WP 6.0+ required',
        ];

        // Safe Mode Status
        $safe_mode = new \Apex\Optimize\Core\SafeMode();
        $safe_mode_active = $safe_mode->is_active();
        $checks['safe_mode'] = [
            'label' => 'Safe Mode',
            'status' => $safe_mode_active ? 'error' : 'good',
            'value' => $safe_mode_active ? 'ACTIVE' : 'Inactive',
            'message' => $safe_mode_active ? 'Optimizations are disabled!' : '',
        ];

        return $checks;
    }

    /**
     * Get directory size in bytes.
     */
    private function get_directory_size(string $dir): int
    {
        if (!is_dir($dir)) {
            return 0;
        }

        $size = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $size += $file->getSize();
            }
        }

        return $size;
    }

    /**
     * Count files in directory.
     */
    private function count_files(string $dir): int
    {
        if (!is_dir($dir)) {
            return 0;
        }

        $count = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Generate diagnostics text for copying.
     */
    public function generate_diagnostics_text(): string
    {
        $checks = $this->get_checks();
        $lines = [
            '=== Apex Optimize Diagnostics ===',
            'Generated: ' . current_time('mysql'),
            'Site URL: ' . home_url(),
            '',
        ];

        foreach ($checks as $check) {
            $status_icon = match ($check['status']) {
                'good' => '✓',
                'warning' => '⚠',
                'error' => '✗',
                default => 'ℹ',
            };
            $line = sprintf('%s %s: %s', $status_icon, $check['label'], $check['value']);
            if (!empty($check['message'])) {
                $line .= ' (' . $check['message'] . ')';
            }
            $lines[] = $line;
        }

        // Add active plugins
        $lines[] = '';
        $lines[] = '=== Active Plugins ===';
        $plugins = get_option('active_plugins', []);
        foreach ($plugins as $plugin) {
            $lines[] = '- ' . $plugin;
        }

        return implode("\n", $lines);
    }

    /**
     * Render the diagnostics page.
     */
    public function render_page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $checks = $this->get_checks();
        ?>
        <div class="wrap apex-diagnostics">
            <h1><?php esc_html_e('Apex Optimize Diagnostics', 'apex-optimize'); ?></h1>

            <div class="apex-diagnostics-card"
                style="background: #fff; padding: 20px; margin: 20px 0; border-radius: 4px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                <h2 style="margin-top: 0;">System Health</h2>

                <table class="widefat" style="margin-top: 15px;">
                    <thead>
                        <tr>
                            <th>Check</th>
                            <th>Status</th>
                            <th>Value</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($checks as $key => $check): ?>
                            <tr>
                                <td><strong><?php echo esc_html($check['label']); ?></strong></td>
                                <td>
                                    <?php
                                    $icons = [
                                        'good' => '<span style="color: #46b450;">✓ Good</span>',
                                        'warning' => '<span style="color: #ffb900;">⚠ Warning</span>',
                                        'error' => '<span style="color: #dc3232;">✗ Error</span>',
                                        'info' => '<span style="color: #0073aa;">ℹ Info</span>',
                                    ];
                                    echo $icons[$check['status']] ?? $check['status'];
                                    ?>
                                </td>
                                <td><code><?php echo esc_html($check['value']); ?></code></td>
                                <td><?php echo esc_html($check['message']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="apex-diagnostics-card"
                style="background: #fff; padding: 20px; margin: 20px 0; border-radius: 4px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                <h2 style="margin-top: 0;">Copy Diagnostics</h2>
                <p>Click the button below to copy diagnostic information for support.</p>

                <textarea id="apex-diagnostics-text" readonly
                    style="width: 100%; height: 200px; font-family: monospace; font-size: 12px; margin-bottom: 10px;"><?php echo esc_textarea($this->generate_diagnostics_text()); ?></textarea>

                <button type="button" class="button button-primary" id="apex-copy-diagnostics">
                    📋 Copy to Clipboard
                </button>
                <span id="apex-copy-status" style="margin-left: 10px; color: #46b450; display: none;">Copied!</span>
            </div>
        </div>

        <script>
            jQuery(function ($) {
                $('#apex-copy-diagnostics').on('click', function () {
                    var textarea = document.getElementById('apex-diagnostics-text');
                    textarea.select();
                    textarea.setSelectionRange(0, 99999);

                    try {
                        document.execCommand('copy');
                        $('#apex-copy-status').fadeIn().delay(2000).fadeOut();
                    } catch (err) {
                        alert('Failed to copy. Please select and copy manually.');
                    }
                });
            });
        </script>
        <?php
    }
}
