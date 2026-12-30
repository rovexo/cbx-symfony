<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\EventListener;

use Rovexo\CbxSymfony\Start;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Contracts\Service\ResetInterface;

/**
 * After the response has gone to the visitor: CBX does what it left for then, and forgets the request. Also when
 * the application's services are set back between two requests of one process.
 */
class RequestEndListener implements ResetInterface
{
    public function __construct(protected Start $start)
    {
    }

    public function onTerminate(TerminateEvent $event): void
    {
        $this->start->endRequest();
    }

    public function reset(): void
    {
        $this->start->endRequest();
    }
}
