<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\MovieDetail;
use App\Services\WatchModeService;

/**
 * Saves a stored title's streaming sources in India from WatchMode. When WatchMode returns nothing (an outage, an
 * exhausted quota or nothing streaming) the last saved sources stay.
 */
final readonly class RefreshStreamingSources
{
    public function __construct(private WatchModeService $watchModeService) {}

    public function handle(string $imdbId): bool
    {
        $sources = $this->watchModeService->getTitleSources($imdbId, ['IN']);

        if ($sources->isEmpty()) {
            return false;
        }

        return (bool) MovieDetail::query()->where('imdb_id', $imdbId)->first()?->update([
            'sources' => $sources,
            'source_last_fetched_at' => now(),
        ]);
    }
}
