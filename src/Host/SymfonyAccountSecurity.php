<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Rovexo\CbxCore\Framework\Platform\Standalone\StoredAccountSecurity;
use Rovexo\CbxSymfony\Accounts\AccountStore;

/**
 * Authenticator apps, backup codes and passkeys of the bundle's accounts. A Symfony application keeps none of
 * them, so they are in CBX's own store (table #__cbx_signin_factors): secrets encrypted with a key derived from
 * the application's secret (`kernel.secret`, APP_SECRET), backup codes as keyed hashes, a passkey's public key.
 * A new APP_SECRET makes the authenticator apps unreadable, as it does every credential CBX stores, until
 * `bin/console configbox:secrets:rotate` has encrypted them again with it (docs/accounts.md). Backup codes
 * cannot be carried over, passkeys go on working.
 *
 * Every factor is checked on CBX's own sign-in pages. A sign-in form of the application's own firewall asks for
 * the password alone: name Security\SecondStepChecker as its user checker, or set `cbx.account_security: false`
 * (docs/accounts.md).
 *
 * An application that keeps factors itself (scheb/2fa, its own passkeys) names its own class for the contract in
 * `cbx.services`.
 */
class SymfonyAccountSecurity extends StoredAccountSecurity
{
    public function __construct(protected HostConfig $config, protected AccountStore $accounts)
    {
    }

    /**
     * The moment is written down, and every session whose person signed in before it counts as signed out
     * (Accounts\SignedIn). The bundle's own sign-in has no "keep me signed in". A session of the application's own
     * firewall is not the bundle's to end: see docs/accounts.md.
     */
    public function endAllSessions(int $platformUserId): void
    {
        $this->accounts->endSessions($platformUserId);
    }

    protected function isOn(): bool
    {
        return $this->config->accountSecurity;
    }
}
