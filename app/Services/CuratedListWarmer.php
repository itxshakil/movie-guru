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
     * @param  array<string, CuratedList>                  $lists
     * @return array{refreshed: int, failed: list<string>}
     */
    public function refreshPlatformSources(array $lists): array
    {
        $imdbIds = array_merge(...array_map(
            static fn (CuratedList $list): array => $list->platform !== null ? $list->imdbIds() : [],
            array_values($lists),
        ));
        $result = ['refreshed' => 0, 'failed' => []];

        foreach (MovieDetail::query()->whereIn('imdb_id', array_unique($imdbIds))->pluck('imdb_id') as $imdbId) {
            try {
                $result['refreshed'] += (int) $this->refreshStreamingSources->handle($imdbId);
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
