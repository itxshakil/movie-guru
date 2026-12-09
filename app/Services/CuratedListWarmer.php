<?php

declare(strict_types=1);

namespace App\Services;

use App\Actions\RefreshStreamingSources;
use App\Actions\StoreTitleFromOmdb;
use App\DTOs\CuratedList;
use App\Models\MovieDetail;
use Throwable;

/**
 * Stores the titles curated lists are missing and refreshes where platform-list titles stream. One failing title
 * is reported and skipped so it never blocks the rest.
 */
final readonly class CuratedListWarmer
{
    /** Picks checked more recently are skipped, so a re-run does not spend WatchMode credits twice. */
    private const int RECHECK_AFTER_DAYS = 6;

    public function __construct(
        private CuratedListService $curatedListService,
        private StoreTitleFromOmdb $storeTitleFromOmdb,
        private RefreshStreamingSources $refreshStreamingSources,
    ) {}

    /**
     * @param  array<string, CuratedList>                                                             $lists
     * @return array{stored: int, failed: list<array{imdbId: string, slug: string}>, isStopped: bool}
     */
    public function storeMissingTitles(array $lists, int $limit): array
    {
        $result = ['stored' => 0, 'failed' => [], 'isStopped' => false];
        $attempted = [];

        foreach ($lists as $list) {
            foreach (array_diff($this->curatedListService->missing($list), $attempted) as $imdbId) {
                if (count($attempted) >= $limit) {
                    return [...$result, 'isStopped' => true];
                }

                $attempted[] = $imdbId;

                if ($this->storeTitle($imdbId)) {
                    $result['stored']++;
                } else {
                    $result['failed'][] = ['imdbId' => $imdbId, 'slug' => $list->slug];
                }
            }
        }

        return $result;
    }

    /**
     * @param  array<string, CuratedList>                                   $lists
     * @return array{refreshed: int, unanswered: int, failed: list<string>} Unanswered: WatchMode returned nothing
     *                                                                      (quota used up, outage or nothing streaming).
     */
    public function refreshPlatformSources(array $lists): array
    {
        $imdbIds = array_merge(...array_map(
            static fn (CuratedList $list): array => $list->platform !== null ? $list->imdbIds() : [],
            array_values($lists),
        ));
        $result = ['refreshed' => 0, 'unanswered' => 0, 'failed' => []];

        $dueIds = MovieDetail::query()
            ->whereIn('imdb_id', array_unique($imdbIds))
            ->where(static fn ($query) => $query
                ->whereNull('source_last_fetched_at')
                ->orWhere('source_last_fetched_at', '<', now()->subDays(self::RECHECK_AFTER_DAYS)))
            ->pluck('imdb_id');

        foreach ($dueIds as $imdbId) {
            try {
                $isRefreshed = $this->refreshStreamingSources->handle($imdbId);
                $result[$isRefreshed ? 'refreshed' : 'unanswered']++;
            } catch (Throwable $throwable) {
                report($throwable);
                $result['failed'][] = $imdbId;
            }
        }

        return $result;
    }

    private function storeTitle(string $imdbId): bool
    {
        try {
            return $this->storeTitleFromOmdb->handle($imdbId) !== null;
        } catch (Throwable $throwable) {
            report($throwable);

            return false;
        }
    }
}
