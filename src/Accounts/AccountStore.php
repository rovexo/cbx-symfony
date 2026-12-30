<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Accounts;

use PDO;
use Rovexo\CbxCore\Framework\Platform\DatabaseAccess;
use Rovexo\CbxCore\Framework\Platform\DatabaseTls;
use Rovexo\CbxSymfony\Support\Value;

/**
 * The accounts and roles the bundle keeps itself, for an application that has none of its own: tables in CBX's
 * database (<prefix>symfony_cbx_accounts, _roles, _account_roles, _session_ends), made by
 * `bin/console cbx:host:install` or when they are first missed.
 *
 * Their names do not begin with `cbx_` on purpose: tables named `<prefix>cbx_...`, `configbox_...` and
 * `cbcheckout_...` are CBX's own, and CBX takes a database for one without CBX only while none of them is there
 * (Framework\Updates\FreshInstall). These tables are made before CBX's, because CBX's updates make roles.
 *
 * An application with accounts of its own does not use this class: it names its own classes behind HostUsers,
 * BackOfficeUsers and StaffRights under `cbx.services`, or extends this one and names it under this class's name.
 *
 * A connection of its own, opened when the first question is asked. One instance per request (CBX's container).
 *
 * A row of the accounts table, and a role as getRoles() answers it. An application's own columns come along:
 *
 * @phpstan-type AccountRow array{id: int, email: string, username: string, first_name: string, last_name: string, password: string, language: string, timezone: string, is_blocked: int, is_administrator: int, registered_on: string, last_sign_in_on: string|null}
 * @phpstan-type RoleRow array{id: int, title: string, place: string, only_own_partners: bool, permissions: list<string>, capabilities: list<string>, changed_on: string, people: int}
 */
class AccountStore
{
    protected ?PDO $connection = null;

    /** @var array<int, AccountRow|null> */
    protected array $accounts = [];

    /** @var array<int, RoleRow>|null */
    protected ?array $roles = null;

    /** @var array<int, list<int>> */
    protected array $roleIds = [];

    /** @var array<int, float> */
    protected array $sessionEnds = [];

    /** What every table of the bundle begins with, behind the prefix of the database */
    public const FAMILY = 'symfony_cbx_';

    /** The same before the first release (4.2.0), when they stood among CBX's own tables. install() renames them. */
    public const FAMILY_BEFORE = 'cbx_symfony_';

    public function __construct(protected DatabaseAccess $database)
    {
    }

    public function getAccountsTable(): string
    {
        return $this->database->getDbConnectionData()->prefix . static::FAMILY . 'accounts';
    }

    public function getRolesTable(): string
    {
        return $this->database->getDbConnectionData()->prefix . static::FAMILY . 'roles';
    }

    public function getSessionEndsTable(): string
    {
        return $this->database->getDbConnectionData()->prefix . static::FAMILY . 'session_ends';
    }

    public function getAccountRolesTable(): string
    {
        return $this->database->getDbConnectionData()->prefix . static::FAMILY . 'account_roles';
    }

