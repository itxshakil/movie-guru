<?php

declare(strict_types=1);

namespace App\DTOs;

/**
 * Titles worth considering for a curated list, for the owner's monthly digest. Plain data, so it survives the
 * queued mail.
 */
final readonly class ListSuggestions
{
    /**
     * @param list<array{imdb_id: string, title: string, year: string|null, imdb_rating: string}> $titles Best rated first.
     */
    public function __construct(
        public string $slug,
        public string $title,
        public array $titles,
    ) {}
}
