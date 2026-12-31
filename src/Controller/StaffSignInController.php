<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Controller;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\FactorUses;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\OpenResets;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\SignInHelp;
use Rovexo\CbxCore\Customer\AccountSecurity\HostFactors;
use Rovexo\CbxCore\Customer\AccountSecurity\PendingSignIns;
use Rovexo\CbxCore\Customer\AccountSecurity\SecondStep;
use Rovexo\CbxCore\Customer\BuyingCompanies\SuspendedAccounts;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Customer\SignIn\PasswordSignIns;
use Rovexo\CbxCore\Customer\SignIn\SignInCompletion;
use Rovexo\CbxCore\Framework\Console\CommandLine;
use Rovexo\CbxCore\Framework\Http\CollectedCookies;
use Rovexo\CbxCore\Framework\Http\Cookies;
use Rovexo\CbxCore\Framework\Platform\AccountSecurity;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\HostSettings;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Languages;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxCore\Framework\Session\Session;
use Rovexo\CbxCore\Framework\Texts\Text;
use Rovexo\CbxSymfony\Host\HostConfig;
use Rovexo\CbxSymfony\Http\ResponseBridge;
use Rovexo\CbxSymfony\Security\FormToken;
use Rovexo\CbxSymfony\Security\Passwords;
use Rovexo\CbxSymfony\Start;
use Rovexo\CbxSymfony\Support\Value;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * The staff's sign-in page of the back office, and the way out of it. A website system has such a page; a Symfony
 * application has none, so the bundle brings one.
 *
 * Everything is checked by CBX's own sign-in services, so the page behaves like the shop's sign-in: the limit on
 * tries, the lock after wrong passwords, the refusal of a suspended account (PasswordSignIns), the second step with
 * a code of the authenticator app, a backup code or a passkey (SecondStep), signing in with a passkey alone, and
 * asking for help when none of these is left (SignInHelp). The page is drawn by the server in each state; only the
 * passkey needs the browser's script (public/sign-in.js).
 *
 * Only somebody who works in the back office is signed in here: for everybody else the password is never looked
 * at, and the answer is the one for a wrong password, so that a password tells nobody who is staff. The question
 * for a passkey, asked with an address, has one form for every address (passkeyOptions()).
 *
 * It asks CBX's contracts (HostUsers, BackOfficeUsers) and so works with the bundle's accounts and with an
 * application's own classes behind them. An application that signs its staff in through a firewall of its own
 * does not need this page: whoever is signed in there (Accounts\CbxAccount) gets into the back office directly.
 *
 * The page is `@Cbx/staff_sign_in.html.twig` with one part per state in `@Cbx/sign_in/`; copy what you change to
 * templates/bundles/CbxBundle/.
 */
class StaffSignInController
{
    /** The ways of the second step this page can check, in the order it offers them */
    protected const WAYS = ['authenticator', 'passkey', 'backup_code'];

    public function __construct(
        protected Start $start,
        protected HostConfig $config,
        protected Environment $twig,
        protected UrlGeneratorInterface $addresses,
        protected FormToken $formToken,
        protected Passwords $passwords,
    ) {
    }

