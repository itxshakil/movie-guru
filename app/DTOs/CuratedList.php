<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\StreamingPlatform;
use App\Exceptions\InvalidCuratedListException;
use Carbon\CarbonImmutable;

/**
 * A hand-picked, ranked list read from a file in resources/lists.
 */
final readonly class CuratedList
{
    private const array TYPES = ['movie', 'series', 'mixed'];

    private const array TEXT_FIELDS = ['title', 'intro', 'description'];

    /**
     * @param list<CuratedListEntry> $entries In ranked order.
     */
    public function __construct(
        public string $slug,
        public string $title,
        public string $intro,
        public string $description,
        public string $type,
        public ?StreamingPlatform $platform,
        public CarbonImmutable $updatedOn,
        public array $entries,
        public SuggestionRules $suggest,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(string $slug, array $data): self
    {
        $text = self::text($slug, $data);
        $type = $data['type'] ?? null;

        if (! in_array($type, self::TYPES, true)) {
            throw InvalidCuratedListException::because($slug, 'type must be movie, series or mixed');
        }

        return new self(
            slug: $slug,
            title: $text['title'],
            intro: $text['intro'],
            description: $text['description'],
            type: $type,
            platform: StreamingPlatform::fromListFile($slug, $data['platform'] ?? null),
            updatedOn: self::month($slug, $data['updated_on'] ?? null),
            entries: CuratedListEntry::listFromFile($slug, $data['entries'] ?? null),
            suggest: SuggestionRules::fromArray($slug, $data['suggest'] ?? null),
        );
    }

    /**
     * @return list<string>
     */
    public function imdbIds(): array
    {
        return array_map(static fn (CuratedListEntry $entry): string => $entry->imdbId, $this->entries);
    }

    /**
     * @param  array<array-key, mixed>                                  $data
     * @return array{title: string, intro: string, description: string}
     */
    private static function text(string $slug, array $data): array
    {
        $text = [];

        foreach (self::TEXT_FIELDS as $field) {
            $value = $data[$field] ?? null;

            if (! is_string($value) || mb_trim($value) === '') {
                throw InvalidCuratedListException::because($slug, 'missing ' . $field);
            }

            $text[$field] = mb_trim($value);
        }

        /** @var array{title: string, intro: string, description: string} $text */
        return $text;
    }

    private static function month(string $slug, mixed $value): CarbonImmutable
    {
        $month = is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1
            ? CarbonImmutable::createFromFormat('!Y-m', $value)
            : null;

        if (! $month instanceof CarbonImmutable) {
            throw InvalidCuratedListException::because($slug, 'updated_on must be YYYY-MM');
        }

        return $month;
    }
}
