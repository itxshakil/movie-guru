<?php

declare(strict_types=1);

namespace App\Enums;

use App\Exceptions\InvalidCuratedListException;

enum StreamingPlatform: string
{
    case Netflix = 'netflix';
    case PrimeVideo = 'prime';
    case SonyLiv = 'sonyliv';
    case YouTube = 'youtube';

    /**
     * The platform named by a list file's optional "platform" key.
     */
    public static function fromListFile(string $slug, mixed $value): ?self
    {
        if ($value === null) {
            return null;
        }

        return (is_string($value) ? self::tryFrom($value) : null)
            ?? throw InvalidCuratedListException::because($slug, 'unknown platform');
    }

    public function label(): string
    {
        return match ($this) {
            self::Netflix => 'Netflix',
            self::PrimeVideo => 'Prime Video',
            self::SonyLiv => 'SonyLIV',
            self::YouTube => 'YouTube',
        };
    }

    /**
     * Whether stored WatchMode sources show the title on this platform in India: free for YouTube, otherwise
     * free or part of the subscription. Rentals and purchases do not count.
     *
     * @param array<array-key, mixed> $sources
     */
    public function isAvailableIn(array $sources): bool
    {
        foreach ($sources as $source) {
            $availability = is_array($source) && is_array($source['availability'] ?? null) ? $source['availability'] : [];

            if ($this->isMatch($availability)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<array-key, mixed> $availability
     */
    private function isMatch(array $availability): bool
    {
        $name = is_string($availability['name'] ?? null) ? $availability['name'] : '';
        $normalizedName = preg_replace('/[^a-z0-9]/', '', mb_strtolower($name));

        return ($availability['region'] ?? null) === 'IN'
            && in_array($availability['type'] ?? null, $this->countedTypes(), true)
            && in_array($normalizedName, $this->watchModeNames(), true);
    }

    /**
     * @return list<string>
     */
    private function countedTypes(): array
    {
        return $this === self::YouTube ? ['free'] : ['sub', 'free'];
    }

    /**
     * WatchMode's names for the platform, lowercased with spaces and punctuation removed.
     *
     * @return list<string>
     */
    private function watchModeNames(): array
    {
        return match ($this) {
            self::Netflix => ['netflix'],
            self::PrimeVideo => ['primevideo', 'amazonprime', 'amazonprimevideo'],
            self::SonyLiv => ['sonyliv'],
            self::YouTube => ['youtube', 'youtubefree'],
        };
    }
}
