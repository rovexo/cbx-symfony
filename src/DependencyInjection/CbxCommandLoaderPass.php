<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\DependencyInjection;

use Rovexo\CbxSymfony\Console\CbxCommandLoader;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Puts CBX's commands in front of the console's loader of commands (CbxCommandLoader). The console's loader is
 * made by a compiler pass of the framework itself, so it cannot be decorated in the services' configuration.
 */
class CbxCommandLoaderPass implements CompilerPassInterface
{
    public const LOADER = 'console.command_loader';

    public const APPLICATIONS_LOADER = 'cbx.console.applications_command_loader';

    public const HOST = 'cbx.host';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(static::LOADER) || !$container->hasDefinition(static::HOST)) {
            return;
        }

        $container->setDefinition(static::APPLICATIONS_LOADER, $container->getDefinition(static::LOADER));

        $container->register(static::LOADER, CbxCommandLoader::class)
            ->setPublic(true)
            ->addTag('container.no_preload')
            ->setArguments([new Reference(static::APPLICATIONS_LOADER), new Reference(static::HOST)]);
    }
}
