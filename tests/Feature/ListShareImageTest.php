<?php

declare(strict_types=1);

use App\DTOs\PublishedList;
use App\Services\CuratedListService;
use App\Services\ListShareImageService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Storage::fake('public');
});

function fakePosters(int $status = 200): void
{
    $image = imagecreatetruecolor(20, 30);
    ob_start();
    imagejpeg($image);
    $jpeg = (string) ob_get_clean();

    Http::fake(['posters.example/*' => Http::response($status === 200 ? $jpeg : '', $status)]);
}

function publishedTestList(array $attributes = []): PublishedList
{
    useCuratedLists(['top-thrillers' => curatedListData()]);
    storeListTitles(['poster' => 'https://posters.example/a.jpg', ...$attributes]);

    return resolve(CuratedListService::class)->published('top-thrillers');
}

test('it draws a 1200 by 630 share image for a list', function (): void {
    fakePosters();
    $list = publishedTestList();
    $service = resolve(ListShareImageService::class);

    $service->generate([$list]);

    [$path] = Storage::disk('public')->files('share/lists/top-thrillers');
    $size = getimagesizefromstring(Storage::disk('public')->get($path));
    expect([$size[0], $size[1], $size['mime']])->toBe([1200, 630, 'image/jpeg'])
        ->and($service->urlForList($list))->toBe(Storage::disk('public')->url($path))
        ->and(Storage::disk('public')->files('share/index'))->toHaveCount(1)
        ->and($service->urlForIndex([$list]))->not->toBeNull();
});

test('a list without an image yet has no share url', function (): void {
    $list = publishedTestList();

    expect(resolve(ListShareImageService::class)->urlForList($list))->toBeNull();
});

test('it makes no image when the posters cannot be fetched', function (): void {
    fakePosters(status: 404);
    $list = publishedTestList();

    resolve(ListShareImageService::class)->generate([$list]);

    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('it does not fetch posters again for an unchanged list', function (): void {
    fakePosters();
    $list = publishedTestList();
    resolve(ListShareImageService::class)->generate([$list]);
    $sent = count(Http::recorded());

    resolve(ListShareImageService::class)->generate([$list]);

    Http::assertSentCount($sent);
});

test('a list page and the index use their share images', function (): void {
    fakePosters();
    $list = publishedTestList();
    $service = resolve(ListShareImageService::class);
    $service->generate([$list]);

    $this->get(route('lists.show', 'top-thrillers'))
        ->assertSee('<meta property="og:image" content="' . $service->urlForList($list) . '"', escape: false);
    $this->get(route('lists.index'))
        ->assertSee('<meta property="og:image" content="' . $service->urlForIndex([$list]) . '"', escape: false);
});

test('link previews get the share image size', function (): void {
    fakePosters();
    resolve(ListShareImageService::class)->generate([publishedTestList()]);

    $response = $this->get(route('lists.show', 'top-thrillers'));

    $response->assertOk()
        ->assertSee('<meta property="og:image:width" content="1200"', escape: false)
        ->assertSee('<meta property="og:image:height" content="630"', escape: false);
});

test('link previews get no image size when the page falls back to a poster', function (): void {
    publishedTestList();

    $response = $this->get(route('lists.show', 'top-thrillers'));

    $response->assertOk()
        ->assertSee('<meta property="og:image" content="https://posters.example/a.jpg"', escape: false)
        ->assertDontSee('og:image:width', escape: false);
});
