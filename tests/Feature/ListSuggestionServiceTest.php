<?php

declare(strict_types=1);

use App\Models\MovieDetail;
use App\Services\ListSuggestionService;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->start = CarbonImmutable::parse('2026-11-01 00:00:00');
    $this->end = CarbonImmutable::parse('2026-11-30 23:59:59');
    $this->duringPeriod = '2026-11-15 12:00:00';
});

/**
 * A title stored during the digest period that matches the test list's rules unless overridden.
 *
 * @param array<string, mixed> $attributes
 */
function candidate(string $imdbId, array $attributes = []): MovieDetail
{
    return MovieDetail::factory()->create([
        'imdb_id' => $imdbId,
        'title' => 'Candidate ' . $imdbId,
        'type' => 'movie',
        'genre' => 'Crime, Thriller',
        'imdb_rating' => '8.5',
        'created_at' => '2026-11-15 12:00:00',
        'details' => ['Language' => 'Hindi, English', 'Rated' => 'U'],
        ...$attributes,
    ]);
}

test('it suggests matching titles stored during the period, best rated first, at most five', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    storeListTitles(['imdb_rating' => '7.9']);
    foreach (['8.1', '9.0', '8.4', '8.8', '8.2', '8.0'] as $index => $rating) {
        candidate(sprintf('tt10000%02d', $index), ['imdb_rating' => $rating]);
    }

    $suggestions = resolve(ListSuggestionService::class)->forPeriod($this->start, $this->end);

    expect($suggestions)->toHaveCount(1)
        ->and($suggestions[0]->slug)->toBe('top-thrillers')
        ->and($suggestions[0]->title)->toBe('Top Thrillers')
        ->and(array_column($suggestions[0]->titles, 'imdb_rating'))->toBe(['9.0', '8.8', '8.4', '8.2', '8.1'])
        ->and($suggestions[0]->titles[0])->toHaveKeys(['imdb_id', 'title', 'year', 'imdb_rating']);
});

test('it skips titles that do not belong on the list', function (array $attributes): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    storeListTitles(['imdb_rating' => '7.9']);
    candidate('tt1000099', $attributes);

    expect(resolve(ListSuggestionService::class)->forPeriod($this->start, $this->end))->toBeEmpty();
})->with([
    'stored before the period' => [['created_at' => '2026-10-20 12:00:00']],
    'stored after the period' => [['created_at' => '2026-12-02 12:00:00']],
    'a series on a movie list' => [['type' => 'series']],
    'another genre' => [['genre' => 'Comedy, Romance']],
    'below the rule minimum' => [['imdb_rating' => '7.2']],
    'not above the lowest pick' => [['imdb_rating' => '7.9']],
]);

test('it skips titles already on the list', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);
    storeListTitles(['imdb_rating' => '7.9', 'created_at' => '2026-11-15 12:00:00', 'genre' => 'Thriller']);
    MovieDetail::query()->where('imdb_id', 'tt0000001')->update(['imdb_rating' => '9.5']);

    expect(resolve(ListSuggestionService::class)->forPeriod($this->start, $this->end))->toBeEmpty();
});

test('it applies the language and rating rules', function (array $details, bool $isSuggested): void {
    useCuratedLists(['indian-family' => curatedListData([
        'suggest' => ['genres' => ['Thriller'], 'min_rating' => 7.5, 'language' => 'Hindi', 'rated' => ['U', 'PG']],
    ])]);
    storeListTitles(['imdb_rating' => '7.9']);
    candidate('tt1000099', ['details' => $details]);

    expect(resolve(ListSuggestionService::class)->forPeriod($this->start, $this->end) !== [])->toBe($isSuggested);
})->with([
    'hindi and rated U' => [['Language' => 'Hindi, English', 'Rated' => 'U'], true],
    'english only' => [['Language' => 'English', 'Rated' => 'U'], false],
    'adults only' => [['Language' => 'Hindi', 'Rated' => 'A'], false],
]);

test('it only suggests titles on the platform for platform lists', function (string $service, bool $isSuggested): void {
    useCuratedLists(['family-on-netflix' => curatedListData(['platform' => 'netflix'])]);
    storeListTitles(['imdb_rating' => '7.9']);
    $candidate = candidate('tt1000099');
    $candidate->update(['sources' => [['availability' => ['name' => $service, 'type' => 'sub', 'region' => 'IN'], 'meta' => null]]]);

    expect(resolve(ListSuggestionService::class)->forPeriod($this->start, $this->end) !== [])->toBe($isSuggested);
})->with([
    'on netflix' => ['Netflix', true],
    'on another service' => ['Prime Video', false],
]);
