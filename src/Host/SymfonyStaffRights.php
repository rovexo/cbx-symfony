<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Standalone\NoStaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxCore\Framework\Texts\Text;
use Rovexo\CbxSymfony\Accounts\AccountStore;
use Rovexo\CbxSymfony\Accounts\RoleBook;
use Rovexo\CbxSymfony\Security\Passwords;

/**
 * CBX's permissions in the bundle's roles (Accounts\AccountStore, Accounts\RoleBook). CBX's own screens for roles
 * and people are the only place they are changed: the bundle has no screen of its own for them.
 *
 * Roles are flat: nothing is inherited and nothing is denied. An administrator is a mark on the account, not a
 * role; it is given with `bin/console cbx:account:create --administrator` and never from CBX's screens.
 *
 * @phpstan-import-type RoleRow from AccountStore
 */
class SymfonyStaffRights extends NoStaffRights
{
    public function __construct(
        protected HostUsers $users,
        protected AccountStore $store,
        protected RoleBook $roles,
        protected Urls $urls,
        protected HostConfig $config,
        protected Passwords $passwords,
    ) {
    }

    public function holds(string $permission, int $accountId): bool
    {
        return $this->roles->holds($permission, $accountId);
    }

    public function isFullAdministrator(int $accountId): bool
    {
        return $this->roles->isAdministrator($accountId);
    }

    public function mayOpenCbx(int $accountId): bool
    {
        return $this->roles->opensCbx($accountId);
    }

    public function hasRoles(): bool
    {
        return true;
    }

    public function listRoles(): array
    {
        $list = [];

        foreach ($this->store->getRoles() as $role) {
            $rights = [];

            foreach ($role['permissions'] as $permission) {
                $rights[$permission] = ['state' => StaffRights::GIVEN, 'from' => ''];
            }

            $list[] = new StaffRole(
                id: $role['id'],
                title: (string) $role['title'],
                rights: $rights,
                opensCbx: $role['place'] === RoleBook::BACK_OFFICE,
                signsInOnWebsite: true,
                onlyOwnPartners: $role['only_own_partners'],
                people: $role['people'],
                fingerprint: $this->roles->getRoleFingerprint($role),
            );
        }

        return $list;
    }

    public function saveRole(int|string $roleId, array $permissions, string $fingerprint = ''): bool
    {
        $role = $this->store->getRoles()[(int) $roleId] ?? null;

        if ($role === null || ($fingerprint !== '' && !\hash_equals($this->roles->getRoleFingerprint($role), $fingerprint))) {
            return false;
        }

        $permissions = $this->withWhatManagingIncludes(\array_values(\array_filter($permissions, \is_string(...))));
        $changes = ['permissions' => $permissions];

        // The way in that the rights need: an area is worked on in the back office. Never taken away here - a role
        // that lost its areas keeps the place somebody gave it.
        if ($role['place'] !== RoleBook::BACK_OFFICE && $this->hasAnArea($permissions)) {
            $changes['place'] = RoleBook::BACK_OFFICE;
        }

        $this->store->changeRole($role['id'], $changes);

        return true;
    }

