<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Security;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxSymfony\Accounts\AccountStore;
use Rovexo\CbxSymfony\Accounts\RoleBook;
use Rovexo\CbxSymfony\Start;
use Rovexo\CbxSymfony\Support\Value;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * The bundle's accounts for a firewall of the application:
 *
 *     security:
 *         password_hashers:
 *             Rovexo\CbxSymfony\Security\AccountUser: auto
 *         providers:
 *             cbx: { id: Rovexo\CbxSymfony\Security\AccountUserProvider }
 *         firewalls:
 *             main: { provider: cbx, form_login: ~ }
 *
 * Whoever signs in there is signed in to CBX too (Accounts\SignedIn reads the user of the request). Blocked accounts
 * are not found.
 *
 * A firewall that checks the password itself (form_login, http_basic) renews an older hash here
 * (`upgradePassword()`), as the bundle's own sign-in does (Security\Passwords).
 *
 * @implements UserProviderInterface<AccountUser>
 */
class AccountUserProvider implements UserProviderInterface, PasswordUpgraderInterface
{
    public function __construct(protected Start $start)
    {
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        $this->start->forRequest();

        return $this->toUser(Cbx::get(AccountStore::class)->findBySignInName($identifier), $identifier);
    }

    /**
     * The user of an account by its id: for a sign-in that happened on the bundle's own pages (AccountAuthenticator).
     */
    public function loadUserByAccountId(int $accountId): AccountUser
    {
        $this->start->forRequest();

        return $this->toUser(($accountId > 0) ? Cbx::get(AccountStore::class)->find($accountId) : null, '#' . $accountId);
    }

    /**
     * @param array<string, mixed>|null $account
     */
    protected function toUser(?array $account, string $askedFor): AccountUser
    {
        // Without a name to sign in with there is no user for Security: it asks for the user by that name again
        $signInName = Value::text($account['username'] ?? '');

        if ($account === null || !empty($account['is_blocked']) || $signInName === '') {
            $problem = new UserNotFoundException();
            $problem->setUserIdentifier($askedFor);

            throw $problem;
        }

        $accountId = Value::int($account['id'] ?? 0);
        $book = Cbx::get(RoleBook::class);
        $roles = [];

        if ($book->opensCbx($accountId)) {
            $roles[] = AccountUser::ROLE_STAFF;
        }

        if ($book->isAdministrator($accountId)) {
            $roles[] = AccountUser::ROLE_ADMINISTRATOR;
        }

        return new AccountUser($accountId, $signInName, Value::text($account['password'] ?? ''), $roles);
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof AccountUser || $newHashedPassword === '') {
            return;
        }

        $this->start->forRequest();
        Cbx::get(AccountStore::class)->change($user->getCbxAccountId(), ['password' => $newHashedPassword]);
        $user->renewPasswordHash($newHashedPassword);
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof AccountUser) {
            throw new UnsupportedUserException();
        }

        // By the account, not by the name: a person may change the address they sign in with
        return $this->loadUserByAccountId($user->getCbxAccountId());
    }

    public function supportsClass(string $class): bool
    {
        return $class === AccountUser::class || \is_subclass_of($class, AccountUser::class);
    }
}
