<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\DTOs\PublishedList;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A published list's header, and what its card needs: the first posters, and every ID to count watched titles.
 *
 * @property-read PublishedList $resource
 */
final class PublishedListResource extends JsonResource
{
    private const int CARD_POSTERS = 4;

    /**
     * @return array{slug: string, title: string, intro: string, platform: string|null, updatedOn: string, checkedOn: string|null, count: int, posters: list<string>, imdbIds: list<string>}
     */
    public function toArray(Request $request): array
    {
        $list = $this->resource->list;

        return [
            'slug' => $list->slug,
            'title' => $list->title,
            'intro' => $list->intro,
            'platform' => $list->platform?->label(),
            'updatedOn' => $list->updatedOn->format('F Y'),
            'checkedOn' => $this->resource->checkedOn?->format('j F Y'),
            'count' => count($this->resource->titles),
            'imdbIds' => $list->imdbIds(),
            'posters' => array_map(
                static fn (array $title): string => $title['movie']->poster,
                array_slice($this->resource->titles, 0, self::CARD_POSTERS),
            ),
        ];
    }
}
