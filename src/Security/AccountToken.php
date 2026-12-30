<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Security;

use Rovexo\CbxSymfony\Accounts\CbxAccount;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;

/**
 * The token of somebody who signed in on the bundle's own pages (AccountAuthenticator). It mirrors that sign-in:
 * who is signed in is still decided by the bundle's entry in the session, and the token goes when that goes.
 */
class AccountToken extends PostAuthenticationToken
{
    public function getAccountId(): int
    {
        $user = $this->getUser();

        return ($user instanceof CbxAccount) ? \max(0, $user->getCbxAccountId()) : 0;
    }
}
