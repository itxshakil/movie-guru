<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\DTOs\CuratedList;
use App\Models\MovieDetail;
use App\Services\CuratedListRepository;
use App\Services\CuratedListService;
use App\Services\CuratedListWarmer;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'lists:warm', description: 'Store the titles of every curated list and check platform lists.')]
final class WarmCuratedLists extends Command
{
    protected $signature = 'lists:warm
        {--limit=300 : Most titles to fetch from OMDb in one run}
        {--platforms : Also refresh streaming sources for titles on platform lists}';

    public function handle(
        CuratedListRepository $curatedListRepository,
        CuratedListService $curatedListService,
        CuratedListWarmer $curatedListWarmer,
    ): int {
        $lists = $curatedListRepository->all();
        $stored = $curatedListWarmer->storeMissingTitles($lists, max(0, (int) $this->option('limit')));

        foreach ($stored['failed'] as $failure) {
            $this->error(sprintf('Could not store %s for list %s', $failure['imdbId'], $failure['slug']));
        }

        if ($stored['isStopped']) {
            $this->warn('Stopped at the OMDb fetch limit; run again to store the rest.');
        }

        $refreshed = $this->option('platforms') === true
            ? $curatedListWarmer->refreshPlatformSources($lists)
            : ['refreshed' => 0, 'failed' => []];

        foreach ($refreshed['failed'] as $imdbId) {
            $this->error('Could not refresh streaming sources for ' . $imdbId);
        }

        if ($stored['stored'] + $refreshed['refreshed'] > 0) {
            $curatedListService->forgetPublished();
        }

        return $this->reportUnpublished($lists, $curatedListService) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Prints why each unpublished list is hidden and returns whether any list is.
     *
     * @param array<string, CuratedList> $lists
     */
    private function reportUnpublished(array $lists, CuratedListService $curatedListService): bool
    {
        $unpublished = array_filter($lists, static fn (CuratedList $list): bool => $curatedListService->published($list->slug) === null);

        foreach ($unpublished as $list) {
            $unavailable = $curatedListService->unavailable($list);
            $this->reportUnavailable($list, $unavailable);
            $this->error(sprintf(
                '%s is not published: %d missing, %d not on its platform.',
                $list->slug,
                count($curatedListService->missing($list)),
                count($unavailable),
            ));
        }

        return $unpublished !== [];
    }

    /**
     * @param list<string> $imdbIds
     */
    private function reportUnavailable(CuratedList $list, array $imdbIds): void
    {
        $titles = MovieDetail::query()->whereIn('imdb_id', $imdbIds)->pluck('title', 'imdb_id');

        foreach ($imdbIds as $imdbId) {
            $this->line(sprintf(
                '%s is not on %s in India (list %s)',
                $titles->get($imdbId, $imdbId),
                $list->platform?->label(),
                $list->slug,
            ));
        }
    }
}
