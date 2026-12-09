<?php

declare(strict_types=1);

use App\Models\MovieDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/*
 |--------------------------------------------------------------------------
 | Test Case
 |--------------------------------------------------------------------------
 |
 | The closure you provide to your test functions is always bound to a specific PHPUnit test
 | case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
 | need to change it using the "uses()" function to bind a different classes or traits.
 |
 */

uses(TestCase::class, RefreshDatabase::class)->in('Feature');

/*
 |--------------------------------------------------------------------------
 | Expectations
 |--------------------------------------------------------------------------
 |
 | When you're writing tests, you often need to check that values meet certain conditions. The
 | "expect()" function gives you access to a set of "expectations" methods that you can use
 | to assert different things. Of course, you may extend the Expectation API at any time.
 |
 */

expect()->extend('toBeOne', fn () => $this->toBe(1));

/*
 |--------------------------------------------------------------------------
 | Functions
 |--------------------------------------------------------------------------
 |
 | While Pest is very powerful out-of-the-box, you may have some testing code specific to your
 | project that you don't want to repeat in every file. Here you can also expose helpers as
 | global functions to help you to reduce the number of lines of code in your test files.
 |
 */

const BROWSER_USER_AGENT = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';

const CRAWLER_USER_AGENT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

/**
 * Headers a real browser or crawler sends, so the bot check decides by user agent alone.
 *
 * @return array<string, string>
 */
function requestHeadersFor(string $userAgent): array
{
    return [
        'User-Agent' => $userAgent,
        'Accept-Language' => 'en-US,en;q=0.9',
        'Accept-Encoding' => 'gzip, deflate, br',
    ];
}

function fakeOmdbSearchResponse(string $totalResults = '25'): void
{
    Http::fake([
        'omdbapi.com/*' => Http::response([
            'Response' => 'True',
            'totalResults' => $totalResults,
            'Search' => [
                ['Title' => 'Batman Begins', 'Year' => '2005', 'Type' => 'movie', 'imdbID' => 'tt0372784', 'Poster' => 'N/A'],
            ],
        ]),
    ]);
}

/**
 * A valid curated list file's contents, with eight entries tt0000001 to tt0000008 unless overridden.
 *
 * @param  array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function curatedListData(array $overrides = []): array
{
    return [
        'title' => 'Top Thrillers',
        'intro' => 'Films that keep you on the edge of your seat.',
        'description' => 'The best thrillers to watch tonight.',
        'type' => 'movie',
        'updated_on' => '2026-12',
        'suggest' => ['genres' => ['Thriller'], 'min_rating' => 7.5],
        'entries' => array_map(
            static fn (int $number): array => ['imdb_id' => sprintf('tt%07d', $number), 'why' => 'Reason ' . $number . '.'],
            range(1, 8),
        ),
        ...$overrides,
    ];
}

/**
 * Writes the given lists (slug => file contents) to a fresh directory and points the app at it.
 *
 * @param array<string, array<string, mixed>> $lists
 */
function useCuratedLists(array $lists): string
{
    $directory = sys_get_temp_dir() . '/curated-lists-' . bin2hex(random_bytes(6));
    mkdir($directory);
    register_shutdown_function(static fn () => array_map(unlink(...), (array) glob($directory . '/*')) && rmdir($directory));

    foreach ($lists as $slug => $data) {
        file_put_contents(sprintf('%s/%s.php', $directory, $slug), '<?php return ' . var_export($data, true) . ';');
    }

    config()->set('lists.path', $directory);

    return $directory;
}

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
