<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Security;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxSymfony\Accounts\SignedIn;
use Rovexo\CbxSymfony\Start;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Makes a sign-in on the bundle's own pages (the staff's sign-in with second step and passkeys, the shop's customer
 * sign-in) a sign-in at a firewall of the application:
 *
 *     security:
 *         providers:
 *             cbx: { id: cbx.security.user_provider }
 *         firewalls:
 *             main:
 *                 provider: cbx
 *                 custom_authenticators: [cbx.security.account_authenticator]
 *
 * After that `app.user`, `is_granted('ROLE_CBX_STAFF')`, `access_control`, `#[IsGranted]`, the sign-in and sign-out
 * events and the profiler's Security panel know the person. The user is a Security\AccountUser.
 *
 * The bundle's entry in the session stays what decides: the token mirrors it. Signed out on the bundle's page, signed
 * out everywhere (Sign-in security), blocked or deleted: the token goes with the next request (onRequest()). A sign-out at the
 * firewall (`logout`) takes the bundle's entry away too.
 *
 * A visitor without a session costs nothing here. Somebody who is signed in costs one start of CBX per request of
 * the firewall, also on pages of the application that show nothing of CBX: where that matters, give the shop and
 * the back office a firewall of their own (`pattern`).
 */
class AccountAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        protected AccountUserProvider $accounts,
        protected TokenStorageInterface $tokens,
        protected Start $start,
    ) {
    }

    /** Where the session keeps whose sign-in the firewall's token mirrors; the firewall's name follows */
    public const MIRRORED_KEY = '_cbx_mirrored_account_';

    /** After the firewall (8), which has restored or made the token by then */
    public const REQUEST_PRIORITY = 7;

    public function supports(Request $request): ?bool
    {
        // No cookie, no sign-in: nothing is started for a visitor, not even the session
        if (!$request->hasPreviousSession() || !$request->hasSession()) {
            return false;
        }

        // The token itself is not asked here: a lazy firewall has not restored it yet. The session says whose
        // sign-in was mirrored last.
        $accountId = $this->getSignedInAccountId($request);

        return $accountId > 0 && $accountId !== $this->getMirroredAccountId($request);
    }

    /**
     * Takes the token away when the sign-in it mirrors is gone: signed out on the bundle's page, signed out
     * everywhere, the account blocked or deleted.
     */
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || !$request->hasPreviousSession() || !$request->hasSession()) {
            return;
        }

        $mirrored = $this->getMirroredAccountId($request);

        if ($mirrored <= 0 || $mirrored === $this->getSignedInAccountId($request)) {
            return;
        }

        $request->getSession()->remove(static::MIRRORED_KEY . $this->getFirewallName($request));

        // Signed in since by an authenticator of the application's own: that stands
        if ($this->tokens->getToken() instanceof AccountToken) {
            $this->tokens->setToken(null);
        }
    }

    public function authenticate(Request $request): Passport
    {
        $user = $this->accounts->loadUserByAccountId($this->getSignedInAccountId($request));

        return new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), static fn (): AccountUser => $user));
    }

    public function createToken(Passport $passport, string $firewallName): TokenInterface
    {
        return new AccountToken($passport->getUser(), $firewallName, $passport->getUser()->getRoles());
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        if ($token instanceof AccountToken && $request->hasSession()) {
            $request->getSession()->set(static::MIRRORED_KEY . $firewallName, $token->getAccountId());
        }

        // The request goes on to its page
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        // An account that is blocked or gone: the request goes on as a visitor's
        return null;
    }

    /**
     * A sign-out at the firewall ends the sign-in on the bundle's pages too, also where the firewall keeps the session
     * (`invalidate_session: false`). Otherwise the next request would sign the person in again.
     */
    public function onLogout(LogoutEvent $event): void
    {
        $request = $event->getRequest();

        $token = $event->getToken();

        if (!$token instanceof AccountToken || !$request->hasPreviousSession() || !$request->hasSession()) {
            return;
        }

        $session = $request->getSession();
        $session->remove(SignedIn::SESSION_KEY);
        $session->remove(SignedIn::SIGNED_IN_AT_KEY);
        $session->remove(static::MIRRORED_KEY . $token->getFirewallName());
    }

    /**
     * Whose sign-in this firewall's token mirrors, as the session noted it; 0 for nobody's.
     */
    protected function getMirroredAccountId(Request $request): int
    {
        $entry = $request->getSession()->get(static::MIRRORED_KEY . $this->getFirewallName($request), 0);

        return \is_numeric($entry) ? \max(0, (int) $entry) : 0;
    }

    /**
     * The name of the firewall this request belongs to, as Security noted it at the request.
     */
    protected function getFirewallName(Request $request): string
    {
        $context = $request->attributes->get('_firewall_context');

        return \is_string($context) ? \substr($context, (int) \strrpos($context, '.') + 1) : '';
    }

    /**
     * Who is signed in on the bundle's pages in this request's session; 0 for nobody. The session's own entry is
     * looked at first: CBX starts only for somebody who has one, to see whether the sign-in still counts.
     */
    protected function getSignedInAccountId(Request $request): int
    {
        $entry = $request->getSession()->get(SignedIn::SESSION_KEY, 0);

        if (!\is_numeric($entry) || (int) $entry <= 0) {
            return 0;
        }

        $this->start->forRequest();

        return Cbx::get(SignedIn::class)->getSessionAccountId();
    }
}
