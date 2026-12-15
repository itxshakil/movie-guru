<?php

declare(strict_types=1);

use App\Models\MovieDetail;
use App\Providers\AppServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    Http::preventStrayRequests();
});

test('the index shows only published lists', function (): void {
    useCuratedLists([
        'top-thrillers' => curatedListData(),
        'hidden-list' => curatedListData(['entries' => array_map(
            static fn (int $number): array => ['imdb_id' => sprintf('tt%07d', $number), 'why' => 'Why.'],
            range(11, 18),
        )]),
    ]);
    storeListTitles();

    $this->get(route('lists.index'))
        ->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Lists/Index')
            ->has('lists', 1)
            ->where('lists.0.slug', 'top-thrillers')
            ->where('lists.0.title', 'Top Thrillers')
            ->has('lists.0.posters', 4)
            ->where('lists.0.imdbIds', array_map(static fn (int $number): string => sprintf('tt%07d', $number), range(1, 8))));
});

test('the homepage offers the published lists', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    storeListTitles();

    $this->get(route('home'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->has('curatedLists', 1)
            ->where('curatedLists.0.slug', 'top-thrillers'));
});

test('a list page shows its titles in order with rank, why and rating', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    storeListTitles();
    MovieDetail::query()->where('imdb_id', 'tt0000001')->update(['title' => 'First Pick', 'imdb_rating' => '8.4']);

    $this->get(route('lists.show', 'top-thrillers'))
        ->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Lists/Show')
            ->where('list.title', 'Top Thrillers')
            ->has('titles', 8)
            ->where('titles.0.rank', 1)
            ->where('titles.0.imdb_id', 'tt0000001')
            ->where('titles.0.title', 'First Pick')
            ->where('titles.0.why', 'Reason 1.')
            ->where('titles.0.imdb_rating', '8.4')
            ->where('titles.7.rank', 8));
});

test('a title without an imdb rating has none on the list page', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    storeListTitles(['imdb_rating' => 0]);

    $this->get(route('lists.show', 'top-thrillers'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('titles.0.imdb_rating', null));
});

test('a list page shows the placeholder for an unknown poster', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    storeListTitles(['poster' => 'N/A']);

    $this->get(route('lists.show', 'top-thrillers'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('titles.0.poster', asset('/assets/images/no-poster.jpg')));
});

test('a list page shows when it was last updated', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData(['updated_on' => '2026-12'])]);
    storeListTitles();

    $this->get(route('lists.show', 'top-thrillers'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('list.updatedOn', 'December 2026')
            ->where('list.checkedOn', null));
});

test('a platform list shows its check date', function (): void {
    useCuratedLists(['family-on-netflix' => curatedListData(['platform' => 'netflix'])]);
    storeListTitles(['source_last_fetched_at' => '2026-12-05 10:00:00'], static fn ($factory) => $factory->streamingOn('Netflix'));
    MovieDetail::query()->where('imdb_id', 'tt0000006')->update(['source_last_fetched_at' => '2026-12-02 08:00:00']);

    $this->get(route('lists.show', 'family-on-netflix'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('list.platform', 'Netflix')
            ->where('list.checkedOn', '2 December 2026'));
});

test('an unknown, incomplete or unavailable list is not found', function (): void {
    useCuratedLists([
        'incomplete-list' => curatedListData(),
        'family-on-netflix' => curatedListData(['platform' => 'netflix']),
    ]);
    storeListTitles(['sources' => []]);
    MovieDetail::query()->where('imdb_id', 'tt0000008')->delete();

    $this->get('/lists/no-such-list')->assertNotFound();
    $this->get('/lists/incomplete-list')->assertNotFound();
    $this->get('/lists/family-on-netflix')->assertNotFound();
});

test('a slug outside lowercase letters, digits and dashes is not found', function (string $path): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    storeListTitles();

    $this->get($path)->assertNotFound();
})->with([
    'path traversal' => ['/lists/..%2F..%2F.env'],
    'underscore' => ['/lists/top_thrillers'],
    'uppercase' => ['/lists/Top-Thrillers'],
]);

test('a list page renders its meta on the server', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    storeListTitles();

    $this->get(route('lists.show', 'top-thrillers'))
        ->assertSee('<title inertia>Top Thrillers - MovieGuru</title>', escape: false)
        ->assertSee('<link rel="canonical" href="' . route('lists.show', 'top-thrillers') . '"', escape: false)
        ->assertSee('The best thrillers to watch tonight.');
});

/**
 * @return array<string, mixed> The page's own structured data, keyed by schema type.
 */
function structuredDataByType(string $html): array
{
    preg_match('/<script type="application\/ld\+json" id="page-schema">(.*?)<\/script>/s', $html, $match);
    $schema = json_decode($match[1] ?? '{}', associative: true, flags: JSON_THROW_ON_ERROR);

    return array_column($schema['@graph'] ?? [], null, '@type');
}

test('a list page describes its ranking and breadcrumb to search engines', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData(['title' => 'Thrillers </script> & more'])]);
    storeListTitles(['title' => 'A Pick']);

    $response = $this->get(route('lists.show', 'top-thrillers'));

    $schema = structuredDataByType($response->assertOk()->getContent());
    expect($schema['ItemList'])
        ->name->toBe('Thrillers </script> & more')
        ->numberOfItems->toBe(8)
        ->itemListElement->toHaveCount(8)
        ->and($schema['ItemList']['itemListElement'][1])->toBe([
            '@type' => 'ListItem',
            'position' => 2,
            'url' => url('/movie/tt0000002'),
            'name' => 'A Pick',
        ])
        ->and(array_column($schema['BreadcrumbList']['itemListElement'], 'item'))->toBe([
            url('/'),
            url('/lists'),
            url('/lists/top-thrillers'),
        ]);
});

test('the index describes its lists to search engines', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    storeListTitles();

    $response = $this->get(route('lists.index'));

    $schema = structuredDataByType($response->assertOk()->getContent());
    expect($schema['ItemList']['itemListElement'])->toBe([
        ['@type' => 'ListItem', 'position' => 1, 'url' => url('/lists/top-thrillers'), 'name' => 'Top Thrillers'],
    ]);
});

test('a list page tells link previews what kind of page and site it is', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    storeListTitles();

    $response = $this->get(route('lists.show', 'top-thrillers'));

    $response->assertOk()
        ->assertSee('<meta property="og:type" content="website"', escape: false)
        ->assertSee('<meta property="og:site_name" content="Movie Guru"', escape: false)
        ->assertSee('<meta property="og:image:alt" content="Top Thrillers - MovieGuru"', escape: false)
        ->assertDontSee('icon-96x96.png');
});

test('a list reached through the public folder keeps its real address as canonical in production', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    storeListTitles();
    config()->set('app.url', 'https://movies.example');
    $this->app->detectEnvironment(static fn (): string => 'production');
    new AppServiceProvider($this->app)->boot();

    $response = $this->call('GET', 'https://movies.example/public/lists/top-thrillers', server: [
        'SCRIPT_NAME' => '/public/index.php',
        'SCRIPT_FILENAME' => public_path('index.php'),
    ]);
    // Booting as production sets this static callback, which would hide lazy loading from every later test.
    Model::handleLazyLoadingViolationUsing(null);

    $response->assertOk()
        ->assertSee('<link rel="canonical" href="https://movies.example/lists/top-thrillers"', escape: false);
});
