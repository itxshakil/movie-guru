<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Exceptions\InvalidCuratedListException;

/**
 * Rules for finding titles worth suggesting for a curated list each month.
 */
final readonly class SuggestionRules
{
    /**
     * @param list<string> $genres Any of these genres matches.
     * @param list<string> $rated  Allowed OMDb ratings; empty allows any.
     */
    public function __construct(
        public array $genres,
        public float $minRating,
        public ?string $language = null,
        public array $rated = [],
    ) {}

    public static function fromArray(string $slug, mixed $data): self
    {
        $rules = is_array($data) ? $data : [];
        $genres = self::strings($rules['genres'] ?? null);
        $minRating = $rules['min_rating'] ?? null;

        if ($genres === [] || ! is_numeric($minRating)) {
            throw InvalidCuratedListException::because($slug, 'suggest needs genres and min_rating');
        }

        $language = $rules['language'] ?? null;

        return new self(
            genres: $genres,
            minRating: (float) $minRating,
            language: is_string($language) ? $language : null,
            rated: self::strings($rules['rated'] ?? null),
        );
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $values): array
    {
        return is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
    }
}
