<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Log;

use Psr\Log\LoggerInterface;

/**
 * What the bundle and the host's classes have to tell the application's log: the channel `cbx` of Monolog where
 * the application has it, PHP's own error log where it has no logger.
 *
 * CBX keeps its own log files (var/cbx/logs, Settings > Logs in the back office): what its code writes there
 * stays there. This is for what the application's people look for in their own log: a mail that did not go out,
 * a PHP warning in CBX's code, a page CBX refused.
 */
class CbxLog
{
    public function __construct(protected ?LoggerInterface $logger = null)
    {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = []): void
    {
        $this->write('error', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = []): void
    {
        $this->write('warning', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function notice(string $message, array $context = []): void
    {
        $this->write('notice', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function info(string $message, array $context = []): void
    {
        $this->write('info', $message, $context);
    }

    /**
     * A line at any of PSR-3's levels (debug, info, notice, warning, error, critical, alert, emergency).
     *
     * @param array<string, mixed> $context
     */
    public function log(string $level, string $message, array $context = []): void
    {
        $this->write($level, $message, $context);
    }

    /**
     * @return bool Whether the application has a logger; without one only errors and warnings are kept, in PHP's own log
     */
    public function hasLogger(): bool
    {
        return $this->logger !== null;
    }

    /**
     * @param array<string, mixed> $context
     */
    protected function write(string $level, string $message, array $context): void
    {
        if ($this->logger !== null) {
            $this->logger->log($level, $message, $context);

            return;
        }

        // Without a logger only what somebody has to act on
        if (\in_array($level, ['emergency', 'alert', 'critical', 'error', 'warning'], true)) {
            \error_log('CBX ' . $level . ': ' . $message);
        }
    }
}
