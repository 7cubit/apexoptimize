<?php

declare(strict_types=1);

namespace Apex\Optimize\Admin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Settings
 *
 * Handles the admin settings page for Apex Optimize.
 */
class Settings
{
    /**
     * @var string Option name
     */
    private const OPTION_NAME = 'apex_optimize_options';

    /**
     * Initialize the settings.
     */
    public function run(): void
    {
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /**
     * Enqueue admin assets.
     */
    public function enqueue_assets(string $hook): void
    {
        if ($hook !== 'toplevel_page_apex-optimize') {
            return;
        }

        wp_enqueue_style(
            'apex-optimize-admin',
            APEX_OPTIMIZE_URL . 'assets/css/admin.css',
            [],
            APEX_OPTIMIZE_VERSION
        );

        wp_enqueue_script(
            'apex-optimize-admin',
            APEX_OPTIMIZE_URL . 'assets/js/admin.js',
            [],
            APEX_OPTIMIZE_VERSION,
            true
        );

        wp_localize_script('apex-optimize-admin', 'apexOptimize', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('apex_optimize_nonce')
        ]);
    }

    /**
     * Add the menu item.
     */
    public function add_admin_menu(): void
    {
        add_menu_page(
            __('Apex Optimize', 'apex-optimize'),
            __('Apex Optimize', 'apex-optimize'),
            'manage_options',
            'apex-optimize',
            [$this, 'render_settings_page'],
            'dashicons-performance',
            100
        );
    }

    /**
     * Register settings.
     */
    public function register_settings(): void
    {
        register_setting(
            'apex_optimize_group',
            self::OPTION_NAME,
            [
                'type' => 'array',
                'sanitize_callback' => [$this, 'sanitize_settings'],
                'default' => $this->get_defaults()
            ]
        );
    }

    /**
     * Get default settings.
     */
    private function get_defaults(): array
    {
        return [
            // General
            'debug_mode' => false,
            'debug_admin_only' => true, // Visual debugger only for admins
            'debug_paths' => '',        // Paths to show debugger on
            'disable_logged_in' => false,
            'excluded_urls' => '',
            // Test Mode
            'test_mode' => 'off', // off, query_param, ip_based
            'test_mode_param' => 'apex_test',
            'test_mode_ips' => '',
            // HTML/CSS
            'minify_html' => true,
            'combine_css' => true,
            'remove_comments' => true,
            'excluded_css_handles' => '',
            // JS
            'enable_js' => true,
            'defer_js' => true,
            'delay_js' => false,
            'exclude_jquery' => true,
            'excluded_js_handles' => '',
            // Media
            'lazy_load' => true,
            'webp_replace' => false,
        ];
    }

    /**
     * Sanitize settings.
     *
     * @param mixed $input Raw value from options.php or import — not guaranteed
     *                     to be an array, so no type hint (strict_types).
     */
    public function sanitize_settings($input): array
    {
        if (!is_array($input)) {
            $input = [];
        }

        $output = [];
        $defaults = $this->get_defaults();

        foreach ($defaults as $key => $default_value) {
            if (is_bool($default_value)) {
                // Boolean toggles
                $output[$key] = isset($input[$key]) ? (bool) $input[$key] : false;
            } elseif (is_string($default_value)) {
                // Text fields (like excluded_urls)
                $output[$key] = isset($input[$key]) && is_scalar($input[$key])
                    ? sanitize_textarea_field((string) $input[$key])
                    : '';
            } else {
                // Other types - use as-is with basic sanitization
                $output[$key] = isset($input[$key]) && is_scalar($input[$key])
                    ? sanitize_text_field((string) $input[$key])
                    : $default_value;
            }
        }

        // Enum: test_mode must be one of the known values
        if (!in_array($output['test_mode'], ['off', 'query_param', 'ip_based'], true)) {
            $output['test_mode'] = 'off';
        }

        // test_mode_param is used as a query-arg name — restrict charset
        $output['test_mode_param'] = preg_replace('/[^A-Za-z0-9_-]/', '', $output['test_mode_param']) ?: 'apex_test';

        return $output;
    }

