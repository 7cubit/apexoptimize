<?php

declare(strict_types=1);

namespace Apex\Optimize\Admin;

/**
 * Import/Export Settings
 * 
 * Allows exporting and importing plugin settings as JSON.
 */
class ImportExport
{
    private const OPTION_NAME = 'apex_optimize_options';

    /**
     * Initialize import/export functionality.
     */
    public function init(): void
    {
        add_action('admin_post_apex_export_settings', [$this, 'handle_export']);
        add_action('admin_post_apex_import_settings', [$this, 'handle_import']);
    }

    /**
     * Handle settings export.
     */
    public function handle_export(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        check_admin_referer('apex_export_settings');

        $options = get_option(self::OPTION_NAME, []);

        $export_data = [
            'plugin' => 'apex-optimize',
            'version' => APEX_OPTIMIZE_VERSION,
            'exported_at' => current_time('mysql'),
            'site_url' => home_url(),
            'settings' => $options,
        ];

        $filename = 'apex-optimize-settings-' . date('Y-m-d') . '.json';

        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');

        echo json_encode($export_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Handle settings import.
     */
    public function handle_import(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        check_admin_referer('apex_import_settings');

        $redirect_url = admin_url('admin.php?page=apex-optimize');

        // Check for uploaded file
        if (!isset($_FILES['apex_import_file']) || $_FILES['apex_import_file']['error'] !== UPLOAD_ERR_OK) {
            set_transient('apex_import_error', 'No file uploaded or upload error.', 30);
            wp_safe_redirect($redirect_url);
            exit;
        }

        $file = $_FILES['apex_import_file'];

        // Only accept genuine uploads, capped at 1 MB (settings are tiny)
        if (!is_uploaded_file($file['tmp_name']) || (int) $file['size'] > MB_IN_BYTES) {
            set_transient('apex_import_error', 'Invalid upload.', 30);
            wp_safe_redirect($redirect_url);
            exit;
        }

        // Validate file type
        $file_info = wp_check_filetype($file['name']);
        if ($file_info['ext'] !== 'json') {
            set_transient('apex_import_error', 'Invalid file type. Please upload a JSON file.', 30);
            wp_safe_redirect($redirect_url);
            exit;
        }

        // Read and parse JSON
        $content = file_get_contents($file['tmp_name']);
        $data = is_string($content) ? json_decode($content, true) : null;

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            set_transient('apex_import_error', 'Invalid JSON: ' . json_last_error_msg(), 30);
            wp_safe_redirect($redirect_url);
            exit;
        }

        // Validate structure
        if (!$this->validate_import_data($data)) {
            set_transient('apex_import_error', 'Invalid settings file format.', 30);
            wp_safe_redirect($redirect_url);
            exit;
        }

        // Import settings
        $settings = $data['settings'];

        // Sanitize imported settings using the same logic as normal save
        $settings_instance = new Settings();
        $sanitized = $settings_instance->sanitize_settings($settings);

        update_option(self::OPTION_NAME, $sanitized);

        set_transient('apex_import_success', true, 30);
        wp_safe_redirect($redirect_url);
        exit;
    }

    /**
     * Validate import data structure.
     */
    private function validate_import_data(array $data): bool
    {
        // Must have required keys
        if (!isset($data['plugin']) || $data['plugin'] !== 'apex-optimize') {
            return false;
        }

        if (!isset($data['settings']) || !is_array($data['settings'])) {
            return false;
        }

        return true;
    }

    /**
     * Render import/export section in settings page.
     */
    public static function render_section(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        // Check for import results
        $import_error = get_transient('apex_import_error');
        $import_success = get_transient('apex_import_success');

        if ($import_error) {
            delete_transient('apex_import_error');
            echo '<div class="notice notice-error"><p><strong>Import failed:</strong> ' . esc_html($import_error) . '</p></div>';
        }

        if ($import_success) {
            delete_transient('apex_import_success');
            echo '<div class="notice notice-success"><p><strong>Settings imported successfully!</strong></p></div>';
        }
        ?>
        <div class="apex-import-export" style="background: #f9f9f9; padding: 15px; border-radius: 4px; margin-top: 20px;">
            <h3 style="margin-top: 0;">Import / Export Settings</h3>

            <div style="display: flex; gap: 30px; flex-wrap: wrap;">
                <!-- Export -->
                <div style="flex: 1; min-width: 250px;">
                    <h4 style="margin-bottom: 10px;">Export</h4>
                    <p style="color: #666; margin-bottom: 15px;">Download your current settings as a JSON file for backup or
                        migration.</p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="apex_export_settings">
                        <?php wp_nonce_field('apex_export_settings'); ?>
                        <button type="submit" class="button button-secondary">
                            📥 Export Settings
                        </button>
                    </form>
                </div>

                <!-- Import -->
                <div style="flex: 1; min-width: 250px;">
                    <h4 style="margin-bottom: 10px;">Import</h4>
                    <p style="color: #666; margin-bottom: 15px;">Upload a previously exported settings file to restore
                        configuration.</p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                        enctype="multipart/form-data">
                        <input type="hidden" name="action" value="apex_import_settings">
                        <?php wp_nonce_field('apex_import_settings'); ?>
                        <input type="file" name="apex_import_file" accept=".json" style="margin-bottom: 10px;">
                        <br>
                        <button type="submit" class="button button-secondary">
                            📤 Import Settings
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }
}
