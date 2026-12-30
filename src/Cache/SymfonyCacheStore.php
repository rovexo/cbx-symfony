<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Cache;

use Psr\Cache\CacheItemPoolInterface;
use Rovexo\CbxCore\Framework\Cache\CacheStore;
use Rovexo\CbxSymfony\Host\HostConfig;
use Rovexo\CbxSymfony\Host\SymfonyServices;
use RuntimeException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\SharedLockInterface;

/**
 * CBX's cache in a cache pool of the application (`cbx.cache_pool`, for example `cache.app` or a pool on Redis), in
 * the place of the files below var/cbx/cache. For several web servers, or a disk that does not last.
 *
 * - A pool takes no `@` and no long keys: an entry is kept under a hash of its key.
 * - A pool cannot list its entries by the start of their keys, so deleteAllBut() does nothing. After a purge nobody
 *   asks for the old entries again, and they end by themselves after LIFETIME.
 * - Locks are Symfony's (symfony/lock): CBX's cache counts on a lock being given to exactly one asker, which a pool
 *   cannot promise. The application names the lock's store (`framework.lock`); for several web servers it has to be
 *   one they share.
 */
class SymfonyCacheStore implements CacheStore
{
    /** Seconds an entry is kept that nobody deletes: 30 days */
    public const LIFETIME = 2592000;

    /** In front of an entry's key and of a lock's name: the two never meet */
    public const ENTRY_PREFIX = 'cbx.';

    public const LOCK_PREFIX = 'cbx-cache-lock-';

    /** @var array<string, SharedLockInterface> The locks this request holds, by CBX's key */
    protected array $held = [];

    public function __construct(protected SymfonyServices $symfony, protected HostConfig $config)
    {
    }

    public function read(string $key): ?string
    {
        $item = $this->getPool()->getItem($this->toPoolKey($key));
        $data = $item->isHit() ? $item->get() : null;

        return \is_string($data) ? $data : null;
    }

    public function write(string $key, string $data): bool
    {
        $pool = $this->getPool();
        $item = $pool->getItem($this->toPoolKey($key));
        $item->set($data);
        $item->expiresAfter(static::LIFETIME);

        return $pool->save($item);
    }

    public function has(string $key): bool
    {
        return $this->getPool()->hasItem($this->toPoolKey($key));
    }

    public function delete(string $key): void
    {
        $this->getPool()->deleteItem($this->toPoolKey($key));
    }

    public function deleteAllBut(string $parent, string $keep): void
    {
        // Nothing: see the class's own words
    }

    public function lock(string $key, int $seconds): bool
    {
        if (isset($this->held[$key])) {
            return false;
        }

        $lock = $this->getLocks()->createLock(static::LOCK_PREFIX . $this->toHash($key), (float) \max(1, $seconds), false);

        if (!$lock->acquire(false)) {
            return false;
        }

        $this->held[$key] = $lock;

        return true;
    }

    public function unlock(string $key): void
    {
        if (isset($this->held[$key])) {
            $this->held[$key]->release();
            unset($this->held[$key]);
        }
    }

    /**
     * @return string The key an entry has in the pool
     */
    protected function toPoolKey(string $key): string
    {
        return static::ENTRY_PREFIX . $this->toHash($key);
    }

    protected function toHash(string $key): string
    {
        return \hash('xxh128', $key);
    }

    protected function getPool(): CacheItemPoolInterface
    {
        $pool = $this->symfony->has($this->config->cachePool) ? $this->symfony->get($this->config->cachePool) : null;

        if (!$pool instanceof CacheItemPoolInterface) {
            throw new RuntimeException(\sprintf("cbx.cache_pool names '%s', which is no cache pool of the application.", $this->config->cachePool));
        }

        return $pool;
    }

    protected function getLocks(): LockFactory
    {
        $locks = $this->symfony->has('lock.factory') ? $this->symfony->get('lock.factory') : null;

        if (!$locks instanceof LockFactory) {
            throw new RuntimeException("CBX's cache in a pool of the application (cbx.cache_pool) needs Symfony's locks: composer require symfony/lock, and framework.lock in the configuration.");
        }

        return $locks;
    }
}
