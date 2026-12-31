<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\LibraryReaction;
use App\Enums\LibraryStatus;
use Illuminate\Support\Carbon;

/**
 * One title from a guest's on-device library, with its dates in the app timezone.
 */
final readonly class GuestLibraryItem
{
    private const int EARLIEST_SAVED_YEAR = 2000;

    private function __construct(
        public string $imdbId,
        public string $title,
        public ?string $poster,
        public ?string $year,
        public LibraryStatus $status,
        public ?LibraryReaction $reaction,
        public ?Carbon $watchedAt,
        public Carbon $savedAt,
    ) {}

    /**
     * @param array{
     *     imdb_id: string,
     *     title: string,
     *     poster?: string|null,
     *     year?: string|null,
     *     status: string,
     *     reaction?: string|null,
     *     watched_at?: string|null,
     *     saved_at?: string|null,
     * } $item
     */
    public static function fromArray(array $item): self
    {
        $status = LibraryStatus::from($item['status']);
        $isWatched = $status === LibraryStatus::Watched;

        return new self(
            imdbId: $item['imdb_id'],
            title: $item['title'],
            poster: $item['poster'] ?? null,
            year: $item['year'] ?? null,
            status: $status,
            reaction: $isWatched ? LibraryReaction::tryFrom($item['reaction'] ?? '') : null,
            watchedAt: $isWatched ? self::toAppTimezone($item['watched_at'] ?? null) : null,
            savedAt: self::resolveSavedAt($item['saved_at'] ?? null),
        );
    }

    /**
     * Old rows without a date arrive as 1970 and a wrong device clock can be in the future: both would be
     * stored or sorted wrongly, so they count as saved now.
     */
    private static function resolveSavedAt(?string $savedAt): Carbon
    {
        $date = self::toAppTimezone($savedAt);

        return $date->year < self::EARLIEST_SAVED_YEAR || $date->isFuture() ? now() : $date;
    }

    /**
     * Eloquent stores wall-clock time without converting offsets, so normalise to the app timezone first.
     */
    private static function toAppTimezone(?string $date): Carbon
    {
        return $date === null ? now() : Carbon::parse($date)->setTimezone(config('app.timezone'));
    }
}
