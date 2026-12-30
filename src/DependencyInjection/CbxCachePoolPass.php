<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\DependencyInjection;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

/**
 * Where `cbx.cache_pool` names a pool: says in words of the setting what is missing, before the container says it
 * in words of a service nobody has heard of.
 */
class CbxCachePoolPass implements CompilerPassInterface
{
    public const SETTING = 'cbx.cache_pool';

    public const LOCKS = 'lock.factory';

    public function process(ContainerBuilder $container): void
    {
        $pool = $container->hasParameter(static::SETTING) ? $container->getParameter(static::SETTING) : '';

        if (!\is_string($pool) || $pool === '') {
            return;
        }

        if (!$container->has($pool)) {
            throw new LogicException(\sprintf("cbx.cache_pool names '%s', and the application has no such cache pool. Name one from framework.cache.pools, or cache.app.", $pool));
        }

        $class = $container->findDefinition($pool)->getClass();

        if (\is_string($class) && \class_exists($class) && !\is_a($class, CacheItemPoolInterface::class, true)) {
            throw new LogicException(\sprintf("cbx.cache_pool names '%s', which is no cache pool (%s).", $pool, $class));
        }

        if (!$container->has(static::LOCKS)) {
            throw new LogicException("cbx.cache_pool needs Symfony's locks: composer require symfony/lock, and set framework.lock (with several web servers to a store they share).");
        }
    }
}