    /**
     * Render the settings page.
     */
    public function render_settings_page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $options = get_option(self::OPTION_NAME, $this->get_defaults());
        ?>
        <div class="wrap apex-wrap">
            <div class="apex-header">
                <h1><?php esc_html_e('Apex Optimize Dashboard', 'apex-optimize'); ?></h1>
                <span>v<?php echo esc_html(APEX_OPTIMIZE_VERSION); ?></span>
            </div>

            <form method="post" action="options.php">
                <?php settings_fields('apex_optimize_group'); ?>

                <h2 class="nav-tab-wrapper apex-nav-tabs">
                    <a href="#general" class="nav-tab apex-nav-tab nav-tab-active">General</a>
                    <a href="#html-css" class="nav-tab apex-nav-tab">HTML & CSS</a>
                    <a href="#javascript" class="nav-tab apex-nav-tab">JavaScript</a>
                    <a href="#media" class="nav-tab apex-nav-tab">Media</a>
                    <a href="#advanced" class="nav-tab apex-nav-tab">Advanced</a>
                </h2>

                <div class="apex-content">
                    <!-- General Tab -->
                    <div id="general" class="apex-section active">
                        <h2 class="apex-title">General Settings</h2>
                        <table class="form-table apex-form-table">
                            <?php $this->render_toggle('debug_mode', 'Debug Mode', 'Enable the visual debug overlay on the frontend.', $options); ?>

                            <tr class="apex-debug-options"
                                style="<?php echo ($options['debug_mode'] ?? false) ? '' : 'display:none;'; ?>">
                                <th scope="row">Debug Options</th>
                                <td>
                                    <label style="display: block; margin-bottom: 8px;">
                                        <input type="checkbox"
                                            name="<?php echo esc_attr(self::OPTION_NAME . '[debug_admin_only]'); ?>" value="1"
                                            <?php checked($options['debug_admin_only'] ?? true); ?>>
                                        Show only to Admins
                                    </label>
                                    <textarea name="<?php echo esc_attr(self::OPTION_NAME . '[debug_paths]'); ?>" rows="2"
                                        cols="50" class="large-text code"
                                        placeholder="/test-page/&#10;/sample-page/"><?php echo esc_textarea($options['debug_paths'] ?? ''); ?></textarea>
                                    <span class="apex-description">Limit debug overlay to specific paths (one per line). Leave
                                        empty for all pages.</span>
                                </td>
                            </tr>

                            <?php $this->render_toggle('disable_logged_in', 'Disable for Logged In Users', 'Bypass all optimizations if user is logged in.', $options); ?>

                            <tr>
                                <th scope="row">Excluded URLs</th>
                                <td>
                                    <textarea name="<?php echo esc_attr(self::OPTION_NAME . '[excluded_urls]'); ?>" rows="5"
                                        cols="50"
                                        class="large-text code"><?php echo esc_textarea($options['excluded_urls'] ?? ''); ?></textarea>
                                    <span class="apex-description">One URL pattern per line. Supports partial matches. (e.g.
                                        <code>/checkout/</code> or <code>/my-account/</code>)</span>
                                </td>
                            </tr>

                            <tr>
                                <th scope="row">Test Mode</th>
                                <td>
                                    <select name="<?php echo esc_attr(self::OPTION_NAME . '[test_mode]'); ?>">
                                        <option value="off" <?php selected($options['test_mode'] ?? 'off', 'off'); ?>>Disabled
                                        </option>
                                        <option value="query_param" <?php selected($options['test_mode'] ?? 'off', 'query_param'); ?>>Query Parameter</option>
                                        <option value="ip_based" <?php selected($options['test_mode'] ?? 'off', 'ip_based'); ?>>
                                            IP Whitelist</option>
                                    </select>
                                    <span class="apex-description">Only run optimizations when condition is met.</span>
                                </td>
                            </tr>

