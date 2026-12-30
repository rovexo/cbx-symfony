<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Event;

use Symfony\Contracts\EventDispatcher\Event;

/**
 * An event of CBX, as a listener of the application gets it. It is dispatched under `cbx.<name>`, with the name
 * from CBX's list of events: `cbx.onConfigBoxAddToCart`. CBX's own observers, the store's included, have run
 * before: the arguments are what they made of them.
 *
 *     #[AsEventListener(event: 'cbx.onConfigBoxSetStatus')]
 *     public function onStatus(CbxEvent $event): void
 *     {
 *         [$orderId, $status] = $event->getArguments();
 *     }
 *
 * An event that hands something over to be changed takes the change with setArgument(); an event that asks for an
 * answer takes it with setAnswer(), and the last listener to answer has the final word.
 */
class CbxEvent extends Event
{
    protected mixed $answer = null;

    protected bool $answered = false;

    /**
     * @param string                  $name      The event's name in CBX: onConfigBoxAddToCart
     * @param array<array-key, mixed> $arguments What an observer of CBX gets, in the same order
     */
    public function __construct(protected string $name, protected array $arguments)
    {
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getArguments(): array
    {
        return $this->arguments;
    }

    public function getArgument(int|string $key): mixed
    {
        return $this->arguments[$key] ?? null;
    }

    /**
     * Changes an argument for CBX, where the event hands it over to be changed (CBX's list of events says which).
     * For another argument the change stays with this event's later listeners.
     */
    public function setArgument(int|string $key, mixed $value): void
    {
        // Written to the entry itself: an entry that CBX gave as a reference carries the value back
        $this->arguments[$key] = $value;
    }

    /**
     * The answer to an event that asks for one (a price, a list, yes or no). It takes the place of the observers'.
     */
    public function setAnswer(mixed $answer): void
    {
        $this->answer = $answer;
        $this->answered = true;
    }

    public function hasAnswer(): bool
    {
        return $this->answered;
    }

    public function getAnswer(): mixed
    {
        return $this->answer;
    }
}
