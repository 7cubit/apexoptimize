<?php

declare(strict_types=1);

namespace Apex\Optimize\Engine\Core;

/**
 * Handle-Based Exclusions
 * 
 * Hooks into WordPress script/style loader tags to mark excluded handles,
 * enabling accurate handle-based filtering in optimizers.
 */
class HandleExclusion
{
    /**
     * @var array<string>
     */
    private array $excluded_js_handles = [];

    /**
     * @var array<string>
     */
    private array $excluded_css_handles = [];

    /**
     * Initialize handle exclusion system.
     */
    public function init(): void
    {
        $this->load_exclusions();

        // Hook into script and style loader tags
        add_filter('script_loader_tag', [$this, 'mark_excluded_script'], 10, 3);
        add_filter('style_loader_tag', [$this, 'mark_excluded_style'], 10, 4);
    }

    /**
     * Load exclusions from settings.
     */
    private function load_exclusions(): void
    {
        $options = get_option('apex_optimize_options', []);

        // Parse JS handles
        $js_handles = $options['excluded_js_handles'] ?? '';
        if (!empty($js_handles)) {
            $this->excluded_js_handles = array_map('trim', explode("\n", $js_handles));
            $this->excluded_js_handles = array_filter($this->excluded_js_handles);
        }

        // Parse CSS handles
        $css_handles = $options['excluded_css_handles'] ?? '';
        if (!empty($css_handles)) {
            $this->excluded_css_handles = array_map('trim', explode("\n", $css_handles));
            $this->excluded_css_handles = array_filter($this->excluded_css_handles);
        }

        // Add jQuery to exclusions if option is set
        $exclude_jquery = $options['exclude_jquery'] ?? true;
        if ($exclude_jquery) {
            $this->excluded_js_handles = array_merge($this->excluded_js_handles, [
                'jquery',
                'jquery-core',
                'jquery-migrate',
            ]);
        }
    }

    /**
     * Mark excluded scripts with data attribute.
     *
     * @param string $tag    The script tag HTML.
     * @param string $handle The script handle.
     * @param string $src    The script source URL.
     * @return string Modified script tag.
     */
    public function mark_excluded_script(string $tag, string $handle, string $src): string
    {
        if ($this->is_excluded_js_handle($handle)) {
            // Add data attribute to mark as excluded
            $tag = str_replace('<script ', '<script data-apex-exclude="1" ', $tag);
        }

        return $tag;
    }

    /**
     * Mark excluded styles with data attribute.
     *
     * @param string $tag    The style link tag HTML.
     * @param string $handle The style handle.
     * @param string $href   The style source URL.
     * @param string $media  The style media attribute.
     * @return string Modified style tag.
     */
    public function mark_excluded_style(string $tag, string $handle, string $href, string $media): string
    {
        if ($this->is_excluded_css_handle($handle)) {
            // Add data attribute to mark as excluded
            $tag = str_replace('<link ', '<link data-apex-exclude="1" ', $tag);
        }

        return $tag;
    }

    /**
     * Check if JS handle is excluded.
     */
    public function is_excluded_js_handle(string $handle): bool
    {
        return in_array($handle, $this->excluded_js_handles, true);
    }

    /**
     * Check if CSS handle is excluded.
     */
    public function is_excluded_css_handle(string $handle): bool
    {
        return in_array($handle, $this->excluded_css_handles, true);
    }

    /**
     * Get list of excluded JS handles.
     * 
     * @return array<string>
     */
    public function get_excluded_js_handles(): array
    {
        return $this->excluded_js_handles;
    }

    /**
     * Get list of excluded CSS handles.
     * 
     * @return array<string>
     */
    public function get_excluded_css_handles(): array
    {
        return $this->excluded_css_handles;
    }
}
