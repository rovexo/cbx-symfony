<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Controller;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\AccountKinds;
use Rovexo\CbxCore\Customer\AccountSecurity\FactorNames;
use Rovexo\CbxCore\Customer\AccountSecurity\FactorUses;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\OpenResets;
use Rovexo\CbxCore\Customer\AccountSecurity\HostFactors;
use Rovexo\CbxCore\Customer\AccountSecurity\SignInPolicies;
use Rovexo\CbxCore\Customer\AccountSecurity\SignInRequirement;
use Rovexo\CbxCore\Framework\Http\EndpointAddresses;
use Rovexo\CbxCore\Framework\Http\Response as CbxResponse;
use Rovexo\CbxCore\Framework\Http\ResponseDelivery;
use Rovexo\CbxCore\Framework\Logging\Log;
use Rovexo\CbxCore\Framework\Platform\AccountSecurity;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\Document;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Messages;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Rovexo\CbxCore\Framework\Texts\Text;
use Rovexo\CbxSymfony\Host\HostConfig;
use Rovexo\CbxSymfony\Host\SymfonyDelivery;
use Rovexo\CbxSymfony\Http\RequestBridge;
use Rovexo\CbxSymfony\Security\FormToken;
use Rovexo\CbxSymfony\Start;
use Rovexo\CbxSymfony\Support\Value;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Throwable;
use Twig\Environment;

/**
 * "Sign-in security" of the back office: the page where somebody who works there looks after their own sign-in.
 * Their password, an authenticator app, backup codes and passkeys.
 *
 * It is the staff's own page and stays in the back office: it works by the account that is signed in and needs no
 * customer record. (The shop's "Account security" is the customer's and works by the customer.) The factors are
 * kept where the sign-in asks for them: behind CBX's contract AccountSecurity, by the account's id. So what is set
 * up here is asked for by the staff's sign-in page (StaffSignInController) and by the shop's sign-in alike.
 *
 * The page is drawn by the server in each state; what is secret (the app's key, backup codes) is only in the
 * answer to the form that asked for it, never in the page as it is opened. Only adding a passkey needs the
 * browser's script (public/staff-security.js).
 *
 * The page is `@Cbx/staff_security.html.twig` with its parts in `@Cbx/security/`; copy what you change to
 * templates/bundles/CbxBundle/. An application that keeps its staff elsewhere and has such a page of its own
 * names it in a copy of `_frame_topbar.html.twig`.
 */
class StaffSecurityController extends CbxController
{
    /** What the page can be asked to do: the last part of the address, and the method that does it */
    public const ACTIONS = [
        'password' => 'changePassword',
        'app' => 'startApp',
        'app-confirm' => 'confirmApp',
        'backup-codes' => 'makeBackupCodes',
        'remove' => 'removeFactor',
        'passkey-options' => 'getPasskeyOptions',
        'passkey' => 'addPasskey',
        'passkey-rename' => 'renamePasskey',
    ];

    public function __construct(
        Start $start,
        RequestBridge $requests,
        EndpointAddresses $endpoints,
        UrlGeneratorInterface $addresses,
        protected HostConfig $config,
        protected Environment $twig,
        ?FormToken $formToken = null,
    ) {
        parent::__construct($start, $requests, $endpoints, $addresses, $formToken);
    }

    /**
     * GET: the page.
     */
    public function show(Request $request): Response
    {
        $accountId = $this->getStaffAccountId($request);

        if ($accountId === 0) {
            return new RedirectResponse($this->addresses->generate('cbx_staff_sign_in'));
        }

        return $this->getPage($request, $accountId);
    }

    /**
     * POST: one of ACTIONS. Every one wants somebody who works in the back office and the form's token.
     */
    public function act(Request $request, string $action): Response
    {
        $method = static::ACTIONS[$action] ?? null;

        if ($method === null) {
            throw new NotFoundHttpException();
        }

        $accountId = $this->getStaffAccountId($request);

        if ($accountId === 0) {
            return new RedirectResponse($this->addresses->generate('cbx_staff_sign_in'));
        }

        $this->checkToken($request);

        try {
            return $this->$method($request, $accountId);
        } finally {
            $this->start->storeSession();
        }
    }