    /**
     * Makes the tables that are not there yet. Changes nothing in a table that is.
     *
     * @return list<string> The tables that were made now, or that got their name now
     */
    public function install(): array
    {
        $accounts = $this->getAccountsTable();
        $roles = $this->getRolesTable();
        $accountRoles = $this->getAccountRolesTable();
        $sessionEnds = $this->getSessionEndsTable();
        $made = $this->takeOverEarlierNames([$accounts, $roles, $accountRoles, $sessionEnds]);

        $statements = [
            $accounts => "CREATE TABLE `$accounts` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `email` VARCHAR(190) NOT NULL,
                `username` VARCHAR(190) NOT NULL,
                `first_name` VARCHAR(190) NOT NULL DEFAULT '',
                `last_name` VARCHAR(190) NOT NULL DEFAULT '',
                `password` VARCHAR(255) NOT NULL DEFAULT '',
                `language` VARCHAR(12) NOT NULL DEFAULT '',
                `timezone` VARCHAR(64) NOT NULL DEFAULT '',
                `is_blocked` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `is_administrator` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `registered_on` DATETIME NOT NULL,
                `last_sign_in_on` DATETIME NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `email` (`email`),
                UNIQUE KEY `username` (`username`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            $roles => "CREATE TABLE `$roles` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `title` VARCHAR(190) NOT NULL,
                `place` VARCHAR(20) NOT NULL DEFAULT 'back_office',
                `only_own_partners` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `permissions` TEXT NULL,
                `capabilities` TEXT NULL,
                `changed_on` DATETIME NOT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            $accountRoles => "CREATE TABLE `$accountRoles` (
                `account_id` INT UNSIGNED NOT NULL,
                `role_id` INT UNSIGNED NOT NULL,
                PRIMARY KEY (`account_id`, `role_id`),
                KEY `role_id` (`role_id`),
                CONSTRAINT `{$accountRoles}_account` FOREIGN KEY (`account_id`) REFERENCES `$accounts` (`id`) ON DELETE CASCADE,
                CONSTRAINT `{$accountRoles}_role` FOREIGN KEY (`role_id`) REFERENCES `$roles` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            // No foreign key: the moment outlives nothing, and an application's own users have no row in accounts
            $sessionEnds => "CREATE TABLE `$sessionEnds` (
                `account_id` INT UNSIGNED NOT NULL,
                `ended_at` DECIMAL(16,4) NOT NULL,
                PRIMARY KEY (`account_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];

        foreach ($statements as $table => $sql) {
            if (!$this->tableExists($table)) {
                $this->getConnection()->exec($sql);
                $made[] = $table;
            }
        }

        return $made;
    }

    /**
     * The tables under the names they had before the first release get today's names, with one statement, so that
     * nobody sees half of it. Only where the earlier table is there and today's is not.
     *
     * @param list<string> $tables Today's names
     * @return list<string> Those that got their name now
     */
    protected function takeOverEarlierNames(array $tables): array
    {
        $prefix = $this->database->getDbConnectionData()->prefix;
        $renames = [];
        $renamed = [];

        foreach ($tables as $table) {
            $earlier = $prefix . static::FAMILY_BEFORE . \substr($table, \strlen($prefix . static::FAMILY));

            if ($this->tableExists($earlier) && !$this->tableExists($table)) {
                $renames[] = "`$earlier` TO `$table`";
                $renamed[] = $table;
            }
        }

        if ($renames !== []) {
            $this->getConnection()->exec('RENAME TABLE ' . \implode(', ', $renames));
        }

        return $renamed;
    }

    /**
     * Signs an account out everywhere: every session whose person signed in before this moment counts as signed
     * out (SignedIn asks getSessionsEndedAt()).
     */
    public function endSessions(int $accountId): void
    {
        if ($accountId <= 0) {
            return;
        }

        $moment = \number_format(\microtime(true), 4, '.', '');
        $this->run('REPLACE INTO `' . $this->getSessionEndsTable() . '` (`account_id`, `ended_at`) VALUES (?, ?)', [$accountId, $moment]);
        $this->sessionEnds[$accountId] = (float) $moment;
    }

    /**
     * @return float The moment the account was last signed out everywhere, as a Unix time; 0.0 for never
     */
    public function getSessionsEndedAt(int $accountId): float
    {
        if (!isset($this->sessionEnds[$accountId])) {
            $row = $this->run('SELECT `ended_at` FROM `' . $this->getSessionEndsTable() . '` WHERE `account_id` = ?', [$accountId])->fetch(PDO::FETCH_ASSOC);
            $this->sessionEnds[$accountId] = \is_array($row) ? Value::float($row['ended_at']) : 0.0;
        }

        return $this->sessionEnds[$accountId];
    }

    /**
     * Takes the moment away again, for an account that is gone.
     */
    public function forgetSessionEnd(int $accountId): void
    {
        $this->run('DELETE FROM `' . $this->getSessionEndsTable() . '` WHERE `account_id` = ?', [$accountId]);
        unset($this->sessionEnds[$accountId]);
    }

    public function isInstalled(): bool
    {
        return $this->tableExists($this->getAccountsTable());
    }

    /**
     * @return AccountRow|null The row of the account, with `id` as a number
     */
    public function find(int $accountId): ?array
    {
        if ($accountId <= 0) {
            return null;
        }

        if (!\array_key_exists($accountId, $this->accounts)) {
            $this->accounts[$accountId] = $this->fetchAccount('`id` = ?', [$accountId]);
        }

        return $this->accounts[$accountId];
    }

    /**
     * @return AccountRow|null
     */
    public function findByEmail(string $email): ?array
    {
        $email = \trim($email);

        return ($email === '') ? null : $this->remember($this->fetchAccount('`email` = ?', [$email]));
    }

    /**
     * The account that signs in with a name. People sign in with their address too.
     *
     * @return AccountRow|null
     */
    public function findBySignInName(string $name): ?array
    {
        $name = \trim($name);

        if ($name === '') {
            return null;
        }

        return $this->remember($this->fetchAccount('`username` = ?', [$name])) ?? $this->findByEmail($name);
    }

    /**
     * The accounts that are not blocked and whose name, sign-in name or address contains a term, by name.
     *
     * @return list<AccountRow>
     */
    public function search(string $term, int $limit = 30): array
    {
        $table = $this->getAccountsTable();
        $limit = \max(1, \min(500, $limit));
        $where = '`is_blocked` = 0';
        $values = [];

        if (\trim($term) !== '') {
            $like = '%' . \addcslashes(\trim($term), '%_\\') . '%';
            $where .= " AND (CONCAT(`first_name`, ' ', `last_name`) LIKE ? OR `username` LIKE ? OR `email` LIKE ?)";
            $values = [$like, $like, $like];
        }

        return \array_map($this->toAccount(...), $this->fetchAll("SELECT * FROM `$table` WHERE $where ORDER BY `first_name`, `last_name`, `id` LIMIT $limit", $values));
    }

    /**
     * @return list<int>
     */
    public function getAllIds(): array
    {
        $table = $this->getAccountsTable();

        return \array_map(Value::int(...), \array_column($this->fetchAll("SELECT `id` FROM `$table` ORDER BY `id`"), 'id'));
    }

    /**
     * @return list<AccountRow> Every account, by name
     */
    public function getAll(): array
    {
        $table = $this->getAccountsTable();

        return \array_map($this->toAccount(...), $this->fetchAll("SELECT * FROM `$table` ORDER BY `first_name`, `last_name`, `id`"));
    }

    /**
     * @param array<string, mixed> $values Columns of the accounts table; `password` already hashed
     * @return int The new account
     */
    public function add(array $values): int
    {
        $values += ['username' => $values['email'] ?? '', 'registered_on' => \gmdate('Y-m-d H:i:s')];
        $table = $this->getAccountsTable();
        $columns = \array_keys($values);

        $sql = "INSERT INTO `$table` (`" . \implode('`, `', $columns) . '`) VALUES (' . \implode(', ', \array_fill(0, \count($columns), '?')) . ')';
        $this->run($sql, \array_values($values));

        return (int) $this->getConnection()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $values Columns of the accounts table to change
     */
    public function change(int $accountId, array $values): void
    {
        if ($values === []) {
            return;
        }

        $table = $this->getAccountsTable();
        $sets = \array_map(static fn (string $column): string => "`$column` = ?", \array_keys($values));

        $this->run("UPDATE `$table` SET " . \implode(', ', $sets) . ' WHERE `id` = ?', [...\array_values($values), $accountId]);
        unset($this->accounts[$accountId]);
    }

    /**
     * Takes an account away, with the roles it had. Tell CBX afterwards: AccountEvents::deleted().
     */
    public function remove(int $accountId): void
    {
        $this->run('DELETE FROM `' . $this->getAccountRolesTable() . '` WHERE `account_id` = ?', [$accountId]);
        $this->run('DELETE FROM `' . $this->getAccountsTable() . '` WHERE `id` = ?', [$accountId]);
        $this->forgetSessionEnd($accountId);
        unset($this->accounts[$accountId]);
        $this->roles = null;
    }

    /**
     * @return array<int, RoleRow> Every role by its id: id, title, place, only_own_partners, permissions
     *         and capabilities as lists, changed_on, people (how many accounts have it)
     */
    public function getRoles(): array
    {
        if ($this->roles !== null) {
            return $this->roles;
        }

        $roles = $this->getRolesTable();
        $accountRoles = $this->getAccountRolesTable();
        $this->roles = [];

        $rows = $this->fetchAll("SELECT r.*, (SELECT COUNT(*) FROM `$accountRoles` ar WHERE ar.`role_id` = r.`id`) AS `people` FROM `$roles` r ORDER BY r.`title`, r.`id`");

        foreach ($rows as $row) {
            $role = $this->toRole($row);
            $this->roles[$role['id']] = $role;
        }

        return $this->roles;
    }

    public function addRole(string $title, string $place, bool $onlyOwnPartners): int
    {
        $table = $this->getRolesTable();

        $this->run(
            "INSERT INTO `$table` (`title`, `place`, `only_own_partners`, `permissions`, `capabilities`, `changed_on`) VALUES (?, ?, ?, '[]', '[]', ?)",
            [$title, $place, (int) $onlyOwnPartners, \gmdate('Y-m-d H:i:s')]
        );
        $this->roles = null;

        return (int) $this->getConnection()->lastInsertId();
    }

    /**
     * @param array{title?: string, permissions?: list<string>, capabilities?: list<string>, place?: string, only_own_partners?: bool|int} $values
     *        title, permissions (a list), capabilities (a list), place, only_own_partners
     */
    public function changeRole(int $roleId, array $values): void
    {
        foreach (['permissions', 'capabilities'] as $list) {
            if (isset($values[$list]) && \is_array($values[$list])) {
                $values[$list] = \json_encode(\array_values(\array_unique($values[$list])), JSON_THROW_ON_ERROR);
            }
        }

        $values['changed_on'] = \gmdate('Y-m-d H:i:s');
        $table = $this->getRolesTable();
        $sets = \array_map(static fn (string $column): string => "`$column` = ?", \array_keys($values));

        $this->run("UPDATE `$table` SET " . \implode(', ', $sets) . ' WHERE `id` = ?', [...\array_values($values), $roleId]);
        $this->roles = null;
    }

    /**
     * @return list<int> The roles of an account
     */
    public function getRoleIdsOf(int $accountId): array
    {
        if (!isset($this->roleIds[$accountId])) {
            $table = $this->getAccountRolesTable();
            $rows = $this->fetchAll("SELECT `role_id` FROM `$table` WHERE `account_id` = ? ORDER BY `role_id`", [$accountId]);
            $this->roleIds[$accountId] = \array_map(Value::int(...), \array_column($rows, 'role_id'));
        }

        return $this->roleIds[$accountId];
    }

    /**
     * Gives an account exactly these roles.
     *
     * @param list<int> $roleIds
     */
    public function setRoleIdsOf(int $accountId, array $roleIds): void
    {
        $table = $this->getAccountRolesTable();
        $known = \array_keys($this->getRoles());
        $roleIds = \array_values(\array_unique(\array_intersect(\array_map(intval(...), $roleIds), $known)));

        $connection = $this->getConnection();
        $connection->beginTransaction();

        try {
            $this->run("DELETE FROM `$table` WHERE `account_id` = ?", [$accountId]);

            foreach ($roleIds as $roleId) {
                $this->run("INSERT INTO `$table` (`account_id`, `role_id`) VALUES (?, ?)", [$accountId, $roleId]);
            }

            $connection->commit();
        } catch (\Throwable $problem) {
            $connection->rollBack();

            throw $problem;
        }

        unset($this->roleIds[$accountId]);
        $this->roles = null;
    }

    /**
     * @param array<int|string> $roleIds
     * @return list<int> The accounts that have one of these roles
     */
    public function getAccountIdsOfRoles(array $roleIds): array
    {
        $roleIds = \array_values(\array_unique(\array_map(intval(...), $roleIds)));

        if ($roleIds === []) {
            return [];
        }

        $table = $this->getAccountRolesTable();
        $marks = \implode(', ', \array_fill(0, \count($roleIds), '?'));
        $rows = $this->fetchAll("SELECT DISTINCT `account_id` FROM `$table` WHERE `role_id` IN ($marks) ORDER BY `account_id`", $roleIds);

        return \array_map(Value::int(...), \array_column($rows, 'account_id'));
    }

    /**
     * @return list<int> The accounts that may do everything
     */
    public function getAdministratorIds(): array
    {
        $table = $this->getAccountsTable();

        return \array_map(Value::int(...), \array_column($this->fetchAll("SELECT `id` FROM `$table` WHERE `is_administrator` = 1 ORDER BY `id`"), 'id'));
    }

    /**
     * The person's own name, '' when the account has none. This is what CBX is told: a sign-in name in a name's
     * place would be written into the customer's addresses.
     *
     * @param AccountRow|array{} $account [] for an account that is not there
     */
    public function getRealNameOf(array $account): string
    {
        return \trim(($account['first_name'] ?? '') . ' ' . ($account['last_name'] ?? ''));
    }

    /**
     * The person's name as it is shown: first and last name, else the name they sign in with.
     *
     * @param AccountRow|array{} $account [] for an account that is not there
     */
    public function getNameOf(array $account): string
    {
        $name = $this->getRealNameOf($account);

        return ($name !== '') ? $name : (string) ($account['username'] ?? '');
    }

    protected function getConnection(): PDO
    {
        if ($this->connection === null) {
            $access = $this->database->getDbConnectionData();
            $dsn = 'mysql:dbname=' . $access->database . ';charset=utf8mb4;';
            $dsn .= ($access->socket !== null && $access->socket !== '') ? 'unix_socket=' . $access->socket : 'host=' . $access->hostname . (($access->port !== null) ? ';port=' . $access->port : '');

            $this->connection = new PDO($dsn, $access->username, $access->password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ] + $this->getTlsOptions($access->tls));
            $this->connection->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+00:00'");
        }

        return $this->connection;
    }

    /**
     * Whether the accounts' own connection to the database is an encrypted one: for a check of the installation.
     */
    public function isConnectionEncrypted(): bool
    {
        $statement = $this->getConnection()->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'");
        $status = ($statement !== false) ? $statement->fetch(PDO::FETCH_NUM) : false;

        return \is_array($status) && \is_string($status[1] ?? null) && $status[1] !== '';
    }

    /**
     * PDO's options for an encrypted connection, the same one CBX's own connection has (`cbx.database_tls`, the
     * `ssl_*` options of the database's address): the accounts are in the same database.
     *
     * @return array<int, bool|string> Empty for a connection as the server and PHP agree on it
     */
    protected function getTlsOptions(?DatabaseTls $tls): array
    {
        if ($tls === null) {
            return [];
        }

        // PHP 8.4 has the constants in Pdo\Mysql and 8.5 deprecates PDO's; before 8.4 there are only PDO's
        $name = static fn (string $short): int => Value::int(\defined('Pdo\Mysql::ATTR_' . $short) ? \constant('Pdo\Mysql::ATTR_' . $short) : \constant('PDO::MYSQL_ATTR_' . $short));
        $options = [];

        foreach (['SSL_CA' => $tls->caFile, 'SSL_CERT' => $tls->certificateFile, 'SSL_KEY' => $tls->keyFile] as $short => $file) {
            if ($file !== null && $file !== '') {
                $options[$name($short)] = $file;
            }
        }

        if ($options === []) {
            // PDO encrypts only when one of the files or the ciphers is named: OpenSSL's own list of ciphers, then
            $options[$name('SSL_CIPHER')] = 'DEFAULT';
        }

        return $options + [$name('SSL_VERIFY_SERVER_CERT') => $tls->verify];
    }

    protected function tableExists(string $table): bool
    {
        $statement = $this->getConnection()->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        $statement->execute([$table]);

        return $statement->fetchAll() !== [];
    }

    /**
     * @param list<mixed> $values
     * @return AccountRow|null
     */
    protected function fetchAccount(string $where, array $values): ?array
    {
        $table = $this->getAccountsTable();
        $rows = $this->fetchAll("SELECT * FROM `$table` WHERE $where LIMIT 1", $values);

        if ($rows === []) {
            return null;
        }

        return $this->toAccount($rows[0]);
    }

    /**
     * A row of the accounts table with every column of the bundle in its type: numbers as numbers, texts as
     * texts, the last sign-in as a text or null. Columns an application added stay as they are.
     *
     * @param array<string, mixed> $row
     * @return AccountRow
     */
    protected function toAccount(array $row): array
    {
        $row['id'] = Value::int($row['id'] ?? null);

        foreach (['email', 'username', 'first_name', 'last_name', 'password', 'language', 'timezone', 'registered_on'] as $column) {
            $row[$column] = Value::text($row[$column] ?? null);
        }

        $row['is_blocked'] = Value::int($row['is_blocked'] ?? null);
        $row['is_administrator'] = Value::int($row['is_administrator'] ?? null);
        $row['last_sign_in_on'] = isset($row['last_sign_in_on']) ? Value::text($row['last_sign_in_on']) : null;

        return $row;
    }

    /**
     * A row of the roles table with how many people have the role, each value in its type; permissions and
     * capabilities as lists.
     *
     * @param array<string, mixed> $row
     * @return RoleRow
     */
    protected function toRole(array $row): array
    {
        $row['id'] = Value::int($row['id'] ?? null);
        $row['title'] = Value::text($row['title'] ?? null);
        $row['place'] = Value::text($row['place'] ?? null);
        $row['people'] = Value::int($row['people'] ?? null);
        $row['only_own_partners'] = (bool) ($row['only_own_partners'] ?? false);
        $row['permissions'] = $this->toList($row['permissions'] ?? null);
        $row['capabilities'] = $this->toList($row['capabilities'] ?? null);
        $row['changed_on'] = Value::text($row['changed_on'] ?? null);

        return $row;
    }

    /**
     * @param AccountRow|null $account
     * @return AccountRow|null
     */
    protected function remember(?array $account): ?array
    {
        if ($account !== null) {
            $this->accounts[(int) $account['id']] = $account;
        }

        return $account;
    }

    /**
     * @param list<mixed> $values
     * @return list<array<string, mixed>>
     */
    protected function fetchAll(string $sql, array $values = []): array
    {
        // PDO says "array": the rows are by column name, as the connection is told to fetch them (getConnection())
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->run($sql, $values)->fetchAll();

        return $rows;
    }

    /**
     * @param list<mixed> $values
     */
    protected function run(string $sql, array $values = []): \PDOStatement
    {
        try {
            $statement = $this->getConnection()->prepare($sql);
            $statement->execute($values);
        } catch (\PDOException $problem) {
            // The tables are made when they are first missed: CBX's own updates ask for roles before anybody ran
            // cbx:host:install, and a deployment that forgot the command still works
            if ($problem->getCode() !== '42S02' || $this->install() === []) {
                throw $problem;
            }

            $statement = $this->getConnection()->prepare($sql);
            $statement->execute($values);
        }

        return $statement;
    }

    /**
     * @return list<string>
     */
    protected function toList(mixed $json): array
    {
        $list = \is_string($json) ? \json_decode($json, true) : null;

        return \is_array($list) ? \array_values(\array_filter($list, \is_string(...))) : [];
    }
}
