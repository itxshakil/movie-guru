<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\CuratedList;
use App\DTOs\PublishedList;
use App\Models\MovieDetail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Decides which curated lists can be shown and joins them with their stored titles. Results are cached for a month;
 * an edited list file gets a new cache key, and forgetPublished() drops everything after titles or sources change.
 */
final readonly class CuratedListService
{
    private const string VERSION_KEY = 'curated-lists:published-version';

    /** Bump when PublishedList, CuratedList or what they hold change shape, so old cached objects are ignored. */
    private const int SCHEMA = 2;

    private const array COLUMNS = [
        'imdb_id', 'title', 'year', 'poster', 'type', 'imdb_rating', 'genre', 'sources', 'source_last_fetched_at',
    ];

    public function __construct(private CuratedListRepository $curatedListRepository) {}

    public function published(string $slug): ?PublishedList
    {
        $list = $this->curatedListRepository->find($slug);

        if ($list === null) {
            return null;
        }

        // Wrapped so a hidden list (null) is cached too; the cache treats a bare null as a miss.
        /** @var array{published: PublishedList|null} $cached */
        $cached = Cache::remember(
            $this->cacheKey($list),
            now()->addMonth(),
            fn (): array => ['published' => $this->build($list)],
        );

        return $cached['published'];
    }

    /**
     * @return list<PublishedList>
     */
    public function publishedLists(): array
    {
        $published = array_map(fn (CuratedList $list): ?PublishedList => $this->published($list->slug), $this->curatedListRepository->all());

        return array_values(array_filter($published));
    }

    /**
     * The list's IMDb IDs that are not stored yet.
     *
     * @return list<string>
     */
    public function missing(CuratedList $list): array
    {
        return array_values(array_diff($list->imdbIds(), $this->titles($list)->keys()->all()));
    }

    /**
     * The IMDb IDs of stored titles confirmed not to stream on the list's platform; empty for lists without one.
     * A title WatchMode has never answered for counts as available.
     *
     * @return list<string>
     */
    public function unavailable(CuratedList $list): array
    {
        return $this->unavailableAmong($list, $this->titles($list));
    }

    public function forgetPublished(): void
    {
        Cache::add(self::VERSION_KEY, 0);
        Cache::increment(self::VERSION_KEY);
    }

    /**
     * @param  Collection<string, MovieDetail> $titles
     * @return list<string>
     */
    private function unavailableAmong(CuratedList $list, Collection $titles): array
    {
        $platform = $list->platform;

        if ($platform === null) {
            return [];
        }

        return $titles
            ->reject(static fn (MovieDetail $movie): bool => $movie->source_last_fetched_at === null
                || $platform->isAvailableIn(is_array($movie->sources) ? $movie->sources : []))
            ->keys()
            ->values()
            ->all();
    }

    private function build(CuratedList $list): ?PublishedList
    {
        $titles = $this->titles($list);

        if ($titles->count() !== count($list->entries) || $this->unavailableAmong($list, $titles) !== []) {
            return null;
        }

        $ranked = [];

        foreach ($list->entries as $index => $entry) {
            $ranked[] = ['rank' => $index + 1, 'why' => $entry->why, 'movie' => $titles->get($entry->imdbId)];
        }

        // A date is shown only when every pick was confirmed.
        $isFullyChecked = $list->platform !== null && ! $titles->contains('source_last_fetched_at', null);
        $checkedOn = $isFullyChecked ? $titles->min('source_last_fetched_at') : null;

        return new PublishedList($list, $ranked, $checkedOn !== null ? CarbonImmutable::parse($checkedOn) : null);
    }

    /**
     * @return Collection<string, MovieDetail> Keyed by IMDb ID.
     */
    private function titles(CuratedList $list): Collection
    {
        return MovieDetail::query()
            ->select(self::COLUMNS)
            ->whereIn('imdb_id', $list->imdbIds())
            ->get()
            ->keyBy('imdb_id');
    }

    private function cacheKey(CuratedList $list): string
    {
        return sprintf(
            'curated-lists:published:v%d:%s:%s:%s',
            self::SCHEMA,
            Cache::get(self::VERSION_KEY, 0),
            $list->slug,
            sha1(serialize($list)),
        );
    }
}