    /**
     * Fields: current_password, new_password.
     */
    protected function changePassword(Request $request, int $accountId): Response
    {
        $users = Cbx::get(HostUsers::class);
        $new = (string) $request->request->get('new_password', '');

        if (!$this->isCurrentPassword($request, $accountId)) {
            return $this->askPasswordAgain($request, $accountId, 'password');
        }

        $problem = ($new === '') ? Text::_('Please enter a new password.') : \ConfigboxPasswordRules::getProblem($new, $this->getEmailOf($accountId));

        if ($problem !== '') {
            return $this->getPage($request, $accountId, ['cbx_problem' => ['at' => 'password', 'text' => $problem]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (!$users->changeUserPassword($accountId, $new)) {
            return $this->getPage($request, $accountId, ['cbx_problem' => ['at' => 'password', 'text' => $users->getError()]], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $this->note($accountId, 'changed their password');

        return $this->goBack(Text::_('ACCOUNT_SECURITY_PASSWORD_CHANGED', 'Your password is changed.'));
    }

    /**
     * Begins adding an authenticator app: the answer is the page with the key, as a QR code and as text.
     */
    protected function startApp(Request $request, int $accountId): Response
    {
        $security = $this->security();

        if ($security === null || !$this->getSupport()['secondFactor']) {
            return $this->goBack(Text::_('ACCOUNT_SECURITY_NOT_AVAILABLE', 'Account security settings are not available in this shop.'), 'error');
        }

        $setup = $security->startAuthenticatorSetup($accountId, $this->getEmailOf($accountId), $this->config->siteName);

        return $this->getPage($request, $accountId, ['cbx_setup' => $this->describeSetup((string) $setup['secret'], (string) $setup['uri'])]);
    }

    /**
     * Finishes adding the app. Fields: code, title, and what the set-up showed (setup_secret, setup_uri), so that
     * a wrong code shows the same QR code again. Only what the server kept at the start is checked.
     */
    protected function confirmApp(Request $request, int $accountId): Response
    {
        $security = $this->security();

        if ($security === null) {
            return $this->goBack(Text::_('ACCOUNT_SECURITY_NOT_AVAILABLE', 'Account security settings are not available in this shop.'), 'error');
        }

        $code = (string) \preg_replace('/\D/', '', (string) $request->request->get('code', ''));
        $title = \trim((string) $request->request->get('title', ''));
        $setup = $this->describeSetup((string) $request->request->get('setup_secret', ''), (string) $request->request->get('setup_uri', ''));
        $again = fn (string $text, int $status): Response => $this->getPage($request, $accountId, ['cbx_setup' => $setup, 'cbx_problem' => ['at' => 'app', 'text' => $text]], $status);

        if (\strlen($code) !== 6) {
            return $again(Text::_('ACCOUNT_SECURITY_APP_CODE_SIX_DIGITS', 'Please enter the six digits your app shows.'), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $limit = \ConfigboxRateLimitHelper::hit('signin_second_step', 'setup:' . $accountId);

        if (!$limit['allowed']) {
            return $again(Text::_('ACCOUNT_SECURITY_TOO_MANY_TRIES', 'Too many tries. Please wait a few minutes and start again.'), Response::HTTP_TOO_MANY_REQUESTS);
        }

        $result = $security->confirmAuthenticatorSetup($accountId, $code, ($title !== '') ? $title : Text::_('ACCOUNT_SECURITY_KIND_AUTHENTICATOR', 'Authenticator app'));

        if (empty($result['ok'])) {
            if (($result['message'] ?? '') === 'NO_SETUP') {
                return $this->getPage($request, $accountId, ['cbx_problem' => ['at' => 'app', 'text' => Text::_('ACCOUNT_SECURITY_APP_START_AGAIN', 'The set-up took too long. Please start again.')]], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            return $again(Text::_('ACCOUNT_SECURITY_APP_CODE_WRONG', 'That code is not right. Check that the time on your phone is correct and enter the code that is shown now.'), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->added($accountId, (string) $result['factorId'], 'added an authenticator app');

        return $this->getPage($request, $accountId, [
            'cbx_codes' => \array_values((array) ($result['backupCodes'] ?? [])),
            'cbx_done' => ['at' => 'app', 'text' => Text::_('ACCOUNT_SECURITY_APP_ADDED', 'Your authenticator app is set up. From now on you confirm each sign-in with a code from it.')],
        ]);
    }

    /**
     * New backup codes; the ones before stop working. The answer is the page with the codes, shown this once.
     * Field: current_password.
     */
    protected function makeBackupCodes(Request $request, int $accountId): Response
    {
        if (!$this->isCurrentPassword($request, $accountId)) {
            return $this->askPasswordAgain($request, $accountId, 'codes');
        }

        $security = $this->security();

        if ($security === null || !$this->isProtected($this->getFactors($accountId))) {
            return $this->getPage($request, $accountId, ['cbx_problem' => ['at' => 'codes', 'text' => Text::_('ACCOUNT_SECURITY_BACKUP_NEEDS_ONE', 'Backup codes come with an authenticator app or a passkey. Please set one up first.')]], Response::HTTP_CONFLICT);
        }

        $codes = \array_values($security->createBackupCodes($accountId));
        $this->note($accountId, 'made new backup codes');

        return $this->getPage($request, $accountId, ['cbx_codes' => $codes]);
    }

    /**
     * Removes an app or a passkey. Fields: factor_id, current_password.
     */
    protected function removeFactor(Request $request, int $accountId): Response
    {
        $security = $this->security();
        $factorId = (string) $request->request->get('factor_id', '');
        $target = null;
        $protecting = 0;

        foreach ($this->getFactors($accountId) as $factor) {
            $protecting += ($factor['kind'] !== 'backup_codes') ? 1 : 0;
            $target = ($factor['id'] === $factorId) ? $factor : $target;
        }

        if (!$this->isCurrentPassword($request, $accountId)) {
            return $this->askPasswordAgain($request, $accountId, (($target['kind'] ?? '') === 'passkey') ? 'passkeys' : 'app', ($target !== null) ? $factorId : '');
        }

        if ($security === null || $target === null || $target['kind'] === 'backup_codes') {
            return $this->goBack(Text::_('ACCOUNT_SECURITY_FACTOR_GONE', 'This was removed already. Please reload the page.'), 'error');
        }

        if ($protecting <= 1 && $this->getPolicy() === SignInPolicies::REQUIRED) {
            return $this->goBack(Text::_('ACCOUNT_SECURITY_LAST_REQUIRED', 'Your account needs a second step. Add another authenticator app or passkey before you remove this one.'), 'error');
        }

        if (!$security->removeSignInFactor($accountId, $factorId)) {
            return $this->goBack(Text::_('ACCOUNT_SECURITY_NOT_REMOVED', 'This could not be removed. Please try again.'), 'error');
        }

        $this->note($accountId, 'removed a sign-in factor (' . $target['kind'] . ')');

        return $this->goBack(Text::_('ACCOUNT_SECURITY_REMOVED', 'Removed.'));
    }

    /**
     * For the script: the question the browser answers by making a passkey. JSON {options} or {message}.
     */
    protected function getPasskeyOptions(Request $request, int $accountId): Response
    {
        $security = $this->security();
        $options = ($security !== null && $this->getSupport()['passkeys']) ? $security->getPasskeyRegistrationOptions($accountId) : '';

        if ($options === '') {
            return new JsonResponse(['message' => Text::_('ACCOUNT_SECURITY_PASSKEYS_NOT_AVAILABLE', 'Passkeys are not available in this shop.')], Response::HTTP_NOT_FOUND, ['Cache-Control' => 'no-store']);
        }

        return new JsonResponse(['options' => $options], Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    /**
     * Keeps the passkey the browser made. Fields: response (as the script got it), title. An account's first
     * protection brings its backup codes, shown this once.
     */
    protected function addPasskey(Request $request, int $accountId): Response
    {
        $security = $this->security();
        $names = Cbx::get(FactorNames::class);
        $title = \trim((string) $request->request->get('title', ''));
        $title = ($title === '' || $names->isUntranslatedKey($title)) ? $names->getDefaultPasskeyName() : $title;
        $result = ($security !== null) ? $security->savePasskey($accountId, (string) $request->request->get('response', ''), $title) : [];

        if (empty($result['ok'])) {
            return $this->getPage($request, $accountId, ['cbx_problem' => ['at' => 'passkeys', 'text' => Text::_('ACCOUNT_SECURITY_PASSKEY_NOT_ADDED', 'The passkey could not be added. Please try again.')]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->added($accountId, (string) $result['factorId'], 'added a passkey');

        $done = Text::_('ACCOUNT_SECURITY_PASSKEY_ADDED', 'Your passkey is added. You can sign in with it now, without your password.');
        $codes = $this->makeFirstBackupCodes($accountId);

        return ($codes === []) ? $this->goBack($done) : $this->getPage($request, $accountId, ['cbx_codes' => $codes, 'cbx_done' => ['at' => 'passkeys', 'text' => $done]]);
    }

    /**
     * Fields: factor_id, title.
     */
    protected function renamePasskey(Request $request, int $accountId): Response
    {
        $security = $this->security();
        $title = \trim((string) $request->request->get('title', ''));

        if ($title === '') {
            return $this->goBack(Text::_('ACCOUNT_SECURITY_NAME_REQUIRED', 'Please enter a name.'), 'error');
        }

        if ($security === null || !$security->renamePasskey($accountId, (string) $request->request->get('factor_id', ''), \mb_substr($title, 0, 100))) {
            return $this->goBack(Text::_('ACCOUNT_SECURITY_FACTOR_GONE', 'This was removed already. Please reload the page.'), 'error');
        }

        return $this->goBack('');
    }

    /**
     * Whether the field current_password holds the password of the person who is signed in. A try counts towards the
     * limit of sign-ins from the visitor's address; over the limit no password is right.
     */
    protected function isCurrentPassword(Request $request, int $accountId): bool
    {
        $password = (string) $request->request->get('current_password', '');
        $limit = \ConfigboxRateLimitHelper::hit('signin');

        return !empty($limit['allowed']) && $password !== '' && Cbx::get(HostUsers::class)->authenticateAccount($accountId, $password) === true;
    }

    /**
     * The page again, with "Your current password is not right." at a section, and the form that was sent open.
     *
     * @param string $factorId The app or passkey the form was for
     */
    protected function askPasswordAgain(Request $request, int $accountId, string $at, string $factorId = ''): Response
    {
        return $this->getPage($request, $accountId, ['cbx_problem' => [
            'at' => $at,
            'text' => Text::_('ACCOUNT_SECURITY_PASSWORD_CURRENT_WRONG', 'Your current password is not right.'),
            'factor' => $factorId,
        ]], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * @return list<string> To show once; none when the account has codes already or the host keeps none
     */
    protected function makeFirstBackupCodes(int $accountId): array
    {
        $security = $this->security();

        if ($security === null || !$this->getSupport()['secondFactor']) {
            return [];
        }

        foreach ($this->getFactors($accountId) as $factor) {
            if ($factor['kind'] === 'backup_codes') {
                return [];
            }
        }

        return \array_values($security->createBackupCodes($accountId));
    }

    /**
     * After a factor was added: the date for the list, a request for help that is answered by it, the log.
     */
    protected function added(int $accountId, string $factorId, string $what): void
    {
        Cbx::get(FactorUses::class)->record($accountId, $factorId, true);
        Cbx::get(OpenResets::class)->finish($accountId);
        $this->note($accountId, $what);
    }

    protected function note(int $accountId, string $what): void
    {
        Log::log('Staff account ' . $accountId . ' ' . $what . '.', 'custom_account_security');
    }

    /**
     * The page, in the back office's frame.
     *
     * @param array<string, mixed> $data cbx_problem and cbx_done {at, text}: what a form answered, shown at its
     *        section (cbx_problem.factor: at this app or passkey of it); cbx_setup {secret, uri, qr}: an app's set-up that waits for its code; cbx_codes: backup
     *        codes to show this once
     */
    protected function getPage(Request $request, int $accountId, array $data = [], int $status = Response::HTTP_OK): Response
    {
        $this->begin($request, []);
        Cbx::get(Document::class)->setDocumentTitle(Text::_('HOST_FRAME_SECURITY', 'Sign-in security'));

        $factors = $this->getFactors($accountId);

        $body = $this->twig->render('@Cbx/staff_security.html.twig', $data + [
            'cbx_problem' => ['at' => '', 'text' => ''],
            'cbx_done' => ['at' => '', 'text' => ''],
            'cbx_setup' => null,
            'cbx_codes' => [],
            'cbx_token' => $this->getToken($request),
            'cbx_support' => $this->getSupport(),
            'cbx_apps' => \array_values(\array_filter($factors, static fn (array $factor): bool => $factor['kind'] === 'authenticator')),
            'cbx_passkeys' => \array_values(\array_filter($factors, static fn (array $factor): bool => $factor['kind'] === 'passkey')),
            'cbx_backup_codes' => \array_values(\array_filter($factors, static fn (array $factor): bool => $factor['kind'] === 'backup_codes'))[0] ?? null,
            'cbx_is_protected' => $this->isProtected($factors),
            'cbx_asks_second_step' => Cbx::get(SignInRequirement::class)->needsSecondStep($accountId),
            'cbx_policy' => $this->getPolicy(),
            'cbx_email' => $this->getEmailOf($accountId),
            'cbx_passkeys_url' => Cbx::get(Paths::class)->getUrlAssets() . '/javascript/passkeys.js',
        ]);

        $response = (new CbxResponse($body, $status, ['Cache-Control' => 'no-store']))->setPrivate(true);
        $delivery = Cbx::get(ResponseDelivery::class);

        try {
            return ($delivery instanceof SymfonyDelivery) ? $delivery->toSymfony($response) : $this->deliverByItself($delivery, $response);
        } finally {
            $this->start->storeSession();
        }
    }

    /**
     * Back to the page as it is opened, with a sentence in the back office's messages ('' for none: the page shows
     * what changed).
     */
    protected function goBack(string $text, string $type = ''): Response
    {
        if ($text !== '') {
            Cbx::get(Messages::class)->sendSystemMessage($text, $type);
        }

        return new RedirectResponse($this->addresses->generate('cbx_staff_security'), Response::HTTP_SEE_OTHER);
    }

    /**
     * The account's factors as the page lists them: the host's, with the dates CBX noted where the host keeps
     * none, each with id, kind, title, added and used (dates as texts, '' for none) and remaining (backup codes).
     *
     * @return list<array{id: string, kind: string, title: string, added: string, used: string, remaining: int}>
     */
    protected function getFactors(int $accountId): array
    {
        if ($this->security() === null) {
            return [];
        }

        $uses = Cbx::get(FactorUses::class);
        $names = Cbx::get(FactorNames::class);
        $notes = $uses->getOf($accountId);
        $factors = [];

        foreach (Cbx::get(HostFactors::class)->getOf($accountId) as $factor) {
            $id = \is_scalar($factor['id'] ?? null) ? (string) $factor['id'] : '';
            $kind = \is_scalar($factor['kind'] ?? null) ? (string) $factor['kind'] : '';
            $title = \is_scalar($factor['title'] ?? null) ? (string) $factor['title'] : '';
            $note = $notes[$uses->hash($id)] ?? null;
            $added = \is_scalar($factor['createdAt'] ?? null) ? (string) $factor['createdAt'] : '';
            $used = \is_scalar($factor['lastUsedAt'] ?? null) ? (string) $factor['lastUsedAt'] : '';
            $added = ($added === '' && $note !== null) ? $note->string('created_at') : $added;
            $used = ($used === '' && $note !== null) ? $note->string('last_used_at') : $used;

            $factors[] = [
                'id' => $id,
                'kind' => $kind,
                'title' => ($title !== '' && !$names->isUntranslatedKey($title)) ? $title : (($kind === 'passkey') ? $names->getDefaultPasskeyName($added ?: 'NOW') : $names->getKindLabel($kind)),
                'added' => ($added !== '' && !\str_starts_with($added, '0000')) ? $names->formatDate($added) : '',
                'used' => ($used !== '' && !\str_starts_with($used, '0000')) ? $names->formatDate($used) : '',
                'remaining' => \is_numeric($factor['remaining'] ?? null) ? (int) $factor['remaining'] : 0,
            ];
        }

        return $factors;
    }

    /**
     * @param list<array{kind: string}> $factors
     * @return bool Whether an app or a passkey is there (backup codes alone protect nothing)
     */
    protected function isProtected(array $factors): bool
    {
        foreach ($factors as $factor) {
            if ($factor['kind'] !== 'backup_codes') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{secret: string, uri: string, qr: string} The app's key in groups of four, what the QR code
     *         says, and the QR code as SVG, made here: no outside service sees the key
     */
    protected function describeSetup(string $secret, string $uri): array
    {
        $secret = (string) \preg_replace('/[^A-Za-z2-7]/', '', $secret);
        $uri = \str_starts_with($uri, 'otpauth://') ? $uri : '';

        return ['secret' => \trim(\chunk_split($secret, 4, ' ')), 'uri' => $uri, 'qr' => $this->getQrCode($uri)];
    }

    /**
     * The QR code of an app's set-up, with the library CBX brings for it.
     */
    protected function getQrCode(string $uri): string
    {
        if ($uri === '') {
            return '';
        }

        try {
            require_once Cbx::get(Paths::class)->getComponentDir() . '/external/chillerlan/autoload.php';
            \configboxChillerlanAutoload();

            $options = new \chillerlan\QRCode\QROptions([
                'eccLevel' => \chillerlan\QRCode\Common\EccLevel::M,
                'outputBase64' => false,
                'addQuietzone' => true,
                'svgAddXmlHeader' => false,
            ]);

            return Value::text((new \chillerlan\QRCode\QRCode($options))->render($uri));
        } catch (Throwable $failure) {
            Log::log('The QR code of an authenticator set-up could not be made: ' . $failure->getMessage(), 'error');

            return '';
        }
    }

    /**
     * @return array{secondFactor: bool, passkeys: bool}
     */
    protected function getSupport(): array
    {
        return ($this->security() !== null) ? Cbx::get(HostFactors::class)->getSupport() : ['secondFactor' => false, 'passkeys' => false];
    }

    /**
     * @return string What the store asks of its staff's sign-in: SignInPolicies::OPTIONAL, RECOMMENDED or REQUIRED
     */
    protected function getPolicy(): string
    {
        return Cbx::get(SignInPolicies::class)->get(AccountKinds::STAFF);
    }

    protected function getEmailOf(int $accountId): string
    {
        $contact = Cbx::get(HostUsers::class)->getPlatformUserContact($accountId);

        return \is_array($contact) && \is_scalar($contact['email'] ?? null) ? (string) $contact['email'] : Cbx::get(HostUsers::class)->getUserName($accountId);
    }

    /**
     * @return int The account that is signed in, when it works in the back office; 0 for everybody else
     */
    protected function getStaffAccountId(Request $request): int
    {
        $this->start->forRequest();

        return (Cbx::get(BackOfficeUsers::class)->getBackOfficeUserId() > 0) ? Cbx::get(HostUsers::class)->getUserId() : 0;
    }

    /**
     * The contract behind which the factors are kept; null where the application switched them off
     * (`cbx.account_security: false`) or keeps them itself.
     */
    protected function security(): ?AccountSecurity
    {
        return Cbx::container()->has(AccountSecurity::class) ? Cbx::get(AccountSecurity::class) : null;
    }

    protected function getToken(Request $request): string
    {
        return $this->formToken?->getValue() ?? '';
    }

    protected function checkToken(Request $request): void
    {
        if ($this->formToken?->isValidIn($request) !== true) {
            throw new AccessDeniedHttpException();
        }
    }
}
