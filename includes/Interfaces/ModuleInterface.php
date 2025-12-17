<?php

declare(strict_types=1);

namespace Apex\Optimize\Interfaces;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Interface ModuleInterface
 *
 * Defines the contract for all Apex Optimize modules.
 */
interface ModuleInterface
{
    /**
     * Get the unique ID of the module.
     *
     * @return string
     */
    public function get_id(): string;

    /**
     * Run the module's logic (hooks, initialization).
     *
     * @return void
     */
    public function run(): void;

    /**
     * Get the settings associated with this module.
     *
     * @return array<string, mixed>
     */
    public function get_settings(): array;
}
