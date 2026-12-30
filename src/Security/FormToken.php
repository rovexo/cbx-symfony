<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Security;

use Rovexo\CbxSymfony\Support\Value;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The token against forged requests of the bundle's own forms (the staff's sign-in, their sign-in security, the
 * sign-out) and the one CBX's forms carry for the application (Host\SymfonyCsrf).
 *
 * With Symfony's CSRF protection in the application (`framework.csrf_protection`, symfony/security-csrf) it is a
 * token of Symfony's token manager with the id `cbx`: made, kept and checked there, and cleared with the other
 * tokens when somebody signs in or out at a firewall. Without it, it is a random value in the session.
 *
 * CBX's own guard (Rovexo\CbxCore\Framework\Security\RequestGuard) stays what every task of CBX is held to; this
 * token is the bundle's, for its own pages.
 */
class FormToken
{
    /** The token's id at Symfony's token manager: list it under `stateless_token_ids` to have it without a session */
    public const ID = 'cbx';

    /** The field of the bundle's own forms */
    public const FIELD = '_token';

    /** The field CBX's forms carry it in */
    public const FIELD_IN_CBX = '_csrf_token';

    /** Where the value is kept in the session without Symfony's token manager */
    protected const SESSION_KEY = '_cbx_staff_sign_in_token';

    public function __construct(protected RequestStack $requestStack, protected ?CsrfTokenManagerInterface $manager = null)
    {
    }

    /**
     * @return bool Whether the token is one of Symfony's token manager
     */
    public function isSymfonys(): bool
    {
        return $this->manager !== null;
    }

    /**
     * @return string The token for a form of this session, which begins with it; '' without a request (the console)
     */
    public function getValue(): string
    {
        $request = $this->requestStack->getMainRequest();

        if ($request === null || !$request->hasSession()) {
            return '';
        }

        if ($this->manager !== null) {
            try {
                return $this->manager->getToken(static::ID)->getValue();
            } catch (SessionNotFoundException) {
                return '';
            }
        }

        $session = $request->getSession();

        if (!$session->has(static::SESSION_KEY)) {
            $session->set(static::SESSION_KEY, \bin2hex(\random_bytes(20)));
        }

        return Value::text($session->get(static::SESSION_KEY));
    }

    /**
     * @return string The token where the visitor has a session already; '' otherwise: a page that only shows
     *                something begins no session for a token nobody may need
     */
    public function getValueOfOpenSession(): string
    {
        $request = $this->requestStack->getMainRequest();

        if ($request === null || !$request->hasSession() || (!$request->hasPreviousSession() && !$request->getSession()->isStarted())) {
            return '';
        }

        return $this->getValue();
    }

    /**
     * @return bool Whether this is the session's token
     */
    public function isValid(#[\SensitiveParameter] string $sent): bool
    {
        $request = $this->requestStack->getMainRequest();

        if ($sent === '' || $request === null || !$request->hasSession()) {
            return false;
        }

        if ($this->manager !== null) {
            try {
                return $this->manager->isTokenValid(new CsrfToken(static::ID, $sent));
            } catch (SessionNotFoundException) {
                return false;
            }
        }

        $known = $request->hasPreviousSession() ? Value::text($request->getSession()->get(static::SESSION_KEY, '')) : '';

        return $known !== '' && \hash_equals($known, $sent);
    }

    /**
     * @return bool Whether the request's form carries the session's token in that field
     */
    public function isValidIn(Request $request, string $field = self::FIELD): bool
    {
        return $this->isValid($this->getSent($request, $field));
    }

    /**
     * @return bool Whether a request to CBX carries the application's token and it is wrong. A request without
     *              the field is CBX's to judge (its own guard); one with a wrong value is refused here.
     */
    public function refuses(Request $request): bool
    {
        if ($this->manager === null || $request->isMethodSafe() || !$request->request->has(static::FIELD_IN_CBX)) {
            return false;
        }

        return !$this->isValid($this->getSent($request, static::FIELD_IN_CBX));
    }

    protected function getSent(Request $request, string $field): string
    {
        $sent = $request->request->all()[$field] ?? '';

        return \is_string($sent) ? $sent : '';
    }
}
