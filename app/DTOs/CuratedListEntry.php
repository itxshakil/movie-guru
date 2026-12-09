<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Exceptions\InvalidCuratedListException;

final readonly class CuratedListEntry
{
    public const int MIN_ENTRIES = 8;

    private const string IMDB_ID_PATTERN = '/^tt\d{7,9}$/';

    public function __construct(
        public string $imdbId,
        public string $why,
    ) {}

    /**
     * The ranked entries of a list file, rejecting short lists and repeated titles.
     *
     * @return list<self>
     */
    public static function listFromFile(string $slug, mixed $value): array
    {
        if (! is_array($value) || count($value) < self::MIN_ENTRIES) {
            throw InvalidCuratedListException::because($slug, 'needs at least ' . self::MIN_ENTRIES . ' entries');
        }

        $entries = array_map(static fn (mixed $entry): self => self::fromArray($slug, $entry), array_values($value));
        $ids = array_map(static fn (self $entry): string => $entry->imdbId, $entries);
        $duplicates = array_unique(array_diff_assoc($ids, array_unique($ids)));

        if ($duplicates !== []) {
            throw InvalidCuratedListException::because($slug, 'duplicate imdb_id ' . implode(', ', $duplicates));
        }

        return $entries;
    }

    public static function fromArray(string $slug, mixed $data): self
    {
        $imdbId = is_array($data) && is_string($data['imdb_id'] ?? null) ? $data['imdb_id'] : '';
        $why = is_array($data) && is_string($data['why'] ?? null) ? mb_trim($data['why']) : '';

        if (preg_match(self::IMDB_ID_PATTERN, $imdbId) !== 1) {
            throw InvalidCuratedListException::because($slug, 'malformed imdb_id "' . $imdbId . '"');
        }

        if ($why === '') {
            throw InvalidCuratedListException::because($slug, 'entry ' . $imdbId . ' has no why');
        }

        return new self($imdbId, $why);
    }
}
