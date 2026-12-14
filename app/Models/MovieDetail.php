<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * @property-read Carbon|null $source_last_fetched_at
 * @property-read Carbon|null $omdb_last_fetched_at
 * @property-read string $poster
 */
final class MovieDetail extends Model
{
    use HasFactory;

    /**
     * Columns the movie cards need.
     */
    public const array CARD_COLUMNS = [
        'imdb_id',
        'title',
        'year',
        'release_date',
        'poster',
        'type',
        'imdb_rating',
        'imdb_votes',
        'genre',
        'director',
        'writer',
        'actors',
    ];

    /**
     * Version suffix of every cached card collection key. Bump it whenever CARD_COLUMNS or the card
     * payload changes, so a deploy does not keep serving rows cached in the old shape until they expire.
     */
    public const string CARD_CACHE_VERSION = 'v2';

    protected $fillable = [
        'imdb_id',
        'title',
        'year',
        'release_date',
        'poster',
        'type',
        'imdb_rating',
        'imdb_votes',
        'genre',
        'director',
        'writer',
        'actors',
        'details',
        'omdb_last_fetched_at',
        'sources',
        'source_last_fetched_at',
        'affiliate_link',
        'views',
    ];

    /**
     * The cache key of a card collection, such as "popular-movies", for the current card payload.
     */
    public static function cardCacheKey(string $collection): string
    {
        return $collection . '.' . self::CARD_CACHE_VERSION;
    }

    public function incrementViews(string $ipAddress): void
    {
        $cacheKey = 'movie-view-' . $this->imdb_id . '-' . $ipAddress;

        if (! Cache::has($cacheKey)) {
            $this->increment('views');
            Cache::put($cacheKey, value: true, ttl: now()->addHour());
        }
    }

    /**
     * @param Builder<self> $query
     */
    #[Scope]
    protected function topRated(Builder $query): void
    {
        $query->where(static function (\Illuminate\Contracts\Database\Query\Builder $query): void {
            $query->where(static function (Builder $query): void {
                $query->where('imdb_rating', '>=', 8.5)
                    ->where('imdb_votes', '>', 80_000);
            })->orWhere(static function (Builder $query): void {
                $query->whereBetween('imdb_rating', [8.0, 8.5])
                    ->where('imdb_votes', '>', 1_00_000);
            });
        });
    }

    /**
     * @param Builder<self> $query
     */
    #[Scope]
    protected function trending(Builder $query): void
    {
        $query
            ->recentlyReleased()
            ->where(static function (Builder $query): void {
                $query->where(static function (\Illuminate\Contracts\Database\Query\Builder $query): void {
                    $query->where(static function (Builder $query): void {
                        $query->where('imdb_rating', '>=', 8.5)
                            ->where('imdb_votes', '>', 8_000);
                    })->orWhere(static function (Builder $query): void {
                        $query->whereBetween('imdb_rating', [8.0, 8.5])
                            ->where('imdb_votes', '>', 10_000);
                    });
                });
            });
    }

    /**
     * @param Builder<self> $query
     */
    #[Scope]
    protected function recentlyReleased(Builder $query): void
    {
        $query->where('year', now()->format('Y'));
    }

    /**
     * @param Builder<self> $query
     */
    #[Scope]
    protected function recommended(Builder $query): void
    {
        $query->where(static function (Builder $query): void {
            $query->where(static function (Builder $q): void {
                $q
                    ->where('imdb_rating', '>', 7.0)
                    ->where('imdb_rating', '<=', 7.5)
                    ->where('imdb_votes', '>', 50_000);
            })->orWhere(static function (Builder $q): void {
                $q->where('imdb_rating', '>', 7.5)
                    ->where('imdb_votes', '>', 30_000);
            });
        });
    }

    /**
     * @param Builder<self> $query
     */
    #[Scope]
    protected function hiddenGems(Builder $query): void
    {
        $query->where(static function (\Illuminate\Contracts\Database\Query\Builder $query): void {
            $query->where('imdb_rating', '>', 8.5)
                ->whereBetween('imdb_votes', [3_000, 80_000]);
        });
    }

    /**
     * @param Builder<self> $query
     */
    #[Scope]
    protected function popular(Builder $query): void
    {
        $query->orderBy('views', 'desc');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'details' => 'json',
            'sources' => 'json',
            'affiliate_link' => 'json',
            'source_last_fetched_at' => 'datetime',
            'omdb_last_fetched_at' => 'datetime',
        ];
    }

    protected function poster(): Attribute
    {
        return Attribute::get(static fn (string $value): string => $value && mb_strtolower($value) !== 'n/a'
            ? $value
            : asset('/assets/images/no-poster.jpg'));
    }
}
