<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Standalone\NoBackOfficeUsers;
use Rovexo\CbxSymfony\Accounts\AccountStore;
use Rovexo\CbxSymfony\Accounts\RoleBook;

/**
 * Who works in the back office: the same accounts as on the storefront, with a role for the back office or the
 * mark of an administrator (Accounts\RoleBook).
 *
 * @phpstan-import-type RoleRow from AccountStore
 */
class SymfonyBackOfficeUsers extends NoBackOfficeUsers
{
    public function __construct(protected HostUsers $users, protected AccountStore $store, protected RoleBook $roles)
    {
    }

    public function getBackOfficeUserId(): int
    {
        $accountId = $this->users->getUserId();

        return ($accountId > 0 && $this->roles->opensCbx($accountId)) ? $accountId : 0;
    }

    public function getBackOfficeUsers(): array
    {
        $people = [];

        foreach ($this->roles->getAccountIdsWhere(static fn (array $role): bool => $role['place'] === RoleBook::BACK_OFFICE) as $accountId) {
            $account = $this->store->find($accountId);

            if ($account !== null) {
                $people[] = (object) ['id' => $accountId, 'name' => $this->store->getNameOf($account), 'username' => (string) $account['username'], 'email' => (string) $account['email']];
            }
        }

        \usort($people, static fn (object $one, object $other): int => \strcasecmp($one->name, $other->name));

        return $people;
    }

    public function backOfficeUsersAreStorefrontAccounts(): bool
    {
        return true;
    }

    /**
     * '' for somebody who does not work in the back office.
     */
    public function getBackOfficeAccessLevel(int $backOfficeUserId): string
    {
        if ($this->roles->isAdministrator($backOfficeUserId)) {
            return 'full';
        }

        if (!$this->roles->opensCbx($backOfficeUserId)) {
            return '';
        }

        return $this->roles->seesOnlyOwnPartners($backOfficeUserId) ? 'regional_manager' : 'standard';
    }

    public function isAuthorized(string $task, ?int $userId = null, ?int $minGroupId = null): bool
    {
        return $this->roles->opensCbx($userId ?? $this->users->getUserId());
    }

    public function canBackOfficeUser(string $capability, ?int $backOfficeUserId = null): bool
    {
        return $this->roles->hasCapability($capability, $backOfficeUserId ?? $this->users->getUserId(), true);
    }

    public function canPlatformUser(string $capability, ?int $platformUserId = null): bool
    {
        return $this->roles->hasCapability($capability, $platformUserId ?? $this->users->getUserId(), false);
    }

    public function getPlatformUsersWithCapability(string $capability): array
    {
        $decided = $this->roles->isCapabilityDecided($capability);
        $accountIds = $this->roles->getAccountIdsWhere(
            static fn (array $role): bool => $decided ? \in_array($capability, $role['capabilities'], true) : $role['place'] === RoleBook::BACK_OFFICE
        );
        $people = [];

        foreach ($accountIds as $accountId) {
            $account = $this->store->find($accountId);

            if ($account !== null) {
                $people[] = (object) ['id' => $accountId, 'name' => $this->store->getNameOf($account), 'email' => (string) $account['email']];
            }
        }

        return $people;
    }

    public function isCapabilityGrantedToAnyGroup(string $capability): ?bool
    {
        return $this->roles->isCapabilityDecided($capability);
    }

    public function grantBackOfficeCapabilityToManagers(string $capability): array
    {
        return $this->giveCapability($capability, static fn (array $role): bool => $role['place'] === RoleBook::BACK_OFFICE);
    }

    public function seedCapability(string $capability, array $groupIds = []): array
    {
        if ($this->roles->isCapabilityDecided($capability)) {
            return [];
        }

        $groupIds = \array_map(intval(...), $groupIds);

        return $this->giveCapability($capability, static fn (array $role): bool => \in_array($role['id'], $groupIds, true));
    }

    public function platformUserIsSuperUser(int $platformUserId): bool
    {
        return $this->roles->isAdministrator($platformUserId);
    }

    public function isPlatformBackOfficeUser(int $platformUserId): ?bool
    {
        return $this->roles->opensCbx($platformUserId);
    }

    public function userCanEditPlatformUsers(): bool
    {
        return $this->roles->isAdministrator($this->users->getUserId());
    }

    /**
     * @param callable(RoleRow): bool $matches
     * @return list<string> The titles of the roles that were given it now
     */
    protected function giveCapability(string $capability, callable $matches): array
    {
        $titles = [];

        foreach ($this->store->getRoles() as $role) {
            if ($matches($role) && !\in_array($capability, $role['capabilities'], true)) {
                $this->store->changeRole($role['id'], ['capabilities' => [...$role['capabilities'], $capability]]);
                $titles[] = (string) $role['title'];
            }
        }

        return $titles;
    }
}
