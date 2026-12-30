<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Doctrine;

use Rovexo\CbxSymfony\Accounts\AccountStore;
use Rovexo\CbxSymfony\Host\HostConfig;

/**
 * Keeps the tables of CBX out of Doctrine's schema tools.
 *
 * CBX's tables are in the application's database by default, and CBX looks after them itself (`cbx:host:install`
 * runs its updates). Doctrine knows no entity for them: `doctrine:schema:update`, `doctrine:schema:validate` and
 * `doctrine:migrations:diff` would list every one as a table to drop. Doctrine asks each filter with the tag
 * `doctrine.dbal.schema_filter` whether a table is its business; this one says no for CBX's.
 *
 * It is registered for Doctrine's default connection (config/services.php). An application that keeps CBX in a
 * database of its own, or wants to see the tables, switches it off with `cbx.doctrine_schema_filter: false`.
 */
class CbxTablesFilter
{
    /** The beginnings of CBX's table names, after the prefix: today's, and the two from before 4.0 that an update still meets. */
    public const FAMILIES = ['cbx_', 'configbox_', 'cbcheckout_', AccountStore::FAMILY];

    public function __construct(protected HostConfig $config)
    {
    }

    /**
     * @param mixed $asset A table's name, or Doctrine's object for a table or a sequence
     * @return bool True: Doctrine looks after it. False: it is CBX's.
     */
    public function __invoke(mixed $asset): bool
    {
        $name = $this->getPlainName($asset);

        if ($name === '') {
            return true;
        }

        foreach ($this->getBeginnings() as $beginning) {
            if (\str_starts_with($name, $beginning)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string> Lower case
     */
    protected function getBeginnings(): array
    {
        $prefix = \strtolower($this->config->tablePrefix);

        return \array_values(\array_map(static fn (string $family): string => $prefix . $family, static::FAMILIES));
    }

    /**
     * The name as the database has it: without the schema in front, without quotes, in lower case.
     */
    protected function getPlainName(mixed $asset): string
    {
        if (\is_object($asset)) {
            $asset = \method_exists($asset, 'getName') ? $asset->getName() : '';
        }

        if (!\is_string($asset)) {
            return '';
        }

        $dot = \strrpos($asset, '.');
        $name = ($dot === false) ? $asset : \substr($asset, $dot + 1);

        return \strtolower(\trim($name, '`"[] '));
    }
}
