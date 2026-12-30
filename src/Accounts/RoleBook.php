<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Accounts;

/**
 * What the roles of an account add up to. Read by the two classes that answer CBX about staff
 * (SymfonyBackOfficeUsers, SymfonyStaffRights), so that both say the same.
 *
 * A role is for the back office (its people open CBX there) or for the website (approvers, who only sign in on the
 * storefront). A role holds CBX's permissions (`quotes:view`) and, from before there were single permissions,
 * capabilities (`approvals`). An administrator is not a role: it is a mark on the account and may do everything.
 *
 * @phpstan-import-type RoleRow from AccountStore
 */
class RoleBook
{
    public const BACK_OFFICE = 'back_office';
    public const WEBSITE = 'website';

    public function __construct(protected AccountStore $store)
    {
    }

    public function isAdministrator(int $accountId): bool
    {
        $account = $this->store->find($accountId);

        return $account !== null && !$account['is_blocked'] && $account['is_administrator'];
    }

    /**
     * @return list<RoleRow> The roles of an account that is not blocked
     */
    public function getRolesOf(int $accountId): array
    {
        $account = $this->store->find($accountId);

        if ($account === null || $account['is_blocked']) {
            return [];
        }

        $roles = $this->store->getRoles();

        return \array_values(\array_intersect_key($roles, \array_flip($this->store->getRoleIdsOf($accountId))));
    }

    /**
     * Whether an account may open CBX in the back office: an administrator, or somebody with a back-office role.
     */
    public function opensCbx(int $accountId): bool
    {
        if ($this->isAdministrator($accountId)) {
            return true;
        }

        foreach ($this->getRolesOf($accountId) as $role) {
            if ($role['place'] === static::BACK_OFFICE) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether every back-office role of an account is one for regional sales managers.
     */
    public function seesOnlyOwnPartners(int $accountId): bool
    {
        $roles = \array_filter($this->getRolesOf($accountId), static fn (array $role): bool => $role['place'] === static::BACK_OFFICE);

        if ($roles === [] || $this->isAdministrator($accountId)) {
            return false;
        }

        foreach ($roles as $role) {
            if (!$role['only_own_partners']) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether an account has a permission through its roles. `manage` counts for `view`.
     */
    public function holds(string $permission, int $accountId): bool
    {
        if ($this->isAdministrator($accountId)) {
            return true;
        }

        foreach ($this->getRolesOf($accountId) as $role) {
            if ($this->roleHolds($role, $permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param RoleRow $role
     */
    public function roleHolds(array $role, string $permission): bool
    {
        if (\in_array($permission, $role['permissions'], true)) {
            return true;
        }

        // The higher level of the same area
        return \str_ends_with($permission, ':view') && \in_array(\substr($permission, 0, -4) . 'manage', $role['permissions'], true);
    }

    /**
     * Whether any role was ever given a capability. Until then it is "as before": whoever opens CBX has it.
     */
    public function isCapabilityDecided(string $capability): bool
    {
        foreach ($this->store->getRoles() as $role) {
            if (\in_array($capability, $role['capabilities'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether an account has a capability.
     *
     * @param bool $mustOpenCbx Whether only somebody who opens CBX in the back office can have it
     */
    public function hasCapability(string $capability, int $accountId, bool $mustOpenCbx): bool
    {
        if ($accountId <= 0) {
            return false;
        }

        if ($this->isAdministrator($accountId)) {
            return true;
        }

        $opensCbx = $this->opensCbx($accountId);

        if ($mustOpenCbx && !$opensCbx) {
            return false;
        }

        if (!$this->isCapabilityDecided($capability)) {
            return $opensCbx;
        }

        foreach ($this->getRolesOf($accountId) as $role) {
            if (\in_array($capability, $role['capabilities'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param callable(RoleRow): bool $matches Asked for each role
     * @return list<int> The accounts that are not blocked and have a role that matches, administrators included
     */
    public function getAccountIdsWhere(callable $matches): array
    {
        $roleIds = [];

        foreach ($this->store->getRoles() as $role) {
            if ($matches($role)) {
                $roleIds[] = $role['id'];
            }
        }

        $accountIds = \array_unique([...$this->store->getAdministratorIds(), ...$this->store->getAccountIdsOfRoles($roleIds)]);
        \sort($accountIds);

        return \array_values(\array_filter($accountIds, fn (int $accountId): bool => !($this->store->find($accountId)['is_blocked'] ?? true)));
    }

    /**
     * Changes when the rights of a role change.
     *
     * @param RoleRow $role
     */
    public function getRoleFingerprint(array $role): string
    {
        $permissions = $role['permissions'];
        \sort($permissions);

        return \sha1($role['id'] . '|' . $role['title'] . '|' . $role['place'] . '|' . (int) $role['only_own_partners'] . '|' . \implode(',', $permissions));
    }

    /**
     * Changes when the roles of a person change.
     */
    public function getPersonFingerprint(int $accountId): string
    {
        $account = $this->store->find($accountId);

        return \sha1($accountId . '|' . (int) ($account['is_administrator'] ?? 0) . '|' . \implode(',', $this->store->getRoleIdsOf($accountId)));
    }
}