    /**
     * GET: the password's form, the second step where a sign-in waits for it, or, for somebody signed in with an
     * account that does not work here (a customer), who they are and the ways on. POST: the password.
     */
    public function signIn(Request $request): Response
    {
        $this->start->forRequest();

        if ($this->staff()->getBackOfficeUserId() > 0) {
            return $this->finish(new RedirectResponse($this->getReturnAddress($request)));
        }

        if (!$request->isMethod('POST')) {
            $pending = $this->pending()->get();

            if ($pending !== null) {
                return $this->getStepPage($request, $pending, (string) $request->query->get('way', ''));
            }

            $users = Cbx::get(HostUsers::class);
            $otherAccount = $users->isLoggedIn() ? (($users->getUserFullName() !== '') ? $users->getUserFullName() : $users->getUserName()) : '';

            return $this->getPage($request, ($otherAccount !== '') ? 'other' : 'password', ['cbx_other_account' => $otherAccount], ($otherAccount !== '') ? Response::HTTP_FORBIDDEN : Response::HTTP_OK);
        }

        $this->checkToken($request);
        $this->pending()->clear();

        $name = \trim((string) $request->request->get('username', ''));
        $password = (string) $request->request->get('password', '');
        // For a name that is no staff's no password is checked at all: a customer's right password says no more
        // than a wrong one, and signs nobody in
        $accountId = $this->getStaffAccountId($name);
        $before = Cbx::get(HostUsers::class)->getUserId();
        $outcome = ($accountId > 0 && $password !== '') ? Cbx::get(PasswordSignIns::class)->attempt($name, $password) : $this->refuse($password);

        if ($outcome === PasswordSignIns::OK || $this->hasSignedIn($accountId, $before)) {
            return $this->finish(new RedirectResponse($this->getReturnAddress($request)));
        }

        if ($outcome === PasswordSignIns::SECOND_STEP && ($pending = $this->pending()->get()) !== null) {
            return $this->getStepPage($request, $pending, '');
        }

        [$text, $status, $kind] = $this->getAnswer($outcome);

        return $this->getPage($request, 'password', ['cbx_problem' => ['text' => $text, 'kind' => $kind]], $status);
    }

    /**
     * The second step of the sign-in that waits: a code of the app, a backup code, or what the browser answered for
     * a passkey (fields way and code or response).
     */
    public function confirm(Request $request): Response
    {
        $this->start->forRequest();
        $this->checkToken($request);

        $way = (string) $request->request->get('way', 'authenticator');
        $pending = $this->pending()->get();
        $value = ($way === 'passkey') ? (string) $request->request->get('response', '') : \trim((string) $request->request->get('code', ''));
        $result = Cbx::get(SecondStep::class)->check($way, $value);

        if ($result === SecondStep::EXPIRED || $pending === null) {
            return $this->getPage($request, 'password', ['cbx_problem' => ['text' => (string) Text::_('LOGIN_SECOND_STEP_EXPIRED', 'Your sign-in took too long. Please sign in again.'), 'kind' => 'warning']], Response::HTTP_UNAUTHORIZED);
        }

        if ($result === SecondStep::LOCKED) {
            return $this->getPage($request, 'password', ['cbx_problem' => ['text' => (string) Text::_('LOGIN_SECOND_STEP_LOCKED', 'Too many wrong codes. Please sign in again in a few minutes.'), 'kind' => 'warning']], Response::HTTP_TOO_MANY_REQUESTS);
        }

        if ($result !== SecondStep::OK) {
            $text = ($way === 'passkey')
                ? Text::_('LOGIN_SECOND_STEP_PASSKEY_FAILED', 'The passkey was not accepted. Please try again or use a code.')
                : Text::_('LOGIN_SECOND_STEP_WRONG_CODE', 'That code is not right. Please check it and try again.');

            return $this->getStepPage($request, $pending, $way, (string) $text, Response::HTTP_UNAUTHORIZED);
        }

        $accountId = Value::int($pending['platformUserId']);
        $before = Cbx::get(HostUsers::class)->getUserId();

        if (!Cbx::get(SignInCompletion::class)->completePending(true) && !$this->hasSignedIn($accountId, $before)) {
            return $this->getPage($request, 'password', ['cbx_problem' => $this->getWrongAnswer()], Response::HTTP_UNAUTHORIZED);
        }

        return $this->finishSignIn($request, $accountId, ($way === 'passkey') ? $value : '');
    }

