<?php

declare(strict_types=1);

use App\Models\MovieDetail;
use App\Services\CuratedListRepository;
use App\Services\CuratedListService;

/**
 * Stores every title of a list made by curatedListData(), optionally with extra factory state.
 *
 * @param array<string, mixed> $attributes
 */
function storeListTitles(array $attributes = [], ?callable $state = null): void
{
    foreach (range(1, 8) as $number) {
        $factory = MovieDetail::factory();
        $factory = $state !== null ? $state($factory) : $factory;
        $factory->create(['imdb_id' => sprintf('tt%07d', $number), ...$attributes]);
    }
}

test('it publishes a list whose titles are all stored in file order with ranks from one', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    storeListTitles();

    $published = resolve(CuratedListService::class)->published('top-thrillers');

    expect($published->list->slug)->toBe('top-thrillers')
        ->and(array_column($published->titles, 'rank'))->toBe(range(1, 8))
        ->and($published->titles[0]['movie']->imdb_id)->toBe('tt0000001')
        ->and($published->titles[0]['why'])->toBe('Reason 1.')
        ->and($published->titles[7]['movie']->imdb_id)->toBe('tt0000008')
        ->and($published->checkedOn)->toBeNull();
});

test('it does not publish a list with one title not stored', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    storeListTitles();
    MovieDetail::query()->where('imdb_id', 'tt0000005')->delete();
    $service = resolve(CuratedListService::class);

    expect($service->published('top-thrillers'))->toBeNull()
        ->and($service->missing(resolve(CuratedListRepository::class)->find('top-thrillers')))->toBe(['tt0000005']);
});

test('it does not publish an unknown list', function (): void {
    useCuratedLists([]);

    expect(resolve(CuratedListService::class)->published('nope'))->toBeNull();
});

test('it publishes a platform list only when every title streams there in india', function (): void {
    useCuratedLists(['family-on-netflix' => curatedListData(['platform' => 'netflix'])]);
    storeListTitles(['source_last_fetched_at' => '2026-12-01 10:00:00'], static fn ($factory) => $factory->streamingOn('Netflix'));
    MovieDetail::query()->where('imdb_id', 'tt0000003')->update(['source_last_fetched_at' => '2026-11-20 10:00:00']);
    $offPlatform = MovieDetail::query()->where('imdb_id', 'tt0000002')->sole();
    $originalSources = $offPlatform->sources;
    $offPlatform->update(['sources' => [['availability' => ['name' => 'Netflix', 'type' => 'sub', 'region' => 'US'], 'meta' => null]]]);
    $service = resolve(CuratedListService::class);

    expect($service->published('family-on-netflix'))->toBeNull()
        ->and($service->unavailable(resolve(CuratedListRepository::class)->find('family-on-netflix')))->toBe(['tt0000002']);

    $offPlatform->update(['sources' => $originalSources]);
    $service->forgetPublished();

    expect($service->published('family-on-netflix')->checkedOn->toDateString())->toBe('2026-11-20');
});

test('it treats legacy string sources as not available', function (): void {
    useCuratedLists(['family-on-netflix' => curatedListData(['platform' => 'netflix'])]);
    storeListTitles(['sources' => ['Netflix']]);

    expect(resolve(CuratedListService::class)->published('family-on-netflix'))->toBeNull();
});

test('it requires a free source for youtube lists', function (string $type, bool $isPublished): void {
    useCuratedLists(['free-on-youtube' => curatedListData(['platform' => 'youtube'])]);
    storeListTitles(state: static fn ($factory) => $factory->streamingOn('YouTube', $type));

    expect(resolve(CuratedListService::class)->published('free-on-youtube') !== null)->toBe($isPublished);
})->with([
    'rental' => ['rent', false],
    'free' => ['free', true],
]);

test('it counts a subscription but not a rental for subscription platforms', function (string $name, string $type, bool $isPublished): void {
    useCuratedLists(['family-on-prime' => curatedListData(['platform' => 'prime'])]);
    storeListTitles(state: static fn ($factory) => $factory->streamingOn($name, $type));

    expect(resolve(CuratedListService::class)->published('family-on-prime') !== null)->toBe($isPublished);
})->with([
    'prime video subscription' => ['Prime Video', 'sub', true],
    'amazon prime subscription' => ['Amazon Prime', 'sub', true],
    'prime video rental' => ['Prime Video', 'rent', false],
    'another service' => ['Netflix', 'sub', false],
]);

test('published lists include only publishable lists', function (): void {
    useCuratedLists(['complete-list' => curatedListData(), 'incomplete-list' => curatedListData(['entries' => array_map(
        static fn (int $number): array => ['imdb_id' => sprintf('tt%07d', $number), 'why' => 'Why.'],
        range(5, 12),
    )])]);
    storeListTitles();

    $slugs = array_map(static fn ($published): string => $published->list->slug, resolve(CuratedListService::class)->publishedLists());

    expect($slugs)->toBe(['complete-list']);
});

test('forgetting published lists makes the next call see newly stored titles', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    storeListTitles();
    MovieDetail::query()->where('imdb_id', 'tt0000005')->delete();
    $service = resolve(CuratedListService::class);
    expect($service->published('top-thrillers'))->toBeNull();
    MovieDetail::factory()->create(['imdb_id' => 'tt0000005']);

    $service->forgetPublished();

    expect($service->published('top-thrillers'))->not->toBeNull();
});

test('an edited list file is published without forgetting the cache', function (): void {
    $directory = useCuratedLists(['top-thrillers' => curatedListData()]);
    storeListTitles();
    resolve(CuratedListService::class)->published('top-thrillers');
    file_put_contents($directory . '/top-thrillers.php', '<?php return ' . var_export(curatedListData(['title' => 'Edited']), true) . ';');

    expect(resolve(CuratedListService::class)->published('top-thrillers')->list->title)->toBe('Edited');
});
