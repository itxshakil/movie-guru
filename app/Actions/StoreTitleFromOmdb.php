<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\MovieDetail;
use App\Services\OMDBApiService;
use App\Services\OmdbDetailMapper;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;

/**
 * Stores OMDb's details for a title: the one save path for title pages, weekly refreshes and list warm-up.
 */
final readonly class StoreTitleFromOmdb
{
    public function __construct(
        private OMDBApiService $omdbApiService,
        private OmdbDetailMapper $omdbDetailMapper,
    ) {}

    /**
     * Fetches the title from OMDb and stores it before returning. Counts no view and spends no crawler budget.
     *
     * @throws ConnectionException
     */
    public function handle(string $imdbId): ?MovieDetail
    {
        $detail = $this->omdbApiService->getById($imdbId);

        return $this->store($imdbId, is_array($detail) ? $detail : null);
    }

    /**
     * Saves details already fetched from OMDb, or reports them and returns null when OMDb had no such title.
     *
     * @param array<string, mixed>|null $detail
     */
    public function store(string $imdbId, ?array $detail): ?MovieDetail
    {
        if (($detail['Title'] ?? null) === null) {
            $response = is_array($detail) && is_string($detail['Response'] ?? null) ? $detail['Response'] : 'none';
            report(new Exception('Failed to fetch details for IMDB ID: ' . $imdbId . ' Response: ' . $response, 500));
            Log::error('Failed to fetch details for IMDB ID: ' . $imdbId, ['response' => $detail]);

            return null;
        }

        return MovieDetail::query()->updateOrCreate(
            ['imdb_id' => $imdbId],
            [...$this->omdbDetailMapper->toAttributes($detail), 'omdb_last_fetched_at' => now()],
        );
    }
}
