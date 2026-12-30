<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Security;

use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * The passwords of the bundle's accounts: made, checked and renewed by the password hasher the application
 * configures for them,
 *
 *     security:
 *         password_hashers:
 *             Rovexo\CbxSymfony\Security\AccountUser: auto
 *
 * and by PHP's own password_hash() where the application has no Security or names no hasher for the class. Both
 * read each other's hashes ("auto" is PHP's algorithm of the day), so adding or removing the lines locks nobody out.
 * With `migrate_from` an account's hash is renewed at its next sign-in.
 */
class Passwords
{
    protected PasswordHasherInterface|null|false $hasher = false;

    public function __construct(protected ?PasswordHasherFactoryInterface $hashers = null)
    {
    }

    public function hash(#[\SensitiveParameter] string $password): string
    {
        return $this->getHasher()?->hash($password) ?? \password_hash($password, PASSWORD_DEFAULT);
    }

    /**
     * @return bool Whether this is the password of that hash; false for an account without a password
     */
    public function isRight(string $hash, #[\SensitiveParameter] string $password): bool
    {
        if ($hash === '') {
            return false;
        }

        return $this->getHasher()?->verify($hash, $password) ?? \password_verify($password, $hash);
    }

    /**
     * @return bool Whether the hash is of an older kind than the one made today: renew it while the password is at hand
     */
    public function needsRehash(string $hash): bool
    {
        return $this->getHasher()?->needsRehash($hash) ?? \password_needs_rehash($hash, PASSWORD_DEFAULT);
    }

    /**
     * Takes as long as checking a password does. For a name that is nobody's, so that the time of the answer does
     * not say which names exist. The password is hashed the way a new one would be and the hash thrown away: that
     * costs what checking a hash of today's kind costs, whichever hasher the application names.
     */
    public function spendTime(#[\SensitiveParameter] string $password): void
    {
        try {
            $this->hash($password);
        } catch (\Throwable) {
            // A hasher refuses what it would never accept (Symfony's: more than 4096 characters): nothing to spend
        }
    }

    /**
     * @return PasswordHasherInterface|null null: PHP's own functions
     */
    protected function getHasher(): ?PasswordHasherInterface
    {
        if ($this->hasher === false) {
            try {
                $this->hasher = $this->hashers?->getPasswordHasher(AccountUser::class);
            } catch (\RuntimeException) {
                // The application names no hasher for the bundle's accounts
                $this->hasher = null;
            }
        }

        return $this->hasher;
    }
}
