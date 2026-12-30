<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Rovexo\CbxCore\Framework\Platform\PhpErrorHandling;
use Rovexo\CbxSymfony\Log\CbxLog;

/**
 * CBX's error handler in the place of PHP's while CBX works, and what it catches told to the application's log.
 *
 * CBX writes a warning or a notice from its own files into its own log and lets nobody else see it; an error from
 * any other file it hands on to the handler that was there (Symfony's), which logs it as always. So the
 * application's log would never show a PHP error in CBX's code. This class writes those into the channel `cbx`
 * before CBX's handler has them. Deprecations stay in CBX's log alone: they are for whoever maintains the code.
 */
class SymfonyErrorHandling extends PhpErrorHandling
{
    public function __construct(protected HostConfig $config, protected CbxLog $log)
    {
    }

    public function setErrorHandler(callable $handler): ?callable
    {
        return parent::setErrorHandler(function (int $number, string $message, string $file = '', int $line = 0) use ($handler): bool {
            $this->tell($number, $message, $file, $line);

            return (bool) $handler($number, $message, $file, $line);
        });
    }

    protected function tell(int $number, string $message, string $file, int $line): void
    {
        // With a logger CBX's own lines about PHP's messages reach it already (SymfonyHostLog, channel php_error)
        if ($this->log->hasLogger()) {
            return;
        }

        // What the @ in front of a call or the server's settings silence is silent here too
        if ((\error_reporting() & $number) === 0 || !$this->isOfCbx($file)) {
            return;
        }

        $log = $this->log;
        $context = ['file' => $file, 'line' => $line, 'php_error' => $number];

        match (true) {
            \in_array($number, [\E_DEPRECATED, \E_USER_DEPRECATED], true) => null,
            \in_array($number, [\E_NOTICE, \E_USER_NOTICE], true) => $log->notice($message, $context),
            \in_array($number, [\E_WARNING, \E_USER_WARNING, \E_CORE_WARNING, \E_COMPILE_WARNING], true) => $log->warning($message, $context),
            default => $log->error($message, $context),
        };
    }

    /**
     * Whether a file is CBX's own: the files whose errors CBX keeps to itself. PHP names a file by its real path, the
     * configuration may name the folder through a link (vendor/rovexo/cbx-lib).
     */
    protected function isOfCbx(string $file): bool
    {
        $dir = \rtrim($this->config->componentDir, '/');

        foreach (\array_unique([$dir, (string) \realpath($dir)]) as $candidate) {
            if ($candidate !== '' && \str_starts_with($file, $candidate . '/')) {
                return true;
            }
        }

        return false;
    }
}
