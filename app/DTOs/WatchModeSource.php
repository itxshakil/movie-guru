<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\WatchModeSourceType;

final readonly class WatchModeSource
{
    public function __construct(
        public int $sourceId,
        public string $name,
        public WatchModeSourceType $type,
        public string $region,
        public ?string $iosUrl = null,
        public ?string $androidUrl = null,
        public ?string $webUrl = null,
        public ?string $format = null,
        public ?float $price = null,
        public ?int $seasons = null,
        public ?int $episodes = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            sourceId: (int) $data['source_id'],
            name: (string) $data['name'],
            type: WatchModeSourceType::from((string) $data['type']),
            region: (string) $data['region'],
            iosUrl: ($data['ios_url'] ?? null) !== null ? (string) $data['ios_url'] : null,
            androidUrl: ($data['android_url'] ?? null) !== null ? (string) $data['android_url'] : null,
            webUrl: ($data['web_url'] ?? null) !== null ? (string) $data['web_url'] : null,
            format: ($data['format'] ?? null) !== null ? (string) $data['format'] : null,
            price: ($data['price'] ?? null) !== null ? (float) $data['price'] : null,
            seasons: ($data['seasons'] ?? null) !== null ? (int) $data['seasons'] : null,
            episodes: ($data['episodes'] ?? null) !== null ? (int) $data['episodes'] : null,
        );
    }
}
