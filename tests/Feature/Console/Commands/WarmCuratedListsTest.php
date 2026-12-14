<?php

declare(strict_types=1);

use App\Models\MovieDetail;
use App\Notifications\CuratedListsNeedAttention;
use App\Services\CuratedListService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Fakes OMDb so every ID resolves to a valid title, except the given IDs, which OMDb does not know, and the
 * given broken IDs, whose details cannot be saved (no year).
 *
 * @param list<string> $unknownIds
 * @param list<string> $brokenIds
 */
function fakeOmdbTitles(array $unknownIds = [], array $brokenIds = []): void
{
    Http::fake([
        'omdbapi.com/*' => static function (Request $request) use ($unknownIds, $brokenIds) {
            $imdbId = (string) $request['i'];

            if (in_array($imdbId, $unknownIds, true)) {
                return Http::response(['Response' => 'False', 'Error' => 'Incorrect IMDb ID.']);
            }

            return Http::response(array_filter([
                'Response' => 'True',
                'Title' => 'Title ' . $imdbId,
                'Year' => in_array($imdbId, $brokenIds, true) ? null : '2001',
                'Released' => '01 Jan 2001',
                'Poster' => 'https://example.com/' . $imdbId . '.jpg',
                'Type' => 'movie',
                'imdbRating' => '8.1',
                'Genre' => 'Thriller',
                'imdbID' => $imdbId,
            ], static fn (?string $value): bool => $value !== null));
        },
    ]);
}

/**
 * Fakes WatchMode so each listed title streams on the given service in India, or returns nothing when null.
 *
 * @param array<string, string|null> $servicesByImdbId
 */
function fakeWatchModeServices(array $servicesByImdbId): void
{
    config()->set('services.watchmode.key', 'key-one');
    $fakes = ['api.watchmode.com/v1/sources/*' => Http::response([
        ['id' => 203, 'name' => 'Netflix', 'type' => 'sub', 'logo_100px' => 'https://cdn.example/netflix.png'],
        ['id' => 26, 'name' => 'Prime Video', 'type' => 'sub', 'logo_100px' => 'https://cdn.example/prime.png'],
    ])];

    foreach ($servicesByImdbId as $imdbId => $service) {
        $fakes['api.watchmode.com/v1/title/' . $imdbId . '/sources/*'] = Http::response($service === null ? [] : [
            ['source_id' => $service === 'Netflix' ? 203 : 26, 'name' => $service, 'type' => 'sub', 'region' => 'IN'],
        ]);
    }

    Http::fake($fakes);
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    Storage::fake('public');
    Exceptions::fake();
    Notification::fake();
    config()->set('mail.admin.address', 'admin@example.com');
});

test('it stores every missing title and exits successfully', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    fakeOmdbTitles();

    $this->artisan('lists:warm')->assertSuccessful();

    expect(MovieDetail::query()->count())->toBe(8)
        ->and(resolve(CuratedListService::class)->published('top-thrillers'))->not->toBeNull();
});

test('it draws share images for the published lists', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    fakeOmdbTitles();
    $image = imagecreatetruecolor(20, 30);
    ob_start();
    imagejpeg($image);
    Http::fake(['example.com/*' => Http::response((string) ob_get_clean())]);

    $this->artisan('lists:warm')->assertSuccessful();

    expect(Storage::disk('public')->files('share/lists/top-thrillers'))->toHaveCount(1);
});

test('it skips titles already stored', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    MovieDetail::factory()->create(['imdb_id' => 'tt0000001']);
    MovieDetail::factory()->create(['imdb_id' => 'tt0000002']);
    fakeOmdbTitles();

    $this->artisan('lists:warm')->assertSuccessful();

    Http::assertSentCount(6);
});

test('it fetches a title shared by two lists once', function (): void {
    useCuratedLists(['list-one' => curatedListData(), 'list-two' => curatedListData()]);
    fakeOmdbTitles();

    $this->artisan('lists:warm')->assertSuccessful();

    Http::assertSentCount(8);
});

