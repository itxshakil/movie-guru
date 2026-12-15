<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTOs\PageMeta;
use App\DTOs\PublishedList;
use App\Http\Resources\PublishedListResource;
use App\Http\Resources\RankedTitleResource;
use App\Services\CuratedListService;
use App\Services\ListShareImageService;
use App\Services\ListStructuredData;
use Inertia\Inertia;
use Inertia\Response;

final class CuratedListController extends Controller
{
    public function __construct(
        private readonly CuratedListService $curatedListService,
        private readonly ListShareImageService $listShareImageService,
        private readonly ListStructuredData $listStructuredData,
    ) {}

    public function index(): Response
    {
        $published = $this->curatedListService->publishedLists();

        return Inertia::render('Lists/Index', [
            'lists' => PublishedListResource::collection($published)->resolve(),
            'meta' => PageMeta::forListIndex(
                route('lists.index'),
                $this->listShareImageService->urlForIndex($published),
                $published[0]->titles[0]['movie']->poster ?? null,
            ),
        ])->withViewData('structuredData', $this->listStructuredData->forIndex($published));
    }

    public function show(string $slug): Response
    {
        $published = $this->curatedListService->published($slug);

        abort_if(! $published instanceof PublishedList, 404);

        return Inertia::render('Lists/Show', [
            'list' => new PublishedListResource($published)->resolve(),
            'titles' => RankedTitleResource::collection($published->titles)->resolve(),
            'meta' => PageMeta::forList(
                $published->list,
                route('lists.show', $slug),
                $this->listShareImageService->urlForList($published),
                $published->titles[0]['movie']->poster,
            ),
        ])->withViewData('structuredData', $this->listStructuredData->forList($published));
    }
}
