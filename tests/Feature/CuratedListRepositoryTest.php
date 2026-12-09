<?php

declare(strict_types=1);

use App\Enums\StreamingPlatform;
use App\Exceptions\InvalidCuratedListException;
use App\Services\CuratedListRepository;

test('it loads a list file into a curated list in file order', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);

    $list = resolve(CuratedListRepository::class)->find('top-thrillers');

    expect($list->slug)->toBe('top-thrillers')
        ->and($list->title)->toBe('Top Thrillers')
        ->and($list->type)->toBe('movie')
        ->and($list->platform)->toBeNull()
        ->and($list->updatedOn->format('Y-m-d'))->toBe('2026-12-01')
        ->and($list->entries)->toHaveCount(8)
        ->and($list->entries[0]->imdbId)->toBe('tt0000001')
        ->and($list->entries[0]->why)->toBe('Reason 1.')
        ->and($list->suggest->genres)->toBe(['Thriller'])
        ->and($list->suggest->minRating)->toBe(7.5);
});

test('it reads the platform of a platform list', function (): void {
    useCuratedLists(['family-on-netflix' => curatedListData(['platform' => 'netflix'])]);

    $list = resolve(CuratedListRepository::class)->find('family-on-netflix');

    expect($list->platform)->toBe(StreamingPlatform::Netflix);
});

test('it lists every file keyed by slug in file name order', function (): void {
    useCuratedLists(['b-list' => curatedListData(), 'a-list' => curatedListData()]);

    expect(array_keys(resolve(CuratedListRepository::class)->all()))->toBe(['a-list', 'b-list']);
});

test('it rejects an invalid list file', function (array $overrides, string $reason): void {
    useCuratedLists(['broken-list' => curatedListData($overrides)]);

    expect(fn () => resolve(CuratedListRepository::class)->all())
        ->toThrow(InvalidCuratedListException::class, 'broken-list')
        ->and(fn () => resolve(CuratedListRepository::class)->all())
        ->toThrow(InvalidCuratedListException::class, $reason);
})->with([
    'fewer than 8 entries' => [['entries' => [['imdb_id' => 'tt0000001', 'why' => 'x']]], 'entries'],
    'duplicate imdb id' => [['entries' => array_fill(0, 8, ['imdb_id' => 'tt0000001', 'why' => 'x'])], 'duplicate'],
    'malformed imdb id' => [['entries' => array_map(static fn (int $n): array => ['imdb_id' => 'bad' . $n, 'why' => 'x'], range(1, 8))], 'imdb'],
    'unknown type' => [['type' => 'podcast'], 'type'],
    'unknown platform' => [['platform' => 'hulu'], 'platform'],
    'missing title' => [['title' => ''], 'title'],
    'malformed updated_on' => [['updated_on' => 'December'], 'updated_on'],
    'missing suggest rules' => [['suggest' => []], 'suggest'],
]);

test('it picks up an edited list file without clearing the cache', function (): void {
    $directory = useCuratedLists(['top-thrillers' => curatedListData()]);
    resolve(CuratedListRepository::class)->all();
    file_put_contents($directory . '/top-thrillers.php', '<?php return ' . var_export(curatedListData(['title' => 'Edited']), true) . ';');

    $list = resolve(CuratedListRepository::class)->find('top-thrillers');

    expect($list->title)->toBe('Edited');
});

test('it finds nothing for an unknown slug', function (): void {
    useCuratedLists(['top-thrillers' => curatedListData()]);

    expect(resolve(CuratedListRepository::class)->find('nope'))->toBeNull();
});
