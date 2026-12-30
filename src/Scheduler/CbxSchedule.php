<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Scheduler;

use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * CBX's scheduled work in Symfony's Scheduler: the schedule `cbx` sends the tick (RunScheduledWork) every minute.
 * A worker of the application gives it:
 *
 *     php bin/console messenger:consume scheduler_cbx
 *
 * It is the same tick as the cron line with `cbx:scheduled:run`; use one of the two. Each job of CBX keeps its own
 * interval, so the tick's frequency says only how late a job can start.
 *
 * With Symfony's Lock in the application the schedule holds a lock, so that of several workers (several servers)
 * one sends the tick.
 */
class CbxSchedule implements ScheduleProviderInterface
{
    /** The schedule's name: the transport is `scheduler_cbx` */
    public const NAME = 'cbx';

    /** How often the tick is sent, in words PHP's DateInterval reads */
    protected const FREQUENCY = '1 minute';

    /** The lock's name in the application's lock store */
    protected const LOCK = 'cbx-scheduled-work';

    protected ?Schedule $schedule = null;

    public function __construct(protected ?LockFactory $locks = null)
    {
    }

    public function getSchedule(): Schedule
    {
        return $this->schedule ??= $this->makeSchedule();
    }

    protected function makeSchedule(): Schedule
    {
        $schedule = (new Schedule())->add(...$this->getMessages());

        if ($this->locks !== null) {
            $schedule->lock($this->locks->createLock(static::LOCK));
        }

        return $schedule;
    }

    /**
     * @return list<RecurringMessage> What the schedule sends; a class of the application's adds its own here
     */
    protected function getMessages(): array
    {
        return [RecurringMessage::every($this->getFrequency(), new RunScheduledWork())];
    }

    protected function getFrequency(): string
    {
        return static::FREQUENCY;
    }
}
