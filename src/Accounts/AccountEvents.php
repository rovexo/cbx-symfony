<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Accounts;

use Rovexo\CbxCore\Customer\HostAccountSync;

/**
 * Tells CBX what happened to an account outside of CBX, as a CMS does with its user events: CBX keeps a customer
 * record for every account and writes the account's name and address into it.
 *
 *     Cbx::get(AccountEvents::class)->stored($accountId, true);
 *
 * Whoever stores an account with AccountStore from code of its own (a command, a registration form of the
 * application, an import) calls stored() afterwards. What CBX stores itself (a registration in the checkout, an
 * invitation, the back office's "new account") needs no call: CBX links those records itself.
 */
class AccountEvents
{
    public function __construct(protected AccountStore $store, protected HostAccountSync $sync)
    {
    }

    /**
     * An account was made or changed: its customer record is made where there is none, and gets the account's name
     * and e-mail address.
     */
    public function stored(int $accountId, bool $isNew): void
    {
        $account = $this->store->find($accountId);

        if ($account === null) {
            return;
        }

        $this->sync->onStored([
            'id' => $accountId,
            // '' where the account has no name: CBX then leaves the customer's name as it is
            'name' => $this->store->getRealNameOf($account),
            'email' => (string) $account['email'],
            'password' => (string) $account['password'],
        ], $isNew);
    }

    /**
     * An account was deleted: its customer record goes. Orders, quotes and addresses stay; the back office has
     * "Anonymise" for a person's request to be forgotten.
     */
    public function deleted(int $accountId): void
    {
        $this->sync->onDeleted(['id' => $accountId]);
    }
}