test('it reports a bad id, still stores the rest and fails', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    fakeOmdbTitles(unknownIds: ['tt0000003']);

    $this->artisan('lists:warm')
        ->expectsOutputToContain('Could not store tt0000003 for list top-thrillers')
        ->expectsOutputToContain('top-thrillers is not published')
        ->assertFailed();

    expect(MovieDetail::query()->count())->toBe(7);
});

test('it keeps going when one title cannot be saved', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    fakeOmdbTitles(brokenIds: ['tt0000002']);

    $this->artisan('lists:warm')
        ->expectsOutputToContain('Could not store tt0000002 for list top-thrillers')
        ->assertFailed();

    expect(MovieDetail::query()->pluck('imdb_id')->all())->not->toContain('tt0000002')
        ->and(MovieDetail::query()->count())->toBe(7);
});

test('it stops after the limit', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    fakeOmdbTitles();

    $this->artisan('lists:warm', ['--limit' => 2])->assertFailed();

    Http::assertSentCount(2);
});

test('it refreshes platform sources only with the platforms option', function (): void {
    useCuratedLists(['family-on-netflix' => curatedListData(['platform' => 'netflix'])]);
    MovieDetail::factory()->count(8)->sequence(fn ($sequence): array => [
        'imdb_id' => sprintf('tt%07d', $sequence->index + 1),
        'source_last_fetched_at' => now()->subWeek(),
    ])->create();
    fakeWatchModeServices(array_fill_keys(array_map(static fn (int $n): string => sprintf('tt%07d', $n), range(1, 8)), 'Netflix'));

    $this->artisan('lists:warm')->assertFailed();
    Http::assertNothingSent();

    $this->artisan('lists:warm', ['--platforms' => true])->assertSuccessful();

    expect(resolve(CuratedListService::class)->published('family-on-netflix'))->not->toBeNull();
});

test('it names a pick that left its platform', function (): void {
    useCuratedLists(['family-on-netflix' => curatedListData(['platform' => 'netflix'])]);
    MovieDetail::factory()->count(8)->sequence(fn ($sequence): array => [
        'imdb_id' => sprintf('tt%07d', $sequence->index + 1),
        'title' => 'Film ' . ($sequence->index + 1),
        'source_last_fetched_at' => now()->subWeek(),
    ])->create();
    $services = array_fill_keys(array_map(static fn (int $n): string => sprintf('tt%07d', $n), range(1, 8)), 'Netflix');
    fakeWatchModeServices([...$services, 'tt0000004' => 'Prime Video']);

    $this->artisan('lists:warm', ['--platforms' => true])
        ->expectsOutputToContain('Film 4 is not on Netflix in India (list family-on-netflix)')
        ->assertFailed();
});

test('it keeps the last result when watchmode returns nothing', function (): void {
    useCuratedLists(['family-on-netflix' => curatedListData(['platform' => 'netflix'])]);
    MovieDetail::factory()->count(8)->streamingOn('Netflix')
        ->sequence(fn ($sequence): array => ['imdb_id' => sprintf('tt%07d', $sequence->index + 1), 'source_last_fetched_at' => now()->subWeek()])->create();
    fakeWatchModeServices(array_fill_keys(array_map(static fn (int $n): string => sprintf('tt%07d', $n), range(1, 8)), null));

    $this->artisan('lists:warm', ['--platforms' => true])->assertSuccessful();

    expect(resolve(CuratedListService::class)->published('family-on-netflix'))->not->toBeNull();
});

test('it is scheduled daily for titles and weekly for platforms', function (): void {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('lists:warm')
        ->expectsOutputToContain('lists:warm --platforms');
});

