<?php

declare(strict_types=1);

namespace Apex\Optimize\Utils;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Trait Logger
 *
 * Provides logging capabilities with a standardized prefix.
 */
trait Logger
{
    /**
     * Log a message to debug.log if WP_DEBUG is enabled.
     *
     * @param string $message The message to log.
     * @param array<mixed> $context Optional context data.
     * @param string $level Log level (info, error, etc.) - currently unused but good for future.
     */
    protected function log(string $message, array $context = [], string $level = 'info'): void
    {
        if (!defined('WP_DEBUG') || !WP_DEBUG) {
            return;
        }

        $formatted_message = sprintf('[Apex] %s', $message);

        if (!empty($context)) {
            $formatted_message .= ' ' . json_encode($context);
        }

        error_log($formatted_message);
    }
}
