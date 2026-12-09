<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTOs\PageMeta;
use App\Http\Resources\PublishedListResource;
use App\Http\Resources\RankedTitleResource;
use App\Services\CuratedListService;
use Inertia\Inertia;
use Inertia\Response;

final class CuratedListController extends Controller
{
    public function __construct(private readonly CuratedListService $curatedListService) {}

    public function index(): Response
    {
        $published = $this->curatedListService->publishedLists();

        return Inertia::render('Lists/Index', [
            'lists' => PublishedListResource::collection($published)->resolve(),
            'meta' => PageMeta::forListIndex(route('lists.index'), $published[0]->titles[0]['movie']->poster ?? null),
        ]);
    }

    public function show(string $slug): Response
    {
        $published = $this->curatedListService->published($slug);

        abort_if($published === null, 404);

        return Inertia::render('Lists/Show', [
            'list' => (new PublishedListResource($published))->resolve(),
            'titles' => RankedTitleResource::collection($published->titles)->resolve(),
            'meta' => PageMeta::forList($published->list, route('lists.show', $slug), $published->titles[0]['movie']->poster),
        ]);
    }
}
