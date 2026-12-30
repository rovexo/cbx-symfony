<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\DependencyInjection;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The panel in Symfony's profiler is there only where the application has the profiler: without it nothing reads
 * CBX's figures, and Start does not gather them at the end of every request.
 */
class CbxProfilerPass implements CompilerPassInterface
{
    public const PROFILER = 'profiler';

    /** The bundle's services that are only for the profiler */
    public const SERVICES = ['cbx.profiler.collector', 'cbx.profiler.figures'];

    public function process(ContainerBuilder $container): void
    {
        if ($container->has(static::PROFILER)) {
            return;
        }

        foreach (static::SERVICES as $id) {
            if ($container->hasDefinition($id)) {
                $container->removeDefinition($id);
            }
        }

        foreach ($container->getAliases() as $alias => $target) {
            if (\in_array((string) $target, static::SERVICES, true)) {
                $container->removeAlias($alias);
            }
        }
    }
}
