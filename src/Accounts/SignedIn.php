<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Accounts;

use Rovexo\CbxSymfony\Security\AccountToken;
use Rovexo\CbxSymfony\Host\SymfonyServices;
use Rovexo\CbxSymfony\Security\FormToken;
use Rovexo\CbxSymfony\Support\Value;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Who is signed in, in this request.
 *
 * In this order: the account the request works as (actAs(), nothing of it reaches the session); the user Symfony's
 * Security has, when its class says which account it is (CbxAccount); the account CBX's own sign-in form put into
 * the application's session.
 *
 * A session whose person signed in before the account was signed out everywhere (AccountStore::endSessions()) counts
 * as signed out. That reaches the bundle's own sign-in; a user of Security stays the application's.
 *
 * A visitor who is not signed in gets no session from here: the session is read only when the browser sent one.
 */
class SignedIn
{
    /** Where the signed-in account is kept in the application's session */
    public const SESSION_KEY = '_cbx_account_id';

    /** Where a session keeps the moment its person signed in (a Unix time), for "sign out everywhere" */
    public const SIGNED_IN_AT_KEY = '_cbx_signed_in_at';

    protected int $actingAs = 0;

    /**
     * @param SymfonyServices $symfony For Security's token storage, where the application has Security
     */
    public function __construct(protected RequestStack $requestStack, protected SymfonyServices $symfony, protected AccountStore $accounts)
    {
    }

    public function getAccountId(): int
    {
        if ($this->actingAs > 0) {
            return $this->actingAs;
        }

        $user = $this->getSecurityUser();

        if ($user instanceof CbxAccount) {
            return \max(0, $user->getCbxAccountId());
        }

        return $this->getSessionAccountId();
    }

    /**
     * Who signed in on the bundle's own pages in this session, whatever Security says; 0 for nobody, and for a
     * session whose sign-in is from before the account was signed out everywhere.
     */
    public function getSessionAccountId(): int
    {
        $session = $this->getSession(false);
        $accountId = ($session !== null) ? \max(0, Value::int($session->get(static::SESSION_KEY, 0))) : 0;

        // Signed out everywhere since this session's sign-in (AccountSecurity::endAllSessions())
        if ($session !== null && $accountId > 0 && $this->accounts->getSessionsEndedAt($accountId) > Value::float($session->get(static::SIGNED_IN_AT_KEY, 0))) {
            $session->remove(static::SESSION_KEY);
            $session->remove(static::SIGNED_IN_AT_KEY);

            return 0;
        }

        return $accountId;
    }

    /**
     * Signs an account in through the application's session. The session gets a new id, so that one a stranger
     * planted is worth nothing.
     *
     * @return bool False without a session (a console command, a stateless request)
     */
    public function signIn(int $accountId): bool
    {
        $session = $this->getSession(true);

        if ($session === null || $accountId <= 0) {
            return false;
        }

        $session->migrate(true);
        $session->set(static::SESSION_KEY, $accountId);
        // A little later than now, so that a sign-in right after "sign out everywhere" is not older than its moment
        $session->set(static::SIGNED_IN_AT_KEY, \round(\microtime(true), 4) + 0.001);

        return true;
    }

    /**
     * Keeps this request's own session signed in after the account was signed out everywhere
     * (AccountStore::endSessions()): the person who has just set a new password stays, every other device goes.
     * Nothing happens when this session is not the account's.
     */
    public function stayAfterSessionsEnded(int $accountId): void
    {
        $session = $this->getSession(false);

        if ($session !== null && $accountId > 0 && Value::int($session->get(static::SESSION_KEY, 0)) === $accountId) {
            $session->set(static::SIGNED_IN_AT_KEY, \round(\microtime(true), 4) + 0.001);
        }
    }

    /**
     * Signs out of what signIn() signed in to. A user of Symfony's Security is signed out by the application's own
     * logout; mayBeSignedOutHere() says which it is.
     */
    public function signOut(): bool
    {
        $session = $this->getSession(false);

        if ($session !== null && $session->has(static::SESSION_KEY)) {
            $session->remove(static::SESSION_KEY);
            $session->remove(static::SIGNED_IN_AT_KEY);
            $session->migrate(true);
        }

        return true;
    }

    /**
     * The token of the forms that sign staff in and out (Security\FormToken): Symfony's CSRF token `cbx`, or one
     * per session, made when it is first asked for.
     *
     * @return string '' without a session (a console command, a stateless request)
     */
    public function getFormToken(): string
    {
        $token = $this->symfony->has(FormToken::class) ? $this->symfony->get(FormToken::class) : null;

        return ($token instanceof FormToken) ? $token->getValue() : '';
    }

    public function actAs(int $accountId): void
    {
        $this->actingAs = \max(0, $accountId);
    }

    /**
     * @return object|null The user of Symfony's Security in this request
     */
    protected function getSecurityUser(): ?object
    {
        if (!$this->symfony->has('security.token_storage')) {
            return null;
        }

        $storage = $this->symfony->get('security.token_storage');
        $token = ($storage instanceof TokenStorageInterface) ? $storage->getToken() : null;

        // A token that only mirrors the bundle's own sign-in (Security\AccountAuthenticator) decides nothing: the
        // session's entry does, with its rule for "signed out everywhere"
        return ($token === null || $token instanceof AccountToken) ? null : $token->getUser();
    }

    /**
     * @param bool $start Whether to begin a session for a visitor who has none
     */
    protected function getSession(bool $start): ?SessionInterface
    {
        $request = $this->requestStack->getMainRequest();

        if ($request === null || !$request->hasSession()) {
            return null;
        }

        try {
            // Without a session of the browser there is nothing to read, and none is begun for that - unless this
            // request began one itself (a sign-in: what follows in the same request has to see who signed in)
            if (!$start && !$request->hasPreviousSession() && !$request->getSession()->isStarted()) {
                return null;
            }

            return $request->getSession();
        } catch (SessionNotFoundException) {
            return null;
        }
    }
}
