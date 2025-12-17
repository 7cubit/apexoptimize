<?php

declare(strict_types=1);

namespace Apex\Optimize\Admin;

/**
 * Onboarding Wizard
 * 
 * First-run setup wizard to configure recommended defaults.
 */
class Onboarding
{
    private const OPTION_COMPLETE = 'apex_onboarding_complete';
    private const OPTION_DISMISSED = 'apex_onboarding_dismissed';

    /**
     * Initialize onboarding.
     */
    public function init(): void
    {
        // Check if we should show onboarding
        if ($this->should_show_wizard()) {
            add_action('admin_notices', [$this, 'render_wizard_notice']);
        }

        // AJAX handlers
        add_action('wp_ajax_apex_complete_onboarding', [$this, 'ajax_complete']);
        add_action('wp_ajax_apex_dismiss_onboarding', [$this, 'ajax_dismiss']);
    }

    /**
     * Check if wizard should be shown.
     */
    private function should_show_wizard(): bool
    {
        // Don't show if already complete or dismissed
        if (get_option(self::OPTION_COMPLETE) || get_option(self::OPTION_DISMISSED)) {
            return false;
        }

        // Only show on our settings page
        global $pagenow;
        if ($pagenow !== 'admin.php' || ($_GET['page'] ?? '') !== 'apex-optimize') {
            return false;
        }

        return current_user_can('manage_options');
    }

    /**
     * Get recommended defaults.
     */
    public static function get_recommended_settings(): array
    {
        return [
            'minify_html' => true,
            'combine_css' => true,
            'remove_comments' => true,
            'enable_js' => true,
            'defer_js' => true,
            'delay_js' => false, // Off by default - can cause issues
            'exclude_jquery' => true,
            'lazy_load' => true,
            'webp_replace' => false, // Off by default - requires WebP files to exist
            'disable_logged_in' => false,
            'test_mode' => 'off',
        ];
    }

    /**
     * AJAX: Complete onboarding with settings.
     */
    public function ajax_complete(): void
    {
        check_ajax_referer('apex_admin', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }

        $apply_recommended = (bool) ($_POST['apply_recommended'] ?? false);

        if ($apply_recommended) {
            $current = get_option('apex_optimize_options', []);
            $recommended = self::get_recommended_settings();
            $merged = array_merge($current, $recommended);
            update_option('apex_optimize_options', $merged);
        }

        update_option(self::OPTION_COMPLETE, true);

        wp_send_json_success([
            'message' => $apply_recommended
                ? 'Setup complete! Recommended settings have been applied.'
                : 'Setup complete! You can configure settings manually.',
        ]);
    }

    /**
     * AJAX: Dismiss onboarding.
     */
    public function ajax_dismiss(): void
    {
        check_ajax_referer('apex_admin', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }

        update_option(self::OPTION_DISMISSED, true);

        wp_send_json_success();
    }

    /**
     * Render the wizard notice.
     */
    public function render_wizard_notice(): void
    {
        ?>
        <div class="apex-onboarding-wizard" style="
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px 30px;
            margin: 20px 0;
            border-radius: 8px;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
        ">
            <div style="display: flex; align-items: flex-start; gap: 20px; flex-wrap: wrap;">
                <div style="font-size: 48px;">🚀</div>
                <div style="flex: 1; min-width: 300px;">
                    <h2 style="margin: 0 0 10px; color: white; font-size: 22px;">
                        Welcome to Apex Optimize!
                    </h2>
                    <p style="margin: 0 0 20px; opacity: 0.9; font-size: 14px; line-height: 1.6;">
                        Let's get your site optimized in seconds. We recommend starting with our
                        <strong>safe defaults</strong> that work great with most WordPress sites.
                    </p>

                    <div style="background: rgba(255,255,255,0.15); padding: 15px; border-radius: 6px; margin-bottom: 20px;">
                        <h4 style="margin: 0 0 10px; color: white; font-size: 14px;">Recommended Settings:</h4>
                        <ul style="margin: 0; padding-left: 20px; font-size: 13px; opacity: 0.9;">
                            <li>✓ Minify HTML & CSS</li>
                            <li>✓ Defer JavaScript (jQuery excluded)</li>
                            <li>✓ Lazy load images</li>
                            <li>✓ Safe mode off (all visitors optimized)</li>
                        </ul>
                    </div>

                    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                        <button type="button" id="apex-onboard-apply" class="button" style="
                            background: white;
                            color: #667eea;
                            border: none;
                            font-weight: 600;
                            padding: 8px 20px;
                        ">
                            ✨ Apply Recommended Settings
                        </button>
                        <button type="button" id="apex-onboard-manual" class="button" style="
                            background: transparent;
                            color: white;
                            border: 2px solid rgba(255,255,255,0.5);
                            padding: 8px 20px;
                        ">
                            Configure Manually
                        </button>
                        <button type="button" id="apex-onboard-dismiss" style="
                            background: none;
                            border: none;
                            color: rgba(255,255,255,0.7);
                            cursor: pointer;
                            padding: 8px 15px;
                            font-size: 13px;
                        ">
                            Dismiss
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <script>
            jQuery(function ($) {
                var nonce = '<?php echo wp_create_nonce('apex_admin'); ?>';
                var $wizard = $('.apex-onboarding-wizard');

                $('#apex-onboard-apply').on('click', function () {
                    $(this).prop('disabled', true).text('Applying...');

                    $.post(ajaxurl, {
                        action: 'apex_complete_onboarding',
                        nonce: nonce,
                        apply_recommended: 1
                    }, function (response) {
                        if (response.success) {
                            $wizard.html('<div style="text-align: center; padding: 20px;"><h3 style="color: white; margin: 0;">✅ ' + response.data.message + '</h3><p style="color: rgba(255,255,255,0.8); margin: 10px 0 0;">Refreshing page...</p></div>');
                            setTimeout(function () { location.reload(); }, 1500);
                        }
                    });
                });

                $('#apex-onboard-manual').on('click', function () {
                    $.post(ajaxurl, {
                        action: 'apex_complete_onboarding',
                        nonce: nonce,
                        apply_recommended: 0
                    }, function (response) {
                        if (response.success) {
                            $wizard.slideUp();
                        }
                    });
                });

                $('#apex-onboard-dismiss').on('click', function () {
                    $.post(ajaxurl, {
                        action: 'apex_dismiss_onboarding',
                        nonce: nonce
                    }, function (response) {
                        $wizard.slideUp();
                    });
                });
            });
        </script>
        <?php
    }
}
