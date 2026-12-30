<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Rovexo\CbxCore\Framework\Platform\HostEvents;
use Rovexo\CbxSymfony\Event\CbxEvent;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Every event of CBX goes to Symfony's event dispatcher as well, after CBX's own observers: a listener of the
 * application needs no observer file in the customization folder.
 *
 * CBX fires many events in a request. Where nobody listens to one, this costs a look into the dispatcher's list.
 */
class SymfonyHostEvents implements HostEvents
{
    /** In front of every event's name: cbx.onConfigBoxAddToCart */
    public const PREFIX = 'cbx.';

    /** @var list<string> The events of this request, for whoever shows them (the profiler) */
    protected array $fired = [];

    /** @var array<string, int> Event => how often listeners of the application were given it */
    protected array $heard = [];

    public function __construct(protected SymfonyServices $symfony)
    {
    }

    public function handleEvent(string $event, array $arguments): mixed
    {
        $this->fired[] = $event;
        $dispatcher = $this->getDispatcher();
        $name = static::PREFIX . $event;

        if ($dispatcher === null || !$dispatcher->hasListeners($name)) {
            return null;
        }

        $this->heard[$event] = ($this->heard[$event] ?? 0) + 1;
        $carried = $this->makeEvent($event, $arguments);
        $dispatcher->dispatch($carried, $name);

        return $carried->hasAnswer() ? $carried->getAnswer() : null;
    }

    /**
     * @return list<string> The names of the events CBX fired since the last forget(), in their order
     */
    public function getFired(): array
    {
        return $this->fired;
    }

    /**
     * @return array<string, int> Event => how often listeners of the application were given it since the last forget()
     */
    public function getHeard(): array
    {
        return $this->heard;
    }

    public function forget(): void
    {
        $this->fired = [];
        $this->heard = [];
    }

    /**
     * @param array<array-key, mixed> $arguments
     */
    protected function makeEvent(string $event, array $arguments): CbxEvent
    {
        return new CbxEvent($event, $arguments);
    }

    protected function getDispatcher(): ?EventDispatcherInterface
    {
        $dispatcher = $this->symfony->has('event_dispatcher') ? $this->symfony->get('event_dispatcher') : null;

        return ($dispatcher instanceof EventDispatcherInterface) ? $dispatcher : null;
    }
}
