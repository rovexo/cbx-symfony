<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Rovexo\CbxCore\Framework\Platform\HostSettings;
use Rovexo\CbxCore\Framework\Platform\Standalone\NoHostUsers;
use Rovexo\CbxSymfony\Accounts\AccountStore;
use Rovexo\CbxSymfony\Accounts\SignedIn;
use Rovexo\CbxSymfony\Security\Passwords;
use Rovexo\CbxSymfony\Support\Value;

/**
 * The accounts of an application that has none of its own: the bundle's table (AccountStore), signed in through the
 * application's session (SignedIn). Customers and staff are the same list of accounts.
 *
 * Passwords are hashed by Security\Passwords: the application's password hasher for the bundle's accounts, or PHP's
 * password_hash(), which is also what Symfony's "auto" hasher reads: the same
 * accounts can sign in through a firewall of the application (Security\AccountUserProvider).
 *
 * An application with a User entity of its own names its class behind HostUsers under `cbx.services`; this class
 * shows what each answer has to be. Still extends CBX's "no accounts" class for what the bundle does not keep
 * (a second sign-in step, a lock after wrong passwords).
 *
 * @phpstan-import-type AccountRow from AccountStore
 */
class SymfonyHostUsers extends NoHostUsers
{
    /** What the bundle asks of a password */
    public const PASSWORD_MIN_LENGTH = 8;

    protected string $error = '';

    public function __construct(HostSettings $settings, protected AccountStore $store, protected SignedIn $signedIn, protected Passwords $passwords)
    {
        parent::__construct($settings);
    }

    public function isLoggedIn(): bool
    {
        return $this->getUserId() > 0;
    }

    public function getUserId(): int
    {
        $accountId = $this->signedIn->getAccountId();

        if ($accountId === 0) {
            return 0;
        }

        // An account that was blocked or removed while its session lived is nobody
        $account = $this->store->find($accountId);

        return ($account !== null && !$account['is_blocked']) ? $accountId : 0;
    }

    public function getUserName(?int $userId = null): string
    {
        return (string) ($this->getAccount($userId)['username'] ?? '');
    }

    public function getUserFullName(?int $userId = null): string
    {
        $account = $this->getAccount($userId);

        // The real name or nothing: CBX writes it into the customer's addresses when the account signs in
        return ($account !== null) ? $this->store->getRealNameOf($account) : '';
    }

    public function getUserProfile(?int $userId = null): ?array
    {
        $account = $this->getAccount($userId);

        if ($account === null) {
            return null;
        }

        return ['first_name' => (string) $account['first_name'], 'last_name' => (string) $account['last_name'], 'email' => (string) $account['email']];
    }

    public function getUserPasswordEncoded(?int $userId = null): string
    {
        return (string) ($this->getAccount($userId)['password'] ?? '');
    }

    public function getUserIdByUsername(string $username): int
    {
        return (int) ($this->store->findBySignInName($username)['id'] ?? 0);
    }

    public function getPlatformUserIdByEmail(string $email): int
    {
        return (int) ($this->store->findByEmail($email)['id'] ?? 0);
    }

    public function getPlatformUserContact(int $platformUserId): ?array
    {
        $account = $this->store->find($platformUserId);

        if ($account === null) {
            return null;
        }

        return [
            'id' => (int) $account['id'],
            'name' => $this->store->getNameOf($account),
            'email' => (string) $account['email'],
            'username' => (string) $account['username'],
            'language' => (string) $account['language'],
            'blocked' => (bool) $account['is_blocked'],
        ];
    }

    public function getPlatformUserDates(int $platformUserId): ?array
    {
        $account = $this->store->find($platformUserId);

        if ($account === null) {
            return null;
        }

        return ['registered' => (string) $account['registered_on'], 'lastVisit' => (string) ($account['last_sign_in_on'] ?? ''), 'lastVisitKnown' => true];
    }

