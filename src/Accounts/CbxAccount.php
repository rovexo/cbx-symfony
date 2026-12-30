<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Accounts;

/**
 * For the user class of an application that signs people in with Symfony's Security: says which account of CBX's
 * host the user is. With it, whoever is signed in to the application is signed in to CBX.
 *
 * The bundle's own user (Security\AccountUser) has it. An application with a User entity of its own adds the
 * interface to it and answers the id HostUsers knows the person by.
 */
interface CbxAccount
{
    /**
     * @return int The account's id for CBX; 0 for a user CBX does not know
     */
    public function getCbxAccountId(): int;
}
