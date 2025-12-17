<?php

declare(strict_types=1);

namespace Apex\Optimize\Core;

use Apex\Optimize\Admin\Settings;
use Apex\Optimize\Utils\FileCache;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Plugin
 *
 * The main plugin class, implementing the Singleton pattern.
 */
class Plugin
{
    /**
     * @var Plugin|null
     */
    private static ?Plugin $instance = null;

    /**
     * @var ModuleManager
     */
    private ModuleManager $module_manager;

    /**
     * @var Settings
     */
    private Settings $settings;

    /**
     * @var FileCache
     */
    private FileCache $file_cache;

    /**
     * @var Ajax
     */
    private Ajax $ajax;

    /**
     * @var \Apex\Optimize\Engine\Core\RulesEngine
     */
    private \Apex\Optimize\Engine\Core\RulesEngine $rules_engine;

    /**
     * @var SafeMode
     */
    private SafeMode $safe_mode;

    /**
     * @var \Apex\Optimize\Admin\Diagnostics
     */
    private \Apex\Optimize\Admin\Diagnostics $diagnostics;

    /**
     * @var \Apex\Optimize\Admin\CacheHealth
     */
    private \Apex\Optimize\Admin\CacheHealth $cache_health;

    /**
     * @var \Apex\Optimize\Admin\ImportExport
     */
    private \Apex\Optimize\Admin\ImportExport $import_export;

    /**
     * @var \Apex\Optimize\Admin\Presets
     */
    private \Apex\Optimize\Admin\Presets $presets;

    /**
     * @var \Apex\Optimize\Admin\Onboarding
     */
    private \Apex\Optimize\Admin\Onboarding $onboarding;

    /**
     * Private constructor to prevent direct instantiation.
     */
    private function __construct()
    {
        // Initialize Core Components
        $this->settings = new Settings();
        $this->file_cache = new FileCache();
        $this->ajax = new Ajax($this->file_cache);
        $this->rules_engine = new \Apex\Optimize\Engine\Core\RulesEngine($this->file_cache);
        $this->module_manager = new ModuleManager($this->rules_engine);
        $this->safe_mode = new SafeMode();
        $this->diagnostics = new \Apex\Optimize\Admin\Diagnostics();
        $this->cache_health = new \Apex\Optimize\Admin\CacheHealth();
        $this->import_export = new \Apex\Optimize\Admin\ImportExport();
        $this->presets = new \Apex\Optimize\Admin\Presets();
        $this->onboarding = new \Apex\Optimize\Admin\Onboarding();

        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('apex', \Apex\Optimize\CLI\Commands::class);
        }
    }

    /**
     * Get the singleton instance.
     *
     * @return Plugin
     */
    public static function get_instance(): Plugin
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Run the plugin.
     */
    public function run(): void
    {
        // Initialize safe mode handler (always runs for fatal detection)
        $this->safe_mode->init();

        // Initialize admin components
        $this->settings->run();
        $this->diagnostics->init();
        $this->cache_health->init();
        $this->import_export->init();
        $this->presets->init();
        $this->onboarding->init();

        // Skip optimizations if safe mode is active
        if ($this->safe_mode->is_active()) {
            return;
        }

        // Run optimizations
        $this->module_manager->run();
    }

    /**
     * Get the CacheHealth instance.
     *
     * @return \Apex\Optimize\Admin\CacheHealth
     */
    public function get_cache_health(): \Apex\Optimize\Admin\CacheHealth
    {
        return $this->cache_health;
    }

    /**
     * Get the SafeMode instance.
     *
     * @return SafeMode
     */
    public function get_safe_mode(): SafeMode
    {
        return $this->safe_mode;
    }

    /**
     * Get the Module Manager instance.
     *
     * @return ModuleManager
     */
    public function get_module_manager(): ModuleManager
    {
        return $this->module_manager;
    }

    /**
     * Get the Settings instance.
     *
     * @return Settings
     */
    public function get_settings(): Settings
    {
        return $this->settings;
    }

    /**
     * Get the File Cache instance.
     *
     * @return FileCache
     */
    public function get_file_cache(): FileCache
    {
        return $this->file_cache;
    }

    /**
     * Get the Rules Engine instance.
     *
     * @return \Apex\Optimize\Engine\Core\RulesEngine
     */
    public function get_rules_engine(): \Apex\Optimize\Engine\Core\RulesEngine
    {
        return $this->rules_engine;
    }
}