test('it emails the admin what keeps a list hidden', function (): void {
    $this->withoutDefer();
    useCuratedLists(['family-on-netflix' => curatedListData(['platform' => 'netflix'])]);
    MovieDetail::factory()->count(8)->sequence(fn ($sequence): array => [
        'imdb_id' => sprintf('tt%07d', $sequence->index + 1),
        'title' => 'Film ' . ($sequence->index + 1),
        'source_last_fetched_at' => now()->subWeek(),
    ])->create();
    $services = array_fill_keys(array_map(static fn (int $n): string => sprintf('tt%07d', $n), range(1, 8)), 'Netflix');
    fakeWatchModeServices([...$services, 'tt0000004' => 'Prime Video']);

    $this->artisan('lists:warm', ['--platforms' => true])->assertFailed();

    Notification::assertSentOnDemand(
        CuratedListsNeedAttention::class,
        fn (CuratedListsNeedAttention $notification): bool => in_array('Film 4 is not on Netflix in India (list family-on-netflix)', $notification->problems, true),
    );
});

test('it sends no email when every list is published', function (): void {
    $this->withoutDefer();
    useCuratedLists(['top-thrillers' => curatedListData()]);
    fakeOmdbTitles();

    $this->artisan('lists:warm')->assertSuccessful();

    Notification::assertNothingSent();
});

test('a pick that leaves its platform hides a published list straight away', function (): void {
    useCuratedLists(['family-on-netflix' => curatedListData(['platform' => 'netflix'])]);
    MovieDetail::factory()->count(8)->streamingOn('Netflix')
        ->sequence(fn ($sequence): array => ['imdb_id' => sprintf('tt%07d', $sequence->index + 1), 'source_last_fetched_at' => now()->subWeek()])->create();
    expect(resolve(CuratedListService::class)->published('family-on-netflix'))->not->toBeNull();
    $services = array_fill_keys(array_map(static fn (int $n): string => sprintf('tt%07d', $n), range(1, 8)), 'Netflix');
    fakeWatchModeServices([...$services, 'tt0000004' => 'Prime Video']);

    $this->artisan('lists:warm', ['--platforms' => true])->assertFailed();

    expect(resolve(CuratedListService::class)->published('family-on-netflix'))->toBeNull();
});

test('it says picks were not checked when watchmode returns nothing for them', function (): void {
    useCuratedLists(['family-on-netflix' => curatedListData(['platform' => 'netflix'])]);
    MovieDetail::factory()->count(8)->sequence(fn ($sequence): array => [
        'imdb_id' => sprintf('tt%07d', $sequence->index + 1),
        'title' => 'Film ' . ($sequence->index + 1),
        'sources' => null,
        'source_last_fetched_at' => null,
    ])->create();
    fakeWatchModeServices(array_fill_keys(array_map(static fn (int $n): string => sprintf('tt%07d', $n), range(1, 8)), null));

    $this->artisan('lists:warm', ['--platforms' => true])
        ->expectsOutputToContain('Film 4 has not been checked on Netflix yet (list family-on-netflix)')
        ->expectsOutputToContain('WatchMode returned nothing for 8 titles')
        ->doesntExpectOutputToContain('is not on Netflix')
        ->assertFailed();
});

test('it skips picks whose streaming sources were checked in the last six days', function (): void {
    useCuratedLists(['family-on-netflix' => curatedListData(['platform' => 'netflix'])]);
    MovieDetail::factory()->count(8)->streamingOn('Netflix')
        ->sequence(fn ($sequence): array => [
            'imdb_id' => sprintf('tt%07d', $sequence->index + 1),
            'source_last_fetched_at' => $sequence->index === 0 ? now()->subDays(8) : now()->subDays(2),
        ])->create();
    fakeWatchModeServices(array_fill_keys(array_map(static fn (int $n): string => sprintf('tt%07d', $n), range(1, 8)), 'Netflix'));

    $this->artisan('lists:warm', ['--platforms' => true])->assertSuccessful();

    Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), 'title/tt0000001/sources'));
    Http::assertNotSent(static fn (Request $request): bool => str_contains($request->url(), 'title/tt0000002/sources'));
});
