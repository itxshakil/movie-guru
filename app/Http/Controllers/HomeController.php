<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\PublishedListResource;
use App\Models\MovieDetail;
use App\Models\ShowPageAnalytics;
use App\Services\CuratedListService;
use App\Services\MovieCollectionService;
use App\Services\TrendingMovieService;
use App\Services\TrendingQueryService;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

final class HomeController extends Controller
{
    public function index(
        TrendingQueryService $trendingQueryService,
        TrendingMovieService $trendingMovieService,
        MovieCollectionService $movieCollectionService,
        CuratedListService $curatedListService,
    ): Response {
        $trendingSearchQueries = $trendingQueryService->fetch();
        $popularMovies = Cache::remember(
            MovieDetail::cardCacheKey('popular-movies'),
            now()->endOfDay(),
            static fn () => MovieDetail::popular()->take(6)->get(MovieDetail::CARD_COLUMNS),
        );

        $trendingMovies = $trendingMovieService->fetch();

        $hiddenGemsMovies = Cache::remember(
            MovieDetail::cardCacheKey('hidden-gems-movies'),
            now()->endOfDay(),
            static fn () => MovieDetail::hiddenGems()
                ->inRandomOrder()
                ->take(6)
                ->get(MovieDetail::CARD_COLUMNS),
        );

        $recentlyReleasedMovies = $movieCollectionService->recentlyReleased();

        $recommendedMovies = $movieCollectionService->recommended();

        $topRatedMovies = Cache::remember(MovieDetail::cardCacheKey('top-rated-movies'), now()->endOfDay(), static fn () => MovieDetail::topRated()
            ->inRandomOrder()
            ->take(6)
            ->get(MovieDetail::CARD_COLUMNS));

        return Inertia::render(
            'Welcome',
            [
                'trendingSearchQueries' => $trendingSearchQueries,
                'curatedLists' => PublishedListResource::collection($curatedListService->publishedLists())->resolve(),
                'popularMovies' => $popularMovies,
                'trendingMovies' => $trendingMovies,
                'hiddenGemsMovies' => $hiddenGemsMovies,
                'recentlyReleasedMovies' => $recentlyReleasedMovies,
                'topRatedMovies' => $topRatedMovies,
                'recommendedMovies' => $recommendedMovies,
                'mostWatchedMovies' => Cache::remember(MovieDetail::cardCacheKey('most-watched-movies'), now()->endOfDay(), function () {
                    $topImdbIds = ShowPageAnalytics::query()
                        ->where('created_at', '>=', now()->subDays(7))
                        ->selectRaw('imdb_id, COUNT(*) as view_count')
                        ->groupBy('imdb_id')
                        ->orderByDesc('view_count')
                        ->limit(6)
                        ->pluck('imdb_id');

                    return MovieDetail::query()
                        ->whereIn('imdb_id', $topImdbIds)
                        ->get(MovieDetail::CARD_COLUMNS)
                        ->sortBy(fn ($m) => $topImdbIds->search($m->imdb_id))
                        ->values();
                }),
            ],
        );
    }
}
