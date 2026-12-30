<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Http;

use Symfony\Component\HttpFoundation\Response;

/**
 * The answer for output that a task of CBX has sent already: an acknowledgement to a payment provider, an invoice
 * that is written while it is sent. Status, headers and body are out; nothing of Symfony may follow.
 *
 * Symfony's own Response sets the status line again although the headers are sent, and PHP warns ("Cannot modify
 * header information"). Where warnings are exceptions (debug), that ended the request before the work after the
 * answer was done. So this one sends nothing where the headers are out, and EventListener\SentAnswerListener keeps
 * the session's cookie from being written again.
 */
class SentResponse extends Response
{
    public function sendHeaders(?int $statusCode = null): static
    {
        return \headers_sent() ? $this : parent::sendHeaders($statusCode);
    }

    public function sendContent(): static
    {
        return $this;
    }
}