                            <tr class="apex-test-mode-param"
                                style="<?php echo ($options['test_mode'] ?? 'off') === 'query_param' ? '' : 'display:none;'; ?>">
                                <th scope="row">Query Parameter</th>
                                <td>
                                    <input type="text" name="<?php echo esc_attr(self::OPTION_NAME . '[test_mode_param]'); ?>"
                                        value="<?php echo esc_attr($options['test_mode_param'] ?? 'apex_test'); ?>"
                                        class="regular-text">
                                    <span class="apex-description">Add
                                        <code>?<?php echo esc_html($options['test_mode_param'] ?? 'apex_test'); ?>=1</code> to
                                        URL to enable optimizations.</span>
                                </td>
                            </tr>

                            <tr class="apex-test-mode-ips"
                                style="<?php echo ($options['test_mode'] ?? 'off') === 'ip_based' ? '' : 'display:none;'; ?>">
                                <th scope="row">Allowed IPs</th>
                                <td>
                                    <textarea name="<?php echo esc_attr(self::OPTION_NAME . '[test_mode_ips]'); ?>" rows="3"
                                        cols="50"
                                        class="large-text code"><?php echo esc_textarea($options['test_mode_ips'] ?? ''); ?></textarea>
                                    <span class="apex-description">One IP per line. Only these IPs will see
                                        optimizations.</span>
                                </td>
                            </tr>

                            <!-- Cache Purge Button (handled via Ajax usually, but simple link here for now) -->
                            <tr>
                                <th scope="row">Cache Actions</th>
                                <td>
                                    <button type="button" id="apex-clear-cache-admin" class="button button-large">Purge All
                                        Cache</button>
                                    <span class="apex-description">Clears all cached CSS and minified files.</span>
                                </td>
                            </tr>
                        </table>

                        <script>
                            jQuery(function ($) {
                                $('select[name*="test_mode]"]').on('change', function () {
                                    var mode = $(this).val();
                                    $('.apex-test-mode-param').toggle(mode === 'query_param');
                                    $('.apex-test-mode-ips').toggle(mode === 'ip_based');
                                });
                            });
                        </script>
                    </div>

                    <!-- HTML/CSS Tab -->
                    <div id="html-css" class="apex-section">
                        <h2 class="apex-title">HTML & CSS Optimization</h2>
                        <table class="form-table apex-form-table">
                            <?php $this->render_toggle('minify_html', 'Minify HTML', 'Remove whitespace and comments from HTML.', $options); ?>
                            <?php $this->render_toggle('remove_comments', 'Remove Comments', 'Aggressively strip HTML comments (preserves IE conditionals).', $options); ?>
                            <?php $this->render_toggle('combine_css', 'Combine & Minify CSS', 'Merge local CSS files into a new file.', $options); ?>

                            <tr>
                                <th scope="row">Excluded CSS Handles</th>
                                <td>
                                    <textarea name="<?php echo esc_attr(self::OPTION_NAME . '[excluded_css_handles]'); ?>"
                                        rows="3" cols="50"
                                        class="large-text code"><?php echo esc_textarea($options['excluded_css_handles'] ?? ''); ?></textarea>
                                    <span class="apex-description">One handle per line. These stylesheets won't be combined.
                                        Find handles in page source or via Query Monitor plugin.</span>
                                </td>
                            </tr>
                        </table>
                    </div>

                    <!-- Javascript Tab -->
                    <div id="javascript" class="apex-section">
                        <h2 class="apex-title">JavaScript Optimization</h2>
                        <table class="form-table apex-form-table">
                            <?php $this->render_toggle('enable_js', 'Enable JS Optimization', 'Master switch: enable all JavaScript optimizations.', $options); ?>
                            <?php $this->render_toggle('defer_js', 'Defer JavaScript', 'Add defer attribute to script tags.', $options); ?>
                            <?php $this->render_toggle('exclude_jquery', 'Exclude jQuery', 'Prevent jQuery from being deferred/delayed to ensure compatibility.', $options); ?>
                            <?php $this->render_toggle('delay_js', 'Delay Execution', 'Delay script execution until user interaction (Advanced).', $options); ?>

