<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\MovieDetail;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One title on a list page, with its rank and why it was picked. The rating is null when IMDb has none.
 *
 * @property-read array{rank: int, why: string, movie: MovieDetail} $resource
 */
final class RankedTitleResource extends JsonResource
{
    /**
     * @return array{rank: int, why: string, imdb_id: string, title: string, year: string|null, poster: string|null, imdb_rating: string|null, type: string|null}
     */
    public function toArray(Request $request): array
    {
        $movie = $this->resource['movie'];
        $rating = (float) $movie->imdb_rating;

        return [
            'rank' => $this->resource['rank'],
            'why' => $this->resource['why'],
            'imdb_id' => $movie->imdb_id,
            'title' => $movie->title,
            'year' => $movie->year,
            'poster' => $movie->poster,
            'imdb_rating' => $rating > 0 ? number_format($rating, 1) : null,
            'type' => $movie->type,
        ];
    }
}
