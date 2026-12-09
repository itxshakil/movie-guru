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
}