    /**
     * The passkey's question for the browser, as JSON {options}: for the second step of the sign-in that waits, or,
     * with a username, for signing in with the passkey alone. Every name gets a question, of one and the same form
     * (getNamedPasskeyOptions()); whether the answer is good is checked afterwards (passkey()). Asking counts
     * towards the limit of sign-ins from the visitor's address.
     */
    public function passkeyOptions(Request $request): Response
    {
        $this->start->forRequest();
        $this->checkToken($request);

        $session = Cbx::get(Session::class);
        $session->delete(PendingSignIns::PASSKEY_SESSION_KEY);

        $pending = $this->pending()->get();
        $name = \trim((string) $request->request->get('username', ''));

        if ($pending !== null && $name === '') {
            $options = $this->getPasskeyOptions(Value::int($pending['platformUserId']));

            return ($options !== '')
                ? $this->json(['options' => $options], Response::HTTP_OK)
                : $this->json(['message' => (string) Text::_('LOGIN_SECOND_STEP_EXPIRED', 'Your sign-in took too long. Please sign in again.')], Response::HTTP_UNAUTHORIZED);
        }

        $limit = \ConfigboxRateLimitHelper::hit('signin');

        if (empty($limit['allowed'])) {
            return $this->json(['message' => (string) Text::_('LOGIN_TOO_MANY_ATTEMPTS', 'Too many sign-in attempts. Please wait a few minutes and try again.')], Response::HTTP_TOO_MANY_REQUESTS);
        }

        if ($name === '') {
            return $this->json(['message' => (string) Text::_('LOGIN_PASSKEY_ENTER_EMAIL', 'Enter your e-mail address first, then choose to sign in with a passkey.')], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (!Cbx::get(HostFactors::class)->getSupport()['passkeys']) {
            return $this->json(['message' => (string) Text::_('LOGIN_PASSKEY_NOT_AVAILABLE', 'Signing in with a passkey is not available here.')], Response::HTTP_NOT_FOUND);
        }

        $accountId = $this->getStaffAccountId($name);
        $options = $this->getNamedPasskeyOptions($accountId, $name);

        $session->set(PendingSignIns::PASSKEY_SESSION_KEY, [
            'platformUserId' => (string) $accountId,
            'cbUserId' => 0,
            'name' => \hash('sha256', \mb_strtolower($name)),
            'expires' => \time() + PendingSignIns::SECONDS,
        ]);

        return $this->json(['options' => $options], Response::HTTP_OK);
    }

    /**
     * Signing in with a passkey alone: it counts as both steps (field response). It has to be a passkey of the
     * account whose name was given; every other answer of the browser gets the same refusal.
     */
    public function passkey(Request $request): Response
    {
        $this->start->forRequest();
        $this->checkToken($request);

        $session = Cbx::get(Session::class);
        $started = $session->get(PendingSignIns::PASSKEY_SESSION_KEY);
        $session->delete(PendingSignIns::PASSKEY_SESSION_KEY);

        if (!\is_array($started) || Value::int($started['expires'] ?? 0) < \time()) {
            return $this->getPage($request, 'password', ['cbx_problem' => ['text' => (string) Text::_('LOGIN_PASSKEY_EXPIRED', 'The passkey sign-in took too long. Please try again.'), 'kind' => 'warning']], Response::HTTP_UNAUTHORIZED);
        }

        $accountId = Value::int($started['platformUserId'] ?? 0);
        $response = (string) $request->request->get('response', '');
        $limit = \ConfigboxRateLimitHelper::hit('signin_second_step', ($accountId > 0) ? 'account:' . $accountId : 'name:' . Value::text($started['name'] ?? ''));

        if (empty($limit['allowed']) || $accountId === 0 || $this->staff()->isPlatformBackOfficeUser($accountId) !== true || !Cbx::get(HostFactors::class)->checkPasskey($accountId, $response)) {
            return $this->getPage($request, 'password', ['cbx_problem' => ['text' => (string) Text::_('LOGIN_PASSKEY_FAILED', 'The passkey was not accepted. Please try again or sign in with your password.'), 'kind' => 'error']], Response::HTTP_UNAUTHORIZED);
        }

        $suspended = Cbx::get(SuspendedAccounts::class);

        if ($suspended->isAccountSuspended($accountId)) {
            return $this->getPage($request, 'password', ['cbx_problem' => ['text' => $suspended->getMessage(), 'kind' => 'error']], Response::HTTP_FORBIDDEN);
        }

        $this->pending()->clear();
        $before = Cbx::get(HostUsers::class)->getUserId();
        $customerId = Cbx::get(Customers::class)->getIdByHostAccount($accountId) ?? 0;

        if (!Cbx::get(SignInCompletion::class)->complete($accountId, $customerId, false, true) && !$this->hasSignedIn($accountId, $before)) {
            return $this->getPage($request, 'password', ['cbx_problem' => $this->getWrongAnswer()], Response::HTTP_UNAUTHORIZED);
        }

        return $this->finishSignIn($request, $accountId, $response);
    }

    /**
     * "I have none of these any more", at the second step: what happened, and the request for help.
     */
    public function help(Request $request): Response
    {
        $this->start->forRequest();
        $pending = $this->pending()->get();

        if ($pending === null) {
            return $this->getPage($request, 'password', ['cbx_problem' => ['text' => (string) Text::_('LOGIN_SECOND_STEP_EXPIRED', 'Your sign-in took too long. Please sign in again.'), 'kind' => 'warning']], Response::HTTP_UNAUTHORIZED);
        }

        if (!$request->isMethod('POST')) {
            return $this->getPage($request, 'help', ['cbx_store_name' => Cbx::get(HostSettings::class)->getSiteName()], Response::HTTP_OK);
        }

        $this->checkToken($request);
        Cbx::get(SignInHelp::class)->ask(Value::int($pending['platformUserId']), (string) $request->request->get('what', '') === 'stolen');
        $this->pending()->clear();

        return $this->getPage($request, 'asked', [], Response::HTTP_OK);
    }

    /**
     * "Back to sign in" from the second step: the sign-in that waits is dropped.
     */
    public function cancel(Request $request): Response
    {
        $this->start->forRequest();
        $this->checkToken($request);
        $this->pending()->clear();
        Cbx::get(Session::class)->delete(PendingSignIns::PASSKEY_SESSION_KEY);

        return $this->finish(new RedirectResponse($this->addresses->generate('cbx_staff_sign_in')));
    }

    public function signOut(Request $request): Response
    {
        $this->checkToken($request);
        $this->start->forRequest();
        Cbx::get(HostUsers::class)->logout();

        return $this->finish(new RedirectResponse($this->addresses->generate('cbx_staff_sign_in')));
    }

    /**
     * Whether this request has signed the account in. CBX calls a sign-in complete once the session has a customer
     * record too, which it does not look for in the back office; staff work there without one.
     *
     * @param int $before The account that was signed in before; 0 for nobody
     */
    protected function hasSignedIn(int $accountId, int $before): bool
    {
        return $accountId > 0 && $before !== $accountId && Cbx::get(HostUsers::class)->getUserId() === $accountId;
    }

    /**
     * The token for a form that signs out, for the application's own templates.
     */
    public function getToken(Request $request): string
    {
        return $this->formToken->getValue();
    }

    /**
     * The question a passkey of the account answers; '' when it has none or the host keeps no passkeys.
     */
    protected function getPasskeyOptions(int $accountId): string
    {
        return Cbx::container()->has(AccountSecurity::class) ? Cbx::get(AccountSecurity::class)->getPasskeySignInOptions($accountId) : '';
    }

    /**
     * The question for signing in with a passkey alone. It has one form for every name: the account's passkeys and
     * its challenge where it has any, else a new challenge and ids that stay the same for the name
     * (getStandInPasskeyIds()).
     */
    protected function getNamedPasskeyOptions(int $accountId, string $name): string
    {
        $own = \json_decode($this->getPasskeyOptions($accountId), true);

        if (\is_array($own) && !empty($own['allowCredentials'])) {
            return (string) \json_encode($own);
        }

        return (string) \json_encode(\ConfigboxWebAuthn::getRequestOptions(\ConfigboxWebAuthn::newChallenge(), $this->getSiteHost(), $this->getStandInPasskeyIds($name)));
    }

    /**
     * Ids for the question to a name without a passkey, as the WebAuthn specification describes it ("Username
     * Enumeration"): made from the name with the application's secret, in numbers and lengths passkeys have.
     *
     * @return list<string> Bytes
     */
    protected function getStandInPasskeyIds(string $name): array
    {
        $make = fn (string $what): string => \hash_hmac('sha256', 'cbx-passkey-question:' . $what . \mb_strtolower(\trim($name)), $this->config->secret, true);
        $seed = $make('');
        $lengths = [16, 20, 32, 32, 48, 64];
        $ids = [];

        for ($number = 1; $number <= ((\ord($seed[0]) < 52) ? 2 : 1); $number++) {
            $length = $lengths[\ord($seed[$number]) % \count($lengths)];
            $ids[] = \substr($make($number . ':1:') . $make($number . ':2:'), 0, $length);
        }

        return $ids;
    }

    /**
     * The host name passkeys belong to.
     */
    protected function getSiteHost(): string
    {
        return \strtolower((string) \parse_url(Cbx::get(Urls::class)->getUrlBase(), PHP_URL_HOST));
    }

    /**
     * The account of a name when it works in the back office, else 0.
     */
    protected function getStaffAccountId(string $name): int
    {
        $accountId = ($name !== '') ? Cbx::get(HostUsers::class)->getUserIdByUsername($name) : 0;

        return ($accountId > 0 && $this->staff()->isPlatformBackOfficeUser($accountId) === true) ? $accountId : 0;
    }

    /**
     * The answer for a name that is nobody's who works in the back office. It counts towards the limit of sign-ins
     * from the visitor's address and takes as long as checking a password does, so that neither the answer nor
     * its time says which names are staff.
     */
    protected function refuse(string $password): string
    {
        $limit = \ConfigboxRateLimitHelper::hit('signin');
        $this->passwords->spendTime($password);

        return empty($limit['allowed']) ? PasswordSignIns::LIMITED : PasswordSignIns::FAILED;
    }

    /**
     * What the page says to a password that did not get through, in CBX's own words (the texts of the shop's
     * sign-in), the HTTP status and the kind of message (error | warning).
     *
     * @return array{string, int, string}
     */
    protected function getAnswer(string $outcome): array
    {
        return match ($outcome) {
            PasswordSignIns::LIMITED => [(string) Text::_('LOGIN_TOO_MANY_ATTEMPTS', 'Too many sign-in attempts. Please wait a few minutes and try again.'), Response::HTTP_TOO_MANY_REQUESTS, 'warning'],
            PasswordSignIns::LOCKED => [(string) \ConfigboxSignInLockout::getLockedMessage(), Response::HTTP_TOO_MANY_REQUESTS, 'warning'],
            PasswordSignIns::SUSPENDED => [Cbx::get(SuspendedAccounts::class)->getMessage(), Response::HTTP_FORBIDDEN, 'error'],
            default => [$this->getWrongAnswer()['text'], Response::HTTP_UNAUTHORIZED, 'error'],
        };
    }

    /**
     * @return array{text: string, kind: string}
     */
    protected function getWrongAnswer(): array
    {
        return ['text' => (string) Text::_('HOST_SIGNIN_WRONG', 'The e-mail address or the password is not right.'), 'kind' => 'error'];
    }

    /**
     * After the last check passed: the use of a passkey is noted, an open request for help is done with (unless the
     * device was stolen: this may be the thief), and the person goes where they wanted to.
     */
    protected function finishSignIn(Request $request, int $accountId, string $passkeyResponse): Response
    {
        if ($passkeyResponse !== '') {
            $answer = \json_decode((string) \base64_decode($passkeyResponse, true), true);

            if (\is_array($answer) && !empty($answer['rawId']) && \is_string($answer['rawId'])) {
                Cbx::get(FactorUses::class)->record($accountId, 'passkey:' . $answer['rawId']);
            }
        }

        Cbx::get(OpenResets::class)->finishUnlessStolen($accountId);

        return $this->finish(new RedirectResponse($this->getReturnAddress($request)));
    }

    /**
     * The second step's page for the sign-in that waits.
     *
     * @param array<array-key, mixed> $pending
     * @param string $way The way the person chose; '' or one the account has not: the account's first
     */
    protected function getStepPage(Request $request, array $pending, string $way, string $problem = '', int $status = Response::HTTP_OK): Response
    {
        $ways = \array_values(\array_intersect(static::WAYS, Cbx::get(SecondStep::class)->getMethods(Value::int($pending['platformUserId']))));

        if ($ways === []) {
            // Nothing this page can check (the factors were removed meanwhile): the password starts again
            $this->pending()->clear();

            return $this->getPage($request, 'password', ['cbx_problem' => ['text' => (string) Text::_('LOGIN_SECOND_STEP_EXPIRED', 'Your sign-in took too long. Please sign in again.'), 'kind' => 'warning']], Response::HTTP_UNAUTHORIZED);
        }

        return $this->getPage($request, 'step', [
            'cbx_way' => \in_array($way, $ways, true) ? $way : $ways[0],
            'cbx_ways' => $ways,
            'cbx_problem' => ['text' => $problem, 'kind' => 'error'],
        ], $status);
    }

    /**
     * @param string $state password | step | help | asked | other
     * @param array<string, mixed> $data
     */
    protected function getPage(Request $request, string $state, array $data, int $status): Response
    {

        $page = $this->twig->render('@Cbx/staff_sign_in.html.twig', $data + [
            'cbx_state' => $state,
            'cbx_layout' => $this->config->backOfficeLayout,
            'cbx_site_name' => $this->config->siteName,
            'cbx_language' => Cbx::get(Languages::class)->getLanguageTag(),
            'cbx_problem' => ['text' => '', 'kind' => 'error'],
            'cbx_username' => (string) $request->request->get('username', ''),
            'cbx_return' => $this->getReturnAddress($request),
            'cbx_token' => $this->getToken($request),
            'cbx_other_account' => '',
            'cbx_forgot_url' => $this->getForgotAddress(),
            'cbx_shop_url' => $this->addresses->generate('cbx_page'),
            'cbx_passkeys_url' => Cbx::get(Paths::class)->getUrlAssets() . '/javascript/passkeys.js',
            'cbx_way' => '',
            'cbx_ways' => [],
            'cbx_store_name' => '',
            'cbx_reset_command' => Cbx::get(CommandLine::class)->write('cbx:signin:reset'),
        ]);

        return $this->finish(new Response($page, $status, ['Cache-Control' => 'no-store']));
    }

    /**
     * @param array<string, string> $data
     */
    protected function json(array $data, int $status): Response
    {
        return $this->finish(new JsonResponse($data, $status, ['Cache-Control' => 'no-store']));
    }

    /**
     * Before an answer of this page goes out: CBX's cookies go onto it (its session's, for the sign-in that
     * waits), and CBX's session is stored, because the browser's next request may come before this one has ended.
     */
    protected function finish(Response $answer): Response
    {
        $cookies = Cbx::get(Cookies::class);

        if ($cookies instanceof CollectedCookies) {
            (new ResponseBridge())->addCookies($answer, $cookies->take());
        }

        $this->start->storeSession();

        return $answer;
    }

    /**
     * Where "Forgot your password?" leads: the application's own page where it has one (Urls), else the shop's
     * sign-in page, which sends the code for a new password.
     */
    protected function getForgotAddress(): string
    {
        $own = Cbx::get(Urls::class)->getPasswordResetLink();

        return ($own !== '') ? $own : $this->addresses->generate('cbx_page', ['view' => 'user', 'layout' => 'login']);
    }

    protected function checkToken(Request $request): void
    {
        if (!$this->formToken->isValidIn($request)) {
            throw new AccessDeniedHttpException();
        }
    }

    /**
     * Where to go after signing in: an address of the back office on this website, never one somebody else names.
     */
    protected function getReturnAddress(Request $request): string
    {
        $home = $this->addresses->generate('cbx_back_office');
        $return = (string) ($request->request->get('return') ?? $request->query->get('return', ''));
        $path = (string) \parse_url($return, PHP_URL_PATH);

        if ($return === '' || $return[0] !== '/' || \str_starts_with($return, '//') || \str_contains($return, '\\') || $path !== $home) {
            return $home;
        }

        return $return;
    }

    protected function staff(): BackOfficeUsers
    {
        return Cbx::get(BackOfficeUsers::class);
    }

    protected function pending(): PendingSignIns
    {
        return Cbx::get(PendingSignIns::class);
    }
}
