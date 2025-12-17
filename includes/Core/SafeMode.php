<?php

declare(strict_types=1);

namespace Apex\Optimize\Core;

/**
 * Safe Mode Handler
 * 
 * Automatically disables optimizations after detecting a fatal error.
 * Shows admin banner with option to re-enable.
 */
class SafeMode
{
    private const TRANSIENT_KEY = 'apex_safe_mode_active';
    private const TRANSIENT_EXPIRY = DAY_IN_SECONDS;

    /**
     * Initialize safe mode handler.
     */
    public function init(): void
    {
        // Register shutdown handler to detect fatals
        register_shutdown_function([$this, 'check_for_fatal']);

        // Admin notice if safe mode is active
        if (is_admin()) {
            add_action('admin_notices', [$this, 'render_safe_mode_notice']);
            add_action('wp_ajax_apex_disable_safe_mode', [$this, 'ajax_disable_safe_mode']);
        }
    }

    /**
     * Check if safe mode is currently active.
     */
    public function is_active(): bool
    {
        return (bool) get_transient(self::TRANSIENT_KEY);
    }

    /**
     * Enable safe mode (called on fatal detection).
     */
    public function enable(string $reason = ''): void
    {
        set_transient(self::TRANSIENT_KEY, [
            'enabled_at' => time(),
            'reason' => $reason,
        ], self::TRANSIENT_EXPIRY);
    }

    /**
     * Disable safe mode.
     */
    public function disable(): void
    {
        delete_transient(self::TRANSIENT_KEY);
    }

    /**
     * Check for fatal errors on shutdown.
     */
    public function check_for_fatal(): void
    {
        $error = error_get_last();

        if ($error === null) {
            return;
        }

        // Only trigger for fatal errors
        $fatal_types = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];
        if (!in_array($error['type'], $fatal_types, true)) {
            return;
        }

        // Only trigger if error is in our plugin
        if (strpos($error['file'], 'apex-optimize') === false) {
            return;
        }

        $this->enable(sprintf(
            '%s in %s on line %d',
            $error['message'],
            basename($error['file']),
            $error['line']
        ));
    }

    /**
     * Render admin notice when safe mode is active.
     */
    public function render_safe_mode_notice(): void
    {
        if (!$this->is_active()) {
            return;
        }

        if (!current_user_can('manage_options')) {
            return;
        }

        $data = get_transient(self::TRANSIENT_KEY);
        $reason = is_array($data) && isset($data['reason']) ? $data['reason'] : 'Unknown error';
        $enabled_at = is_array($data) && isset($data['enabled_at'])
            ? human_time_diff($data['enabled_at'], time()) . ' ago'
            : 'recently';

        ?>
        <div class="notice notice-error apex-safe-mode-notice" style="border-left-color: #dc3232; padding: 15px;">
            <h3 style="margin: 0 0 10px; color: #dc3232;">
                ⚠️ Apex Optimize - Safe Mode Active
            </h3>
            <p style="margin: 0 0 10px;">
                <strong>All optimizations have been automatically disabled</strong> due to a detected error.
            </p>
            <p style="margin: 0 0 10px; color: #666;">
                <strong>Reason:</strong> <?php echo esc_html($reason); ?><br>
                <strong>Triggered:</strong> <?php echo esc_html($enabled_at); ?>
            </p>
            <p style="margin: 0;">
                <button type="button" class="button button-primary" id="apex-disable-safe-mode">
                    Re-enable Optimizations
                </button>
                <span class="spinner" style="float: none; margin-left: 10px;"></span>
            </p>
        </div>
        <script>
            jQuery(function ($) {
                $('#apex-disable-safe-mode').on('click', function () {
                    var $btn = $(this);
                    var $spinner = $btn.siblings('.spinner');

                    $btn.prop('disabled', true);
                    $spinner.addClass('is-active');

                    $.post(ajaxurl, {
                        action: 'apex_disable_safe_mode',
                        nonce: '<?php echo wp_create_nonce('apex_safe_mode'); ?>'
                    }, function (response) {
                        if (response.success) {
                            $('.apex-safe-mode-notice').slideUp(function () {
                                $(this).remove();
                            });
                        } else {
                            alert('Failed to disable safe mode: ' + (response.data || 'Unknown error'));
                            $btn.prop('disabled', false);
                            $spinner.removeClass('is-active');
                        }
                    });
                });
            });
        </script>
        <?php
    }

    /**
     * AJAX handler to disable safe mode.
     */
    public function ajax_disable_safe_mode(): void
    {
        check_ajax_referer('apex_safe_mode', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }

        $this->disable();

        wp_send_json_success(['message' => 'Safe mode disabled']);
    }
}
