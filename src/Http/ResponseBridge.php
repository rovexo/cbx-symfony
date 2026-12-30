<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Http;

use Rovexo\CbxCore\Framework\Http\CapturedResponse;
use Rovexo\CbxCore\Framework\Http\Cookie;
use Rovexo\CbxCore\Framework\Http\FileResponse;
use Rovexo\CbxCore\Framework\Http\RedirectResponse;
use Rovexo\CbxCore\Framework\Http\Response;
use Symfony\Component\HttpFoundation;

/**
 * Turns a response of CBX into one of Symfony's HttpFoundation. Like RequestBridge it needs nothing else of a
 * framework.
 *
 * | CBX | HttpFoundation |
 * |---|---|
 * | a file with a path | BinaryFileResponse: ranges and X-Sendfile/X-Accel-Redirect work; a temporary file is deleted after sending |
 * | a file that is written while it is sent | StreamedResponse |
 * | a redirect | RedirectResponse (its message is the host's to keep for the next page) |
 * | output that a task has sent already | SentResponse: nothing may follow, not even the status line again |
 * | everything else | Response with the body as it is |
 *
 * Every kind keeps its status and headers, with what CBX says about caches (Response::getHeadersToSend()), and
 * gets the cookies CBX set for this answer (CollectedCookies::take() of CBX).
 */
class ResponseBridge
{
    /**
     * @param list<Cookie> $cookies What CBX set for this answer
     */
    public function toHttpFoundation(Response $response, array $cookies = []): HttpFoundation\Response
    {
        return $this->addCookies($this->convert($response), $cookies);
    }

    /**
     * Puts the cookies CBX set onto an answer the application made itself (the staff's sign-in page).
     *
     * @param list<Cookie> $cookies
     */
    public function addCookies(HttpFoundation\Response $answer, array $cookies): HttpFoundation\Response
    {
        foreach ($cookies as $cookie) {
            $answer->headers->setCookie(HttpFoundation\Cookie::create(
                $cookie->name,
                $cookie->value,
                $cookie->expires,
                $cookie->path,
                ($cookie->domain !== '') ? $cookie->domain : null,
                $cookie->secure,
                $cookie->httpOnly,
                false,
                $this->getSameSite($cookie),
            ));
        }

        return $answer;
    }

    /**
     * @return 'lax'|'strict'|'none'|null CBX's Lax, Strict or None as Symfony's cookie takes it; null for ''
     */
    protected function getSameSite(Cookie $cookie): ?string
    {
        return match (\strtolower($cookie->sameSite)) {
            '' => null,
            'lax' => HttpFoundation\Cookie::SAMESITE_LAX,
            'strict' => HttpFoundation\Cookie::SAMESITE_STRICT,
            'none' => HttpFoundation\Cookie::SAMESITE_NONE,
            // What Symfony's cookie says to a word it does not know
            default => throw new \InvalidArgumentException('The "sameSite" parameter value is not valid.'),
        };
    }

    protected function convert(Response $response): HttpFoundation\Response
    {
        // With the content type of its kind and what keeps a private answer out of caches: getHeaders() has only
        // what the task gave
        $headers = $response->getHeadersToSend();
        $status = $response->getStatus();

        if ($response instanceof CapturedResponse && $response->wasStreamed()) {
            return new SentResponse('', $status);
        }

        if ($response instanceof RedirectResponse) {
            return new HttpFoundation\RedirectResponse($response->getUrl(), $status, $headers);
        }

        if ($response instanceof FileResponse && $response->getPath() !== null) {
            // Content-Length is the file's own: a range answers with less
            unset($headers['Content-Length']);

            return (new HttpFoundation\BinaryFileResponse($response->getPath(), $status, $headers, false))->deleteFileAfterSend($response->isTemporary());
        }

        if ($response instanceof FileResponse && $response->getStream() !== null) {
            return new HttpFoundation\StreamedResponse($response->getStream(), $status, $headers);
        }

        return new HttpFoundation\Response($response->getBody(), $status, $headers);
    }
}
