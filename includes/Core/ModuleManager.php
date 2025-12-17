<?php

declare(strict_types=1);

namespace Apex\Optimize\Core;

use Apex\Optimize\Interfaces\ModuleInterface;
use Apex\Optimize\Utils\Logger;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class ModuleManager
 *
 * Manages the registration and initialization of modules.
 */
class ModuleManager
{
    use Logger;

    /**
     * @var array<string, ModuleInterface>
     */
    private array $modules = [];

    /**
     * @var \Apex\Optimize\Engine\Core\RulesEngine
     */
    private \Apex\Optimize\Engine\Core\RulesEngine $rules_engine;

    public function __construct(\Apex\Optimize\Engine\Core\RulesEngine $rules_engine)
    {
        $this->rules_engine = $rules_engine;
    }

    /**
     * Initialize the module manager.
     */
    public function run(): void
    {
        $this->register_modules();
        $this->init_modules();
    }

    /**
     * Register core and external modules.
     */
    private function register_modules(): void
    {
        $modules = [
            // Core modules can be instantiated here if any exist yet
            // 'example' => new \Apex\Optimize\Modules\ExampleModule(),
            'html_minifier' => new \Apex\Optimize\Engine\Frontend\HtmlMinifier(),
            'css_optimizer' => new \Apex\Optimize\Engine\Frontend\CssOptimizer(),
            'js_optimizer' => new \Apex\Optimize\Engine\Frontend\JsOptimizer(),
            'image_optimizer' => new \Apex\Optimize\Engine\Media\ImageOptimizer(),
            'font_optimizer' => new \Apex\Optimize\Engine\Frontend\FontOptimizer(),
            'visual_debugger' => new \Apex\Optimize\Engine\Debug\VisualDebugger(),
        ];

        /**
         * Filter to register additional modules (e.g., from Pro version).
         *
         * @param array<string, ModuleInterface> $modules
         */
        $modules = apply_filters('apex_optimize_register_modules', $modules);

        foreach ($modules as $module_id => $module) {
            if ($module instanceof ModuleInterface) {
                $this->modules[$module_id] = $module;
            } else {
                $this->log('Invalid module rejected', ['id' => $module_id, 'class' => is_object($module) ? get_class($module) : gettype($module)], 'error');
            }
        }
    }

    /**
     * Initialize all registered modules.
     */
    private function init_modules(): void
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            file_put_contents(
                WP_CONTENT_DIR . '/apex_mm_debug.log',
                date('Y-m-d H:i:s') . " init_modules called. Module count: " . count($this->modules) . "\n",
                FILE_APPEND
            );
        }

        foreach ($this->modules as $module) {
            try {
                // Inject RulesEngine if module has setter
                if (method_exists($module, 'set_rules_engine')) {
                    $module->set_rules_engine($this->rules_engine);
                }

                if (defined('WP_DEBUG') && WP_DEBUG) {
                    file_put_contents(
                        WP_CONTENT_DIR . '/apex_mm_debug.log',
                        date('Y-m-d H:i:s') . " Running module: " . $module->get_id() . "\n",
                        FILE_APPEND
                    );
                }
                $module->run();
            } catch (\Throwable $e) {
                $this->log('Error running module', ['id' => $module->get_id(), 'error' => $e->getMessage()], 'error');
            }
        }
    }

    /**
     * Get a registered module by ID.
     *
     * @param string $id
     * @return ModuleInterface|null
     */
    public function get_module(string $id): ?ModuleInterface
    {
        return $this->modules[$id] ?? null;
    }
}
