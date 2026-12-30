<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\EventListener;

use Rovexo\CbxSymfony\Http\SentResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * For an answer a task of CBX has sent itself (Http\SentResponse): stores the session before Symfony's session
 * listener looks at it. That listener stores an open session and then writes the session's cookie anew, which PHP
 * refuses with a warning once the headers are out. A stored session is closed, and the listener leaves it alone.
 *
 * Registered just before Symfony's listener (priority -1000), so that every other listener still finds the session
 * open.
 */
class SentAnswerListener
{
    public const PRIORITY = -999;

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || !$event->getResponse() instanceof SentResponse) {
            return;
        }

        $request = $event->getRequest();

        if ($request->hasSession(true) && $request->getSession()->isStarted()) {
            $request->getSession()->save();
        }
    }
}