    public function getUserLastSignIn(int $userId): string
    {
        return (string) ($this->store->find($userId)['last_sign_in_on'] ?? '');
    }

    public function searchPlatformUsers(string $term, int $limit = 30): array
    {
        $found = [];

        foreach ($this->store->search($term, $limit) as $account) {
            $found[] = (object) ['id' => (int) $account['id'], 'name' => $this->store->getNameOf($account), 'email' => (string) $account['email']];
        }

        return $found;
    }

    public function listPlatformUserIds(): ?array
    {
        return $this->store->getAllIds();
    }

    public function getUserTimezoneName(?int $userId = null): string
    {
        $own = $this->getUserOwnTimezoneName($userId);

        return ($own !== '') ? $own : $this->settings->getSiteTimezoneName();
    }

    public function getUserOwnTimezoneName(?int $userId = null): string
    {
        $zone = (string) ($this->getAccount($userId)['timezone'] ?? '');

        return \in_array($zone, \DateTimeZone::listIdentifiers(), true) ? $zone : '';
    }

    public function setUserLanguage(int $userId, string $languageTag): ?bool
    {
        $account = $this->store->find($userId);

        if ($account === null) {
            return null;
        }

        if ($account['language'] === $languageTag) {
            return false;
        }

        $this->store->change($userId, ['language' => $languageTag]);

        return true;
    }

    public function authenticate(string $username, string $passwordClear, string $secretKey = ''): bool
    {
        $account = $this->store->findBySignInName($username);

        if ($account === null) {
            // The same work as for a real account, so that the time taken does not say which names exist
            $this->passwords->spendTime($passwordClear);

            return false;
        }

        return $this->checkPassword($account, $passwordClear);
    }

    public function authenticateAccount(int $platformUserId, string $passwordClear, string $secretKey = ''): ?bool
    {
        $account = $this->store->find($platformUserId);

        return ($account !== null) && $this->checkPassword($account, $passwordClear);
    }

    public function login(string $username, bool $remember = false): bool
    {
        $account = $this->store->findBySignInName($username);

        if ($account === null || $account['is_blocked'] || !$this->signedIn->signIn((int) $account['id'])) {
            return false;
        }

        $this->store->change((int) $account['id'], ['last_sign_in_on' => \gmdate('Y-m-d H:i:s')]);

        return true;
    }

    public function logout(): bool
    {
        return $this->signedIn->signOut();
    }

    public function canActAsUser(): bool
    {
        return true;
    }

    public function actAsUser(int $userId): void
    {
        $this->signedIn->actAs($userId);
    }

    public function registerUser(object $data, array $groupIds = []): ?object
    {
        $this->error = '';
        $email = \trim((string) ($data->email ?? ''));
        $password = (string) ($data->password ?? '');

        if (\filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return $this->refuse('email_invalid');
        }

        if ($this->store->findByEmail($email) !== null || $this->store->findBySignInName((string) ($data->username ?? $email)) !== null) {
            return $this->refuse('email_taken');
        }

        if (!$this->passwordMeetsStandards($password) || (isset($data->password2) && (string) $data->password2 !== $password)) {
            return $this->refuse('password_refused');
        }

        [$firstName, $lastName] = $this->splitName((string) ($data->name ?? ''));

        $accountId = $this->store->add([
            'email' => $email,
            'username' => \trim((string) ($data->username ?? '')) ?: $email,
            'first_name' => (string) ($data->firstname ?? $firstName),
            'last_name' => (string) ($data->lastname ?? $lastName),
            'password' => $this->hash($password),
            'language' => (string) ($data->language ?? ''),
        ]);

        $this->giveRoles($accountId, $groupIds);
        $account = $this->store->find($accountId) ?? [];

        return (object) ['id' => $accountId, 'name' => $this->store->getNameOf($account), 'username' => (string) ($account['username'] ?? ''), 'email' => $email];
    }

