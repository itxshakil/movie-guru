<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\CuratedList;
use App\DTOs\ListSuggestions;
use App\Models\MovieDetail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finds titles stored during a period that match a list's suggestion rules and rate above its lowest pick. The owner
 * decides what to add; nothing changes a list automatically.
 */
final readonly class ListSuggestionService
{
    private const int PER_LIST = 5;

    /** Platform lists filter by stored sources after the query, so they look at more candidates. */
    private const int PLATFORM_CANDIDATES = 50;

    public function __construct(private CuratedListRepository $curatedListRepository) {}

    /**
     * @return list<ListSuggestions> Only lists with at least one suggestion.
     */
    public function forPeriod(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $suggestions = [];

        foreach ($this->curatedListRepository->all() as $list) {
            $titles = $this->titlesFor($list, $start, $end);

            if ($titles !== []) {
                $suggestions[] = new ListSuggestions($list->slug, $list->title, $titles);
            }
        }

        return $suggestions;
    }

    /**
     * @return list<array{imdb_id: string, title: string, year: string|null, imdb_rating: string}>
     */
    private function titlesFor(CuratedList $list, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $platform = $list->platform;

        return $this->candidates($list, $start, $end)
            ->limit($platform === null ? self::PER_LIST : self::PLATFORM_CANDIDATES)
            ->get(['imdb_id', 'title', 'year', 'imdb_rating', 'sources'])
            ->filter(static fn (MovieDetail $movie): bool => $platform?->isAvailableIn(is_array($movie->sources) ? $movie->sources : []) ?? true)
            ->take(self::PER_LIST)
            ->map(static fn (MovieDetail $movie): array => [
                'imdb_id' => $movie->imdb_id,
                'title' => $movie->title,
                'year' => $movie->year,
                'imdb_rating' => number_format((float) $movie->imdb_rating, 1),
            ])
            ->values()
            ->all();
    }

    /**
     * @return Builder<MovieDetail>
     */
    private function candidates(CuratedList $list, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        $rules = $list->suggest;
        $lowestPick = MovieDetail::query()->whereIn('imdb_id', $list->imdbIds())->min('imdb_rating');

        return MovieDetail::query()
            ->whereBetween('created_at', [$start, $end])
            ->whereNotIn('imdb_id', $list->imdbIds())
            ->where('imdb_rating', '>=', $rules->minRating)
            ->when($lowestPick !== null, static fn (Builder $query) => $query->where('imdb_rating', '>', $lowestPick))
            ->when($list->type !== 'mixed', static fn (Builder $query) => $query->where('type', $list->type))
            ->where(static function (Builder $query) use ($rules): void {
                foreach ($rules->genres as $genre) {
                    $query->orWhere('genre', 'like', '%' . $genre . '%');
                }
            })
            ->when($rules->language !== null, static fn (Builder $query) => $query->where('details->Language', 'like', '%' . $rules->language . '%'))
            ->when($rules->rated !== [], static fn (Builder $query) => $query->whereIn('details->Rated', $rules->rated))
            ->orderByDesc('imdb_rating');
    }
}
