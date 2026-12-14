<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\DTOs\CuratedList;
use App\Models\MovieDetail;
use App\Notifications\CuratedListsNeedAttention;
use App\Services\Core\AdminAlerter;
use App\Services\CuratedListRepository;
use App\Services\CuratedListService;
use App\Services\CuratedListWarmer;
use App\Services\ListShareImageService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'lists:warm', description: 'Store the titles of every curated list, check platform lists and draw share images.')]
final class WarmCuratedLists extends Command
{
    protected $signature = 'lists:warm
        {--limit=300 : Most titles to fetch from OMDb in one run}
        {--platforms : Also refresh streaming sources for titles on platform lists}';

    /** @var list<string> Problems printed this run, emailed to the owner when a list stays hidden. */
    private array $problems = [];

    public function handle(
        CuratedListRepository $curatedListRepository,
        CuratedListService $curatedListService,
        CuratedListWarmer $curatedListWarmer,
        AdminAlerter $adminAlerter,
        ListShareImageService $listShareImageService,
    ): int {
        $lists = $curatedListRepository->all();
        $stored = $curatedListWarmer->storeMissingTitles($lists, max(0, (int) $this->option('limit')));

        foreach ($stored['failed'] as $failure) {
            $this->problem(sprintf('Could not store %s for list %s', $failure['imdbId'], $failure['slug']));
        }

        if ($stored['isStopped']) {
            $this->warn('Stopped at the OMDb fetch limit; run again to store the rest.');
        }

        $refreshed = $this->option('platforms') === true
            ? $curatedListWarmer->refreshPlatformSources($lists)
            : ['refreshed' => 0, 'unanswered' => 0, 'failed' => []];

        if ($refreshed['unanswered'] > 0) {
            $this->problem(sprintf(
                'WatchMode returned nothing for %d titles (its quota may be used up, or it is down); their last result was kept. Run lists:warm --platforms again later.',
                $refreshed['unanswered'],
            ));
        }

        foreach ($refreshed['failed'] as $imdbId) {
            $this->problem('Could not refresh streaming sources for ' . $imdbId);
        }

        if ($stored['stored'] + $refreshed['refreshed'] > 0) {
            $curatedListService->forgetPublished();
        }

        $listShareImageService->generate($curatedListService->publishedLists());

        if (! $this->reportUnpublished($lists, $curatedListService)) {
            return self::SUCCESS;
        }

        $adminAlerter->send('curated-lists', new CuratedListsNeedAttention($this->problems));

        return self::FAILURE;
    }

    private function problem(string $message): void
    {
        $this->error($message);
        $this->problems[] = $message;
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
            $this->problem(sprintf(
                '%s is not published: %d missing, %d not confirmed on its platform.',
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
        $titles = MovieDetail::query()->whereIn('imdb_id', $imdbIds)->get(['imdb_id', 'title', 'source_last_fetched_at'])->keyBy('imdb_id');

        foreach ($imdbIds as $imdbId) {
            $movie = $titles->get($imdbId);
            $format = $movie?->source_last_fetched_at === null
                ? '%s has not been checked on %s yet (list %s)'
                : '%s is not on %s in India (list %s)';

            $this->problem(sprintf($format, $movie->title ?? $imdbId, $list->platform?->label(), $list->slug));
        }
    }
}