    public function createPlatformUser(array $data, string $context): array
    {
        $answer = ['ok' => false, 'platformUserId' => 0, 'username' => '', 'passwordSetByHost' => false, 'code' => null, 'message' => ''];
        $email = \trim(Value::text($data['email'] ?? ''));

        if (\filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return ['code' => 'email_invalid'] + $answer;
        }

        $known = $this->store->findByEmail($email) ?? $this->store->findBySignInName($email);

        if ($known !== null) {
            return ['platformUserId' => (int) $known['id'], 'username' => (string) $known['username'], 'code' => 'email_taken'] + $answer;
        }

        try {
            $accountId = $this->store->add([
                'email' => $email,
                'username' => $email,
                'first_name' => Value::text($data['firstname'] ?? ''),
                'last_name' => Value::text($data['lastname'] ?? ''),
                // No password yet: nobody signs in until the person chose one through the way in that CBX sends
                'password' => '',
                'language' => \str_replace('_', '-', Value::text($data['locale'] ?? '')),
            ]);
        } catch (\Throwable $problem) {
            return ['code' => 'refused_by_host', 'message' => $problem->getMessage()] + $answer;
        }

        $this->giveRoles($accountId, (array) ($data['groupIds'] ?? []));

        return ['ok' => true, 'platformUserId' => $accountId, 'username' => $email] + $answer;
    }

    public function changeUserPassword(int $userId, string $passwordClear): bool
    {
        if ($this->store->find($userId) === null || !$this->passwordMeetsStandards($passwordClear)) {
            return false;
        }

        $this->store->change($userId, ['password' => $this->hash($passwordClear)]);

        // Whoever knew the old password is out: the account's sessions end, on every device but this one
        $this->store->endSessions($userId);
        $this->signedIn->stayAfterSessionsEnded($userId);

        return true;
    }

    public function passwordsMatch(string $passwordClear, string $passwordEncrypted): bool
    {
        return $this->passwords->isRight($passwordEncrypted, $passwordClear);
    }

    public function passwordMeetsStandards(string $password): bool
    {
        return \mb_strlen($password) >= static::PASSWORD_MIN_LENGTH;
    }

    public function getHostPasswordRules(): ?array
    {
        return ['minLength' => static::PASSWORD_MIN_LENGTH, 'minDigits' => 0, 'minSymbols' => 0, 'minUppercase' => 0, 'minLowercase' => 0];
    }

    public function getError(): string
    {
        return $this->error;
    }

    /**
     * @param int|null $accountId null for the account that is signed in
     * @return AccountRow|null
     */
    protected function getAccount(?int $accountId): ?array
    {
        return $this->store->find($accountId ?? $this->getUserId());
    }

    /**
     * @param AccountRow $account
     */
    protected function checkPassword(array $account, string $passwordClear): bool
    {
        if ($account['is_blocked'] || !$this->passwordsMatch($passwordClear, (string) $account['password'])) {
            return false;
        }

        if ($this->passwords->needsRehash((string) $account['password'])) {
            $this->store->change((int) $account['id'], ['password' => $this->hash($passwordClear)]);
        }

        return true;
    }

    protected function hash(#[\SensitiveParameter] string $password): string
    {
        return $this->passwords->hash($password);
    }

    /**
     * @param array<mixed> $roleIds As CBX hands them on: ids as numbers or as texts
     */
    protected function giveRoles(int $accountId, array $roleIds): void
    {
        if ($roleIds !== []) {
            $this->store->setRoleIdsOf($accountId, \array_values(\array_map(Value::int(...), $roleIds)));
        }
    }

    /**
     * @return array{0: string, 1: string} First and last name
     */
    protected function splitName(string $name): array
    {
        $parts = \preg_split('/\s+/', \trim($name), 2) ?: [''];

        return [$parts[0], $parts[1] ?? ''];
    }

    protected function refuse(string $code): null
    {
        $this->error = $code;

        return null;
    }
}
