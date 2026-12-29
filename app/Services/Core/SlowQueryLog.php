<?php

declare(strict_types=1);

namespace App\Services\Core;

use App\DTOs\SlowQuery;
use Carbon\CarbonInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Log;
use SplFileObject;

/**
 * Keeps slow queries in their own daily log file and reads a day back, grouped by query.
 *
 * It uses a file, not the cache or the database: it runs inside a query listener, where another query would call it
 * again. Bindings are left out because they hold visitors' IP addresses and searches.
 */
final readonly class SlowQueryLog
{
    private const string CHANNEL = 'slow-query';

    public function record(QueryExecuted $event): void
    {
        Log::channel(self::CHANNEL)->warning($this->shapeOf($event->sql), ['ms' => $event->time]);
    }

    /**
     * @return list<SlowQuery> Slowest first.
     */
    public function forDay(CarbonInterface $day): array
    {
        $timings = [];

        foreach ($this->entries($day) as [$sql, $milliseconds]) {
            $timings[$sql][] = $milliseconds;
        }

        $queries = [];

        foreach ($timings as $sql => $milliseconds) {
            $queries[] = new SlowQuery((string) $sql, count($milliseconds), max($milliseconds));
        }

        usort($queries, static fn (SlowQuery $a, SlowQuery $b): int => $b->slowestMs <=> $a->slowestMs);

        return $queries;
    }

    /**
     * The query with "in (?, ?, ?)" shortened, so the same query with a longer list counts as one.
     */
    private function shapeOf(string $sql): string
    {
        return (string) preg_replace('/\(\?(?:, \?)+\)/', '(?, ...)', $sql);
    }

    /**
     * @return iterable<array{string, float}>
     */
    private function entries(CarbonInterface $day): iterable
    {
        $path = $this->pathFor($day);

        if (! is_file($path)) {
            return;
        }

        foreach (new SplFileObject($path) as $line) {
            $entry = is_string($line) ? json_decode($line, associative: true) : null;
            $sql = $entry['message'] ?? null;
            $milliseconds = $entry['context']['ms'] ?? null;

            if (is_string($sql) && is_numeric($milliseconds)) {
                yield [$sql, (float) $milliseconds];
            }
        }
    }

    private function pathFor(CarbonInterface $day): string
    {
        $path = config()->string('logging.channels.' . self::CHANNEL . '.path');

        return sprintf('%s-%s.log', mb_substr($path, 0, -mb_strlen('.log')), $day->format('Y-m-d'));
    }
}
