<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Rovexo\CbxCore\Framework\Platform\Messages;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

/**
 * Messages for the person at the screen go into the flash messages of the application's session, under
 * `cbx-message`, `cbx-notice`, `cbx-warning` and `cbx-error`. The bundle's layout shows them; an application with a
 * layout of its own prints them where it prints its other flash messages.
 *
 * Without a session (a console command, a stateless firewall) a message is dropped.
 */
class SymfonyMessages implements Messages
{
    public const TYPES = ['message', 'notice', 'warning', 'error'];

    public function __construct(protected RequestStack $requestStack)
    {
    }

    public function sendSystemMessage(string $text, string $type = ''): void
    {
        $request = $this->requestStack->getMainRequest();

        if ($text === '' || $request === null || !$request->hasSession()) {
            return;
        }

        $session = $request->getSession();

        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('cbx-' . (\in_array($type, static::TYPES, true) ? $type : 'message'), $text);
        }
    }
}
