<?php

declare(strict_types=1);

namespace Apex\Optimize\Admin;

/**
 * Smart Exclusion Presets
 * 
 * Pre-configured settings for common plugin/theme ecosystems.
 */
class Presets
{
    /**
     * Get all available presets.
     * 
     * @return array<string, array{name: string, description: string, settings: array}>
     */
    public static function get_all(): array
    {
        return [
            'woocommerce' => [
                'name' => 'WooCommerce Safe Mode',
                'description' => 'Excludes cart, checkout, and account pages. Prevents JS conflicts with payment gateways.',
                'icon' => '🛒',
                'settings' => [
                    'excluded_urls' => "/cart/\n/checkout/\n/my-account/\n/wc-api/",
                    'excluded_js_handles' => "wc-checkout\nwc-cart\nwc-add-to-cart\nwc-cart-fragments\nwoocommerce",
                    'excluded_css_handles' => "woocommerce-general\nwoocommerce-layout",
                ],
            ],
            'elementor' => [
                'name' => 'Elementor Compatible',
                'description' => 'Ensures Elementor editor and frontend animations work correctly.',
                'icon' => '🎨',
                'settings' => [
                    'excluded_js_handles' => "elementor-frontend\nelementor-pro-frontend\nelementor-waypoints\njquery-swiper",
                    'excluded_css_handles' => "elementor-frontend\nelementor-pro",
                ],
            ],
            'wpforms' => [
                'name' => 'WPForms Safe',
                'description' => 'Prevents form submission issues by excluding WPForms scripts.',
                'icon' => '📝',
                'settings' => [
                    'excluded_js_handles' => "wpforms\nwpforms-validation",
                ],
            ],
            'cf7' => [
                'name' => 'Contact Form 7 Safe',
                'description' => 'Ensures Contact Form 7 AJAX submissions work correctly.',
                'icon' => '📧',
                'settings' => [
                    'excluded_js_handles' => "contact-form-7\nwpcf7-recaptcha",
                ],
            ],
            'performance' => [
                'name' => 'Maximum Performance',
                'description' => 'Aggressive optimizations for maximum speed. May require testing.',
                'icon' => '🚀',
                'settings' => [
                    'minify_html' => true,
                    'combine_css' => true,
                    'remove_comments' => true,
                    'enable_js' => true,
                    'defer_js' => true,
                    'delay_js' => true,
                    'lazy_load' => true,
                    'webp_replace' => true,
                ],
            ],
            'conservative' => [
                'name' => 'Conservative / Safe',
                'description' => 'Minimal optimizations for maximum compatibility.',
                'icon' => '🛡️',
                'settings' => [
                    'minify_html' => true,
                    'combine_css' => false,
                    'remove_comments' => false,
                    'enable_js' => true,
                    'defer_js' => true,
                    'delay_js' => false,
                    'exclude_jquery' => true,
                    'lazy_load' => true,
                    'webp_replace' => false,
                ],
            ],
        ];
    }

    /**
     * Initialize presets functionality.
     */
    public function init(): void
    {
        add_action('wp_ajax_apex_apply_preset', [$this, 'ajax_apply_preset']);
    }

    /**
     * AJAX handler to apply a preset.
     */
    public function ajax_apply_preset(): void
    {
        check_ajax_referer('apex_admin', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }

        $preset_id = sanitize_text_field($_POST['preset'] ?? '');
        $presets = self::get_all();

        if (!isset($presets[$preset_id])) {
            wp_send_json_error('Invalid preset');
        }

        $preset = $presets[$preset_id];
        $current = get_option('apex_optimize_options', []);

        // Merge preset settings with current (preset values override, but preserve other settings)
        foreach ($preset['settings'] as $key => $value) {
            if (is_string($value) && isset($current[$key]) && is_string($current[$key])) {
                // For text fields, append rather than replace
                $existing = trim($current[$key]);
                $new_value = trim($value);
                if (!empty($existing)) {
                    // Avoid duplicates
                    $existing_lines = array_map('trim', explode("\n", $existing));
                    $new_lines = array_map('trim', explode("\n", $new_value));
                    $merged = array_unique(array_merge($existing_lines, $new_lines));
                    $current[$key] = implode("\n", array_filter($merged));
                } else {
                    $current[$key] = $new_value;
                }
            } else {
                // For boolean/other values, just override
                $current[$key] = $value;
            }
        }

        // Run through the same sanitizer as a normal settings save
        $current = (new Settings())->sanitize_settings($current);

        update_option('apex_optimize_options', $current);

        wp_send_json_success([
            'message' => 'Preset "' . $preset['name'] . '" applied successfully!',
            'settings' => $current,
        ]);
    }

    /**
     * Render the presets section.
     */
    public static function render_section(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $presets = self::get_all();
        ?>
        <div class="apex-presets"
            style="background: #f0f7ff; padding: 20px; border-radius: 4px; margin-top: 20px; border: 1px solid #c3d9f8;">
            <h3 style="margin-top: 0;">⚡ Quick Presets</h3>
            <p style="color: #666; margin-bottom: 15px;">One-click configurations for common setups. Presets merge with your
                current settings.</p>

            <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                <?php foreach ($presets as $id => $preset): ?>
                    <button type="button" class="button apex-preset-btn" data-preset="<?php echo esc_attr($id); ?>"
                        title="<?php echo esc_attr($preset['description']); ?>"
                        style="display: flex; align-items: center; gap: 5px;">
                        <span><?php echo esc_html($preset['icon']); ?></span>
                        <span><?php echo esc_html($preset['name']); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>

            <div id="apex-preset-status" style="margin-top: 10px; display: none;"></div>
        </div>

        <script>
            jQuery(function ($) {
                $('.apex-preset-btn').on('click', function () {
                    var preset = $(this).data('preset');
                    var $btn = $(this);
                    var $status = $('#apex-preset-status');

                    if (!confirm('Apply the "' + $btn.text().trim() + '" preset? This will merge with your current settings.')) {
                        return;
                    }

                    $btn.prop('disabled', true);
                    $status.html('<span style="color: #0073aa;">Applying preset...</span>').show();

                    $.post(ajaxurl, {
                        action: 'apex_apply_preset',
                        nonce: '<?php echo wp_create_nonce('apex_admin'); ?>',
                        preset: preset
                    }, function (response) {
                        if (response.success) {
                            $status.html('<span style="color: #46b450;">✓ ' + response.data.message + ' Reloading...</span>');
                            setTimeout(function () {
                                location.reload();
                            }, 1000);
                        } else {
                            $status.html('<span style="color: #dc3232;">✗ Error: ' + (response.data || 'Unknown error') + '</span>');
                            $btn.prop('disabled', false);
                        }
                    }).fail(function () {
                        $status.html('<span style="color: #dc3232;">✗ Request failed</span>');
                        $btn.prop('disabled', false);
                    });
                });
            });
        </script>
        <?php
    }
}
