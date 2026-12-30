<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Rovexo\CbxCore\Framework\Logging\LogLine;
use Rovexo\CbxCore\Framework\Platform\HostLog;
use Rovexo\CbxSymfony\Log\CbxLog;

/**
 * Every line CBX logs goes to the application's logger as well, under the channel `cbx`: errors, warnings, payments,
 * a store's own channels. CBX's name for the channel, the identifier a visitor was told and where the line came
 * from are in the context.
 *
 * CBX's own log files are written as before unless `cbx.log_files` is false (a container without a disk that lasts).
 * Lines can hold names, e-mail and IP addresses: how long the application's log is kept is the application's matter.
 */
class SymfonyHostLog implements HostLog
{
    /**
     * Channels that are not handed on: PHP's messages from files that are not CBX's. Symfony logs those itself, and
     * they would be in the application's log twice.
     *
     * @var list<string>
     */
    public const NOT_HANDED_ON = ['php_platform_errors'];

    /** @var array<string, array<string, int>> Channel => PSR level => lines of this request, for whoever shows them (the profiler) */
    protected array $counts = [];

    public function __construct(protected CbxLog $log, protected HostConfig $config)
    {
    }

    /**
     * @return array<string, array<string, int>> Channel => PSR level => how many lines CBX logged since the last forget()
     */
    public function getCounts(): array
    {
        return $this->counts;
    }

    public function forget(): void
    {
        $this->counts = [];
    }

    public function keepLine(LogLine $line): bool
    {
        $this->counts[$line->level][$line->getPsrLevel()] = ($this->counts[$line->level][$line->getPsrLevel()] ?? 0) + 1;

        // Without a logger there is nowhere to keep it: the file has it
        if (!$this->log->hasLogger() || \in_array($line->level, static::NOT_HANDED_ON, true)) {
            return false;
        }

        $this->log->log($line->getPsrLevel(), $line->message, $this->getContext($line));

        return !$this->config->logFiles;
    }

    /**
     * @return array<string, mixed> What the application's log keeps beside the message
     */
    protected function getContext(LogLine $line): array
    {
        $context = [
            'channel' => $line->level,
            'identifier' => $line->identifier,
            'origin' => $line->origin,
            'file' => $line->file,
        ];

        if ($line->trace !== '') {
            $context['trace'] = $line->trace;
        }

        return $context;
    }
}
