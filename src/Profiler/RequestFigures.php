<?php

declare(strict_types=1);

namespace Rovexo\CbxSymfony\Profiler;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Cache\CacheStore;
use Rovexo\CbxCore\Framework\Platform\HostEvents;
use Rovexo\CbxCore\Framework\Platform\HostLog;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;
use Rovexo\CbxCore\Framework\Session\Session;
use Rovexo\CbxSymfony\Host\SymfonyHostEvents;
use Rovexo\CbxSymfony\Host\SymfonyHostLog;
use Rovexo\CbxSymfony\Support\Value;
use Symfony\Contracts\Service\ResetInterface;

/**
 * What CBX did in a request, for the panel in Symfony's profiler (CbxDataCollector): the events it fired, the lines
 * it logged, its statements to the database. Only a service where the application has the profiler.
 *
 * It reads what CBX's own services counted and makes none: a request that never asked for CBX's session has no
 * session afterwards either. Start::endRequest() calls keep() after CBX's work that follows the answer (the mails
 * of an order) and before CBX forgets the request, which is the last moment the figures are there.
 *
 * The statements with their callers and times are CBX's own list, which it keeps while the store's setting
 * "Enable profiling for selection XHR calls" is on (Settings, "Analysis and Debugging"); without it there is their
 * number alone.
 *
 * @phpstan-type Statement array{time: float, sql: string}
 * @phpstan-type Caller array{caller: string, count: int, time: float, statements: list<Statement>}
 * @phpstan-type Figures array{
 *     events: list<array{name: string, times: int, heard: int}>,
 *     log: list<array{channel: string, level: string, lines: int}>,
 *     queries: array{count: int, time: float|null, callers: list<Caller>},
 *     services: int,
 *     session: bool,
 *     cache: string,
 * }
 */
class RequestFigures implements ResetInterface
{
    /** The statements shown for one caller, and the letters of one statement: the rest is counted, not kept */
    public const STATEMENTS_PER_CALLER = 25;

    public const STATEMENT_LENGTH = 4000;

    /** The callers shown, the slowest first */
    public const CALLERS = 150;

    /** @var Figures|null */
    protected ?array $kept = null;

    /**
     * Reads the figures as they are now and holds them until reset().
     */
    public function keep(): void
    {
        $this->kept = $this->read();
    }

    /**
     * @return Figures|null null: nothing was kept since the last reset() (CBX had no part in the request, or the
     *                      request has not ended)
     */
    public function getKept(): ?array
    {
        return $this->kept;
    }

    public function reset(): void
    {
        $this->kept = null;
    }

    /**
     * @return Figures
     */
    public function read(): array
    {
        return $this->readFrom(Cbx::container()->getSharedReference());
    }

    /**
     * @param array<array-key, mixed> $made The services CBX made in this request, by their names
     * @return Figures
     */
    protected function readFrom(array $made): array
    {
        $store = $made[CacheStore::class] ?? null;

        return [
            'events' => $this->readEvents($made[HostEvents::class] ?? null),
            'log' => $this->readLog($made[HostLog::class] ?? null),
            'queries' => $this->readQueries($made[LegacyPlatform::class] ?? null),
            'services' => \count($made),
            'session' => ($made[Session::class] ?? null) instanceof Session,
            'cache' => \is_object($store) ? $store::class : '',
        ];
    }

    /**
     * @return list<array{name: string, times: int, heard: int}> In the order CBX fired them first
     */
    protected function readEvents(mixed $events): array
    {
        if (!$events instanceof SymfonyHostEvents) {
            return [];
        }

        $heard = $events->getHeard();
        $list = [];

        foreach (\array_count_values($events->getFired()) as $name => $times) {
            $list[] = ['name' => (string) $name, 'times' => $times, 'heard' => $heard[$name] ?? 0];
        }

        return $list;
    }

    /**
     * @return list<array{channel: string, level: string, lines: int}>
     */
    protected function readLog(mixed $log): array
    {
        if (!$log instanceof SymfonyHostLog) {
            return [];
        }

        $list = [];

        foreach ($log->getCounts() as $channel => $levels) {
            foreach ($levels as $level => $lines) {
                $list[] = ['channel' => (string) $channel, 'level' => (string) $level, 'lines' => $lines];
            }
        }

        return $list;
    }

    /**
     * CBX's database class from before its interfaces counts the statements, and lists them with caller and time
     * while the store's profiling is on. A component whose connection is another class has no figures here.
     *
     * @return array{count: int, time: float|null, callers: list<Caller>}
     */
    protected function readQueries(mixed $platform): array
    {
        $none = ['count' => 0, 'time' => null, 'callers' => []];
        $database = ($platform instanceof LegacyPlatform) ? $platform->objectOrNull('getDb') : null;

        if ($database === null || !\is_callable([$database, 'getQueryCount']) || !\is_callable([$database, 'getQueryList'])) {
            return $none;
        }

        $listed = $database->getQueryList();
        $callers = \is_array($listed) ? $this->readCallers($listed) : [];

        return [
            'count' => Value::int($database->getQueryCount()),
            'time' => ($callers === []) ? null : \array_sum(\array_column($callers, 'time')),
            'callers' => \array_slice($callers, 0, static::CALLERS),
        ];
    }

    /**
     * @param array<array-key, mixed> $listed CBX's list: a key per caller => its statements, each with `time` (ms),
     *                                        `query` and `caller`
     * @return list<Caller> The slowest caller first
     */
    protected function readCallers(array $listed): array
    {
        $callers = [];

        foreach ($listed as $items) {
            if (!\is_array($items) || $items === []) {
                continue;
            }

            $statements = [];
            $time = 0.0;
            $caller = '';

            foreach ($items as $item) {
                if (!\is_array($item)) {
                    continue;
                }

                $caller = Value::text($item['caller'] ?? $caller);
                $time += Value::float($item['time'] ?? 0);

                if (\count($statements) < static::STATEMENTS_PER_CALLER) {
                    $statements[] = [
                        'time' => Value::float($item['time'] ?? 0),
                        'sql' => \mb_strimwidth(\trim(Value::text($item['query'] ?? '')), 0, static::STATEMENT_LENGTH, ' ...'),
                    ];
                }
            }

            $callers[] = ['caller' => $caller, 'count' => \count($items), 'time' => $time, 'statements' => $statements];
        }

        \usort($callers, static fn (array $one, array $other): int => $other['time'] <=> $one['time']);

        return $callers;
    }
}
