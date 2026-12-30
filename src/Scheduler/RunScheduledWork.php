<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Scheduler;

/**
 * The tick of CBX's scheduled work as a message of Symfony's Messenger: "do what is due now". The schedule `cbx`
 * (CbxSchedule) sends one every minute; RunScheduledWorkHandler answers it.
 *
 * It carries nothing: which work is due is CBX's to say at the moment the tick is answered. A class of its own, so
 * that an application can route it (`framework.messenger.routing`) and see it by name in its worker's log.
 */
class RunScheduledWork
{
}
