<?php

declare(strict_types=1);

namespace App\Providers;

use App\Notifications\DatabaseApproachingMaxConnections;
use App\Notifications\SlowQueryDetected;
use App\Services\Core\AdminAlerter;
use App\Services\CuratedListRepository;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\DatabaseBusy;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Override;

final class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    #[Override]
    public function register(): void
    {
        $this->app->bind(
            CuratedListRepository::class,
            static fn (): CuratedListRepository => new CuratedListRepository((string) config('lists.path')),
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::shouldBeStrict();

        if ($this->app->isProduction()) {
            // The host also serves the site under /public; without this, pages opened there call that their canonical URL.
            URL::useOrigin((string) config('app.url'));

            Model::handleLazyLoadingViolationUsing(static function ($model, string $relation): void {
                logger()->warning('Attempted to lazy load ' . $model::class . '::' . $relation);
            });
        }

        Event::listen(function (DatabaseBusy $event): void {
            $this->app->make(AdminAlerter::class)->send('database-busy', new DatabaseApproachingMaxConnections(
                $event->connectionName,
                $event->connections,
            ));
        });

        DB::whenQueryingForLongerThan(100, function (Connection $connection, QueryExecuted $event): void {
            $this->app->make(AdminAlerter::class)->send('slow-query', new SlowQueryDetected($connection, $event));
        });

        RateLimiter::for('api', static fn (Request $request) => Limit::perMinute(60)->by(
            $request->user()?->id ?: $request->ip(),
        ));

        RateLimiter::for('search', static function (Request $request): array {
            $search = $request->get('s');
            $page = $request->get('page', 1);
            $movieType = $request->get('type');
            $year = $request->get('year');

            $cacheKey = 'search-' . $search . '-' . $page . '-' . $movieType . '-' . $year . '-' . $request->ip();

            return [
                Limit::perMinute(10)->by($cacheKey),
                // Per address too, so changing the query on every request cannot get around the limit.
                Limit::perMinute(30)->by('search-ip-' . $request->ip()),
            ];
        });

        RateLimiter::for('movie-show', static function (Request $request): array {
            $imdbId = $request->route('imdbID');
            $cacheKey = 'movie-show.' . $imdbId . '.' . $request->ip();

            return [
                Limit::perMinute(10)->by($cacheKey),
                Limit::perMinute(60)->by('movie-show-ip-' . $request->ip()),
            ];
        });

        Vite::prefetch(concurrency: 3);
    }
}
