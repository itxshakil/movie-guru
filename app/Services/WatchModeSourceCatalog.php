<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\WatchModeSource;
use App\DTOs\WatchModeSourceMeta;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The streaming services WatchMode knows about (names and logos), cached for a day.
 *
 * A failed lookup returns an empty list and is not cached, so the next caller tries again.
 */
final readonly class WatchModeSourceCatalog
{
    private const string CACHE_KEY = 'watchmode.sources';

    public function __construct(
        private WatchModeClient $watchModeClient,
    ) {}

    /**
     * Pairs each availability with its service's name and logo.
     *
     * Returns nothing when the catalogue cannot be loaded: without names and logos the sources
     * would render as blank cards, so the caller should try again on a later view.
     *
     * @param  Collection<array-key, WatchModeSource>                                                $availability
     * @return Collection<int, array{availability: WatchModeSource, meta: WatchModeSourceMeta|null}>
     *
     * @throws Throwable when no API key is configured
     */
    public function describe(Collection $availability): Collection
    {
        $meta = $this->all()->keyBy('id');

        if ($meta->isEmpty()) {
            return collect();
        }

        return $availability->map(static fn (WatchModeSource $source): array => [
            'availability' => $source,
            'meta' => $meta->get($source->sourceId),
        ])->values();
    }

    /**
     * @return Collection<int, WatchModeSourceMeta>
     *
     * @throws Throwable when no API key is configured
     */
    private function all(): Collection
    {
        $cached = Cache::get(self::CACHE_KEY);

        if ($cached instanceof Collection) {
            return $cached;
        }

        $raw = $this->watchModeClient->get('/sources/');

        if (array_key_exists('error', $raw)) {
            return collect();
        }

        $sources = collect($raw)->values()->map(WatchModeSourceMeta::fromArray(...));

        Cache::put(self::CACHE_KEY, $sources, now()->addDay());

        return $sources;
    }
}
