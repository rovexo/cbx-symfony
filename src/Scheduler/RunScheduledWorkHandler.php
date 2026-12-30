<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Scheduler;

use Rovexo\CbxSymfony\Log\CbxLog;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Answers the tick (RunScheduledWork): starts `bin/console cbx:scheduled:run` as a process of its own and waits
 * for it.
 *
 * A process of its own, and not CBX inside the worker: a worker lives for hours, and CBX keeps the state of one
 * request in memory (it runs under php-fpm and on the console, not in long-running programs). So the Scheduler's
 * tick does exactly what the cron line does, with the same lock against two runs at once.
 */
class RunScheduledWorkHandler
{
    /** Seconds after which a run is given up; the longest jobs (translations, a large import) stay far below */
    protected const TIMEOUT = 3600.0;

    public function __construct(
        protected string $projectDir,
        protected string $environment,
        protected bool $debug,
        protected CbxLog $log,
    ) {
    }

    public function __invoke(RunScheduledWork $tick): void
    {
        $process = $this->makeProcess($this->getCommandLine());
        $code = $process->run();

        $said = \trim($process->getErrorOutput() . "\n" . $process->getOutput());

        if ($code === 0) {
            // The command's own words ("Nothing was due.", "Ran: ..."): nobody reads a worker's child otherwise
            $this->log->log('debug', "CBX's scheduled work: {said}", ['said' => $this->getLastLine($said)]);

            return;
        }

        $this->log->error("CBX's scheduled work ended with code {code}: {said}", ['code' => $code, 'said' => $said]);

        throw new \RuntimeException(\sprintf("CBX's scheduled work (cbx:scheduled:run) ended with code %d. %s", $code, $this->getLastLine($said)));
    }

    /**
     * @return list<string> The program and its arguments: PHP, the application's console, the command
     */
    protected function getCommandLine(): array
    {
        $line = [$this->getPhp(), \rtrim($this->projectDir, '/') . '/bin/console', 'cbx:scheduled:run', '--env=' . $this->environment];

        if (!$this->debug) {
            $line[] = '--no-debug';
        }

        return $line;
    }

    /**
     * @return string The PHP of the command line: the worker's own, which has what the console needs (ionCube)
     */
    protected function getPhp(): string
    {
        $php = (new PhpExecutableFinder())->find(false);

        return \is_string($php) ? $php : 'php';
    }

    /**
     * @param list<string> $line
     */
    protected function makeProcess(array $line): Process
    {
        return (new Process($line, $this->projectDir))->setTimeout(static::TIMEOUT);
    }

    protected function getLastLine(string $said): string
    {
        $lines = \array_values(\array_filter(\array_map(trim(...), \explode("\n", $said)), static fn (string $line): bool => $line !== ''));

        return ($lines === []) ? '' : $lines[\count($lines) - 1];
    }
}