                            <tr>
                                <th scope="row">Excluded JS Handles</th>
                                <td>
                                    <textarea name="<?php echo esc_attr(self::OPTION_NAME . '[excluded_js_handles]'); ?>"
                                        rows="3" cols="50"
                                        class="large-text code"><?php echo esc_textarea($options['excluded_js_handles'] ?? ''); ?></textarea>
                                    <span class="apex-description">One handle per line. These scripts won't be deferred/delayed.
                                        Find handles via Query Monitor plugin.</span>
                                </td>
                            </tr>
                        </table>
                    </div>

                    <!-- Media Tab -->
                    <div id="media" class="apex-section">
                        <h2 class="apex-title">Media Optimization</h2>
                        <table class="form-table apex-form-table">
                            <?php $this->render_toggle('lazy_load', 'Lazy Load Images', 'Add loading="lazy" to images.', $options); ?>
                            <?php $this->render_toggle('webp_replace', 'WebP Replacement', 'Serve .webp versions of images if they exist.', $options); ?>
                        </table>
                    </div>

                    <!-- Advanced Tab -->
                    <div id="advanced" class="apex-section">
                        <h2 class="apex-title">Advanced Settings</h2>

                        <?php
                        // Presets Section
                        \Apex\Optimize\Admin\Presets::render_section();
                        ?>
                    </div>
                </div>

                <div class="apex-footer-actions">
                    <?php submit_button('Save Changes', 'apex-btn-save', 'submit', false); ?>
                </div>
            </form>

            <script>
                jQuery(function ($) {
                    // Toggle debug options visibility
                    $('input[name*="debug_mode"]').on('change', function () {
                        $('.apex-debug-options').toggle($(this).is(':checked'));
                    });
                });
            </script>

            <?php
            // Cache Stats Section
            $cache_health = \Apex\Optimize\Core\Plugin::get_instance()->get_cache_health();
            $stats = $cache_health->get_stats();
            ?>
            <div class="apex-cache-stats"
                style="background: #fff; padding: 20px; margin-top: 20px; border-radius: 4px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                <h3 style="margin-top: 0;">📊 Cache Statistics</h3>
                <table class="widefat" style="max-width: 500px;">
                    <tbody>
                        <tr>
                            <td><strong>Cache Size</strong></td>
                            <td><?php echo esc_html($stats['size_formatted']); ?></td>
                        </tr>
                        <tr>
                            <td><strong>Cached Files</strong></td>
                            <td><?php echo esc_html($stats['file_count']); ?> files</td>
                        </tr>
                        <?php if ($stats['oldest_file']): ?>
                            <tr>
                                <td><strong>Oldest File</strong></td>
                                <td><?php echo esc_html(human_time_diff($stats['oldest_file'], time())); ?> ago</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php
            // Import/Export Section
            \Apex\Optimize\Admin\ImportExport::render_section();
            ?>
        </div>
        <?php
    }

    /**
     * Helper to render a toggle switch.
     */
    private function render_toggle(string $id, string $label, string $description, array $options): void
    {
        $checked = isset($options[$id]) && $options[$id] ? 'checked' : '';
        $name = self::OPTION_NAME . '[' . $id . ']';
        ?>
        <tr>
            <th scope="row"><?php echo esc_html($label); ?></th>
            <td>
                <div class="apex-toggle-wrapper">
                    <label class="apex-switch">
                        <input type="checkbox" name="<?php echo esc_attr($name); ?>" value="1" <?php echo $checked; ?>>
                        <span class="apex-slider"></span>
                    </label>
                </div>
                <span class="apex-description"><?php echo esc_html($description); ?></span>
            </td>
        </tr>
        <?php
    }
}
