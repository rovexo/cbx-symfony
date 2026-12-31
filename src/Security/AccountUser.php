<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Security;

use Rovexo\CbxSymfony\Accounts\CbxAccount;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * An account of the bundle as a user of Symfony's Security, for an application that signs the bundle's accounts in
 * through a firewall of its own (AccountUserProvider).
 *
 * Roles: ROLE_USER for everybody, ROLE_CBX_STAFF for who works in the back office, ROLE_CBX_ADMINISTRATOR for an
 * administrator. They are for the application's own access rules; CBX asks its contracts, not these roles.
 */
class AccountUser implements UserInterface, PasswordAuthenticatedUserInterface, CbxAccount
{
    public const ROLE_STAFF = 'ROLE_CBX_STAFF';
    public const ROLE_ADMINISTRATOR = 'ROLE_CBX_ADMINISTRATOR';

    /**
     * @param non-empty-string $signInName
     * @param list<string> $roles
     */
    public function __construct(
        protected int $accountId,
        protected string $signInName,
        #[\SensitiveParameter]
        protected string $passwordHash,
        protected array $roles = [],
    ) {
    }

    public function getCbxAccountId(): int
    {
        return $this->accountId;
    }

    public function getUserIdentifier(): string
    {
        return $this->signInName;
    }

    public function getPassword(): ?string
    {
        // An account that was made for somebody and has no password yet cannot sign in
        return ($this->passwordHash !== '') ? $this->passwordHash : null;
    }

    /**
     * The password was stored anew with a newer hash. The user in the session has to know it: Symfony compares it with
     * the stored one on the next page, and signs out a person whose password has changed.
     */
    public function renewPasswordHash(#[\SensitiveParameter] string $passwordHash): void
    {
        $this->passwordHash = $passwordHash;
    }

    public function getRoles(): array
    {
        return \array_values(\array_unique(['ROLE_USER', ...$this->roles]));
    }

    public function eraseCredentials(): void
    {
    }
}
