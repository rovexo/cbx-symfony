<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Host;

use Rovexo\CbxCore\Framework\Platform\DatabaseAccess;
use Rovexo\CbxCore\Framework\Platform\DatabaseCredentials;
use Rovexo\CbxCore\Framework\Platform\DatabaseTls;
use RuntimeException;

/**
 * Where the database of CBX is: `cbx.database_url`, by default the application's own `DATABASE_URL`.
 *
 * CBX opens a connection of its own with these values. It does not see what the application has not committed, and
 * a transaction of the application does not cover what CBX writes.
 */
class SymfonyDatabaseAccess implements DatabaseAccess
{
    public function __construct(protected HostConfig $config)
    {
    }

    public function getDbConnectionData(): DatabaseCredentials
    {
        $url = \parse_url($this->config->databaseUrl);

        if (!\is_array($url) || !\in_array(\strtolower($url['scheme'] ?? ''), ['mysql', 'mysqli', 'mysql2', 'pdo-mysql', 'pdo_mysql', 'mariadb'], true)) {
            // Not the address itself: it holds the password
            throw new RuntimeException('CBX needs a MySQL or MariaDB database. Set cbx.database_url (by default the DATABASE_URL of the application) to an address that begins with mysql://.');
        }

        \parse_str($url['query'] ?? '', $options);
        $socket = $options['unix_socket'] ?? $options['socket'] ?? null;

        return new DatabaseCredentials(
            \rawurldecode($url['host'] ?? 'localhost'),
            \rawurldecode($url['user'] ?? ''),
            \rawurldecode($url['pass'] ?? ''),
            \rawurldecode(\ltrim($url['path'] ?? '', '/')),
            $this->config->tablePrefix,
            isset($url['port']) ? (int) $url['port'] : null,
            \is_string($socket) ? $socket : null,
            $this->getTls($options),
        );
    }

    /**
     * An encrypted connection, from `cbx.database_tls` and from the address's own options. The options are named as
     * Doctrine's mysqli driver names them (ssl_ca, ssl_cert, ssl_key); `ssl_verify=0` is the bundle's own.
     *
     * @param array<array-key, mixed> $options The query of the database's address
     * @return DatabaseTls|null null: as the server and PHP agree on it, as before
     */
    protected function getTls(array $options): ?DatabaseTls
    {
        $set = $this->config->databaseTls;
        $text = static fn (mixed $value): ?string => (\is_string($value) && $value !== '') ? $value : null;

        $caFile = $text($set['ca_file'] ?? null) ?? $text($options['ssl_ca'] ?? null);
        $certificateFile = $text($set['certificate_file'] ?? null) ?? $text($options['ssl_cert'] ?? null);
        $keyFile = $text($set['key_file'] ?? null) ?? $text($options['ssl_key'] ?? null);
        $verify = ($set['verify'] ?? true) !== false && !\in_array($options['ssl_verify'] ?? '1', ['0', 'false', 'no'], true);
        $enabled = $set['enabled'] ?? null;

        // Off when it says so; on when it says so or when anything about it is given
        if ($enabled === false || ($enabled !== true && $caFile === null && $certificateFile === null && $keyFile === null && !isset($options['ssl_verify']))) {
            return null;
        }

        return new DatabaseTls($caFile, $verify, $certificateFile, $keyFile);
    }
}
