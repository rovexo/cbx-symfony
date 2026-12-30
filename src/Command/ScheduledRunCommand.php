<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Command;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Runtime;
use Rovexo\CbxCore\Store\ScheduledJobs\JobRunner;
use Rovexo\CbxSymfony\Host\HostConfig;
use Rovexo\CbxSymfony\Start;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `cbx:scheduled:run` - does the work of CBX that is due: the daily licence check, asking payment providers again,
 * reminders, translations, clean-up. Every job has its own interval; this command only gives them the tick.
 *
 * Call it every minute, from cron:
 *
 *     * * * * * cd /path/to/application && php bin/console cbx:scheduled:run --quiet
 *
 * or let Symfony's Scheduler call it: the bundle's schedule `cbx` (Scheduler\CbxSchedule) starts this command once a
 * minute where a worker consumes `scheduler_cbx`.
 *
 * A run that is still going keeps the next one out (a lock file in CBX's work folder), so a long job never runs
 * twice at once on one server.
 */
#[AsCommand(name: 'cbx:scheduled:run', description: 'Does the scheduled work of CBX that is due; call it every minute')]
class ScheduledRunCommand extends Command
{
    /** What the runs are marked with in CBX's list of scheduled work */
    public const TRIGGER = 'symfony-scheduler';

    public function __construct(protected Start $start, protected HostConfig $config)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $lockFile = \rtrim($this->config->workDir, '/') . '/tmp/scheduled-run.lock';

        if (!\is_dir(\dirname($lockFile))) {
            \mkdir(\dirname($lockFile), 0775, true);
        }

        $lock = \fopen($lockFile, 'c');

        if ($lock === false || !\flock($lock, LOCK_EX | LOCK_NB)) {
            $output->writeln('Another run is still going: nothing done.', OutputInterface::VERBOSITY_VERBOSE);

            return Command::SUCCESS;
        }

        try {
            Runtime::applyUpdatesAtBoot(false);
            $this->start->cbx();

            $ran = Cbx::get(JobRunner::class)->runDue(static::TRIGGER);

            $output->writeln(($ran === []) ? 'Nothing was due.' : 'Ran: ' . \implode(', ', $ran));
        } finally {
            $this->start->endRequest();
            \flock($lock, LOCK_UN);
            \fclose($lock);
        }

        return Command::SUCCESS;
    }
}