    /**
     * @param list<string> $permissions
     * @return bool Whether one of them is to view or to manage an area (and not a single right like `orders:approve`)
     */
    protected function hasAnArea(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if (\str_ends_with($permission, ':view') || \str_ends_with($permission, ':manage')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whoever manages an area views it: written out, as the other hosts do, so that the role reads the same in
     * the table as on the Permissions screen.
     *
     * @param list<string> $permissions
     * @return list<string>
     */
    protected function withWhatManagingIncludes(array $permissions): array
    {
        foreach ($permissions as $permission) {
            if (\str_ends_with($permission, ':manage')) {
                $permissions[] = \substr($permission, 0, -\strlen('manage')) . 'view';
            }
        }

        return \array_values(\array_unique($permissions));
    }

    public function createRole(string $title, string $place, bool $onlyOwnPartners = false): int|string
    {
        $title = \trim($title);

        if ($title === '') {
            return 0;
        }

        return $this->store->addRole($title, ($place === StaffRole::WEBSITE) ? RoleBook::WEBSITE : RoleBook::BACK_OFFICE, $onlyOwnPartners);
    }

    public function mayEditRoles(): bool
    {
        return $this->roles->isAdministrator($this->users->getUserId());
    }

    public function getAccountIdsWith(string $permission): array
    {
        return $this->roles->getAccountIdsWhere(fn (array $role): bool => $this->roles->roleHolds($role, $permission));
    }

    public function renameRole(int|string $roleId, string $title): bool
    {
        $title = \trim($title);

        if ($title === '' || !isset($this->store->getRoles()[(int) $roleId])) {
            return false;
        }

        $this->store->changeRole((int) $roleId, ['title' => $title]);

        return true;
    }

    public function listPeople(): array
    {
        $roleIds = \array_keys(\array_filter($this->store->getRoles(), $this->concernsCbx(...)));
        $accountIds = \array_unique([...$this->store->getAdministratorIds(), ...$this->store->getAccountIdsOfRoles($roleIds)]);
        $people = [];

        foreach ($accountIds as $accountId) {
            $person = $this->getPerson($accountId);

            if ($person !== null) {
                $people[] = $person;
            }
        }

        \usort($people, static fn (StaffPerson $one, StaffPerson $other): int => \strcasecmp($one->name, $other->name));

        return $people;
    }

    public function getPerson(int $accountId): ?StaffPerson
    {
        $account = $this->store->find($accountId);

        if ($account === null) {
            return null;
        }

        return new StaffPerson(
            id: $accountId,
            name: $this->store->getNameOf($account),
            username: (string) $account['username'],
            email: (string) $account['email'],
            roleIds: $this->store->getRoleIdsOf($accountId),
            isBlocked: (bool) $account['is_blocked'],
            isFull: (bool) $account['is_administrator'],
            lastVisit: (string) ($account['last_sign_in_on'] ?? ''),
            fingerprint: $this->roles->getPersonFingerprint($accountId),
        );
    }

    public function mayEditPeople(): bool
    {
        return $this->roles->isAdministrator($this->users->getUserId());
    }

    public function setRoles(int $accountId, array $roleIds, string $fingerprint = ''): bool
    {
        if ($this->store->find($accountId) === null || ($fingerprint !== '' && !\hash_equals($this->roles->getPersonFingerprint($accountId), $fingerprint))) {
            return false;
        }

        $all = $this->store->getRoles();

        // The person's roles that have nothing to do with CBX stay
        $others = \array_filter($this->store->getRoleIdsOf($accountId), fn (int $roleId): bool => isset($all[$roleId]) && !$this->concernsCbx($all[$roleId]));

        $this->store->setRoleIdsOf($accountId, [...$others, ...\array_map(intval(...), $roleIds)]);

        return true;
    }

    public function hasOneRolePerPerson(): bool
    {
        return false;
    }

    public function mayAddPeople(int $accountId): bool
    {
        return $this->roles->isAdministrator($accountId);
    }

    public function findAccount(string $email, bool $forBackOffice): int
    {
        return (int) ($this->store->findByEmail($email)['id'] ?? 0);
    }

    public function makeAccount(string $email, string $firstName, string $lastName, string $languageTag, string $password, bool $forBackOffice, int $knownId = 0): int
    {
        if (!$this->users->passwordMeetsStandards($password)) {
            throw new ValidationException('', [['field' => 'password', 'label' => '', 'message' => $this->users->getPasswordStandardsText()]]);
        }

        $hash = $this->passwords->hash($password);

        if ($knownId > 0 && $this->store->find($knownId) !== null) {
            $this->store->change($knownId, ['password' => $hash]);

            return $knownId;
        }

        $known = $this->store->findByEmail($email);

        if ($known !== null) {
            throw new ValidationException('', [['field' => 'email', 'label' => '', 'message' => (string) Text::_('HOST_STAFF_EMAIL_EXISTS', 'An account with this e-mail address exists already.')]]);
        }

        return $this->store->add([
            'email' => \trim($email),
            'username' => \trim($email),
            'first_name' => $firstName,
            'last_name' => $lastName,
            'language' => $languageTag,
            'password' => $hash,
        ]);
    }

    public function signsInToWebsite(int $accountId): bool
    {
        return true;
    }

    public function getBackOfficeUrl(string $page = ''): string
    {
        $query = \ltrim($page, '&?');

        return \rtrim($this->urls->getUrlBase(), '/') . $this->config->backOfficePath . (($query !== '') ? '?' . $query : '');
    }

    public function mayChangeAccount(int $accountId, int $otherAccountId): bool
    {
        if ($accountId <= 0 || $this->store->find($otherAccountId) === null) {
            return false;
        }

        return $accountId === $otherAccountId || $this->roles->isAdministrator($accountId);
    }

    /**
     * @param RoleRow $role
     */
    protected function concernsCbx(array $role): bool
    {
        return $role['place'] === RoleBook::BACK_OFFICE || $role['only_own_partners'] || $role['permissions'] !== [];
    }
}
