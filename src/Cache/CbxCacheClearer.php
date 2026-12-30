<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Cache;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Cache\CachePurge;
use Rovexo\CbxSymfony\Log\CbxLog;
use Rovexo\CbxSymfony\Start;
use Symfony\Component\HttpKernel\CacheClearer\CacheClearerInterface;

/**
 * `bin/console cache:clear` empties CBX's own caches too (calculations, texts, product and price data), as
 * `configbox:cache:clear` does. They are data caches and fill again by themselves.
 *
 * Where CBX cannot start (a build step without a database, before the first `cbx:host:install`) nothing is emptied
 * and nothing fails: Symfony's cache is cleared all the same.
 */
class CbxCacheClearer implements CacheClearerInterface
{
    public function __construct(protected Start $start, protected CbxLog $log)
    {
    }

    public function clear(string $cacheDir): void
    {
        try {
            $this->start->cbx();

            if (!Cbx::get(CachePurge::class)->purge()) {
                $this->log->warning("CBX's own cache could not be emptied with cache:clear. Try bin/console configbox:cache:clear.");
            }
        } catch (\Throwable $problem) {
            $this->log->info("CBX's own cache was not emptied with cache:clear, because CBX could not start: " . $problem->getMessage());
        }
    }
}
