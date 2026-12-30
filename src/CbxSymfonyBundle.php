<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony;

/**
 * The bundle under the name Symfony Flex looks for.
 *
 * After `composer require rovexo/cbx-symfony`, Flex writes a bundle into `config/bundles.php` by itself when it
 * finds a class named after the package's namespace: `Rovexo\CbxSymfony\CbxSymfonyBundle`. This is that class,
 * so that nobody has to write the line by hand. It is CbxBundle in everything: the same name (`CbxBundle`, so
 * the templates stay `@Cbx/...`), the same configuration (`cbx`), the same folder.
 *
 * An application without Flex, or one that registered `CbxBundle` itself, uses that class. Register one of the
 * two, never both.
 */
class CbxSymfonyBundle extends CbxBundle
{
    protected string $name = 'CbxBundle';
}
