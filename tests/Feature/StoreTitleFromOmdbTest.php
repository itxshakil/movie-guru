<?php

declare(strict_types=1);

use App\Actions\StoreTitleFromOmdb;
use App\Models\MovieDetail;
use App\Services\BotFetchBudget;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::preventStrayRequests();
});

test('it stores a title from omdb before returning it', function (): void {
    Http::fake(['omdbapi.com/*' => Http::response([
        'Response' => 'True',
        'Title' => 'The Shawshank Redemption',
        'Year' => '1994',
        'Released' => '14 Oct 1994',
        'Poster' => 'https://example.com/shawshank.jpg',
        'Type' => 'movie',
        'imdbRating' => '9.3',
        'Genre' => 'Drama',
        'imdbID' => 'tt0111161',
    ])]);

    $movie = resolve(StoreTitleFromOmdb::class)->handle('tt0111161');

    expect($movie)->toBeInstanceOf(MovieDetail::class)
        ->and($movie->title)->toBe('The Shawshank Redemption');
    $this->assertDatabaseHas('movie_details', ['imdb_id' => 'tt0111161', 'views' => 0]);
});

test('it returns null and stores nothing when omdb has no such title', function (): void {
    Http::fake(['omdbapi.com/*' => Http::response(['Response' => 'False', 'Error' => 'Incorrect IMDb ID.'])]);
    Exceptions::fake();

    $movie = resolve(StoreTitleFromOmdb::class)->handle('tt0000009');

    expect($movie)->toBeNull();
    $this->assertDatabaseMissing('movie_details', ['imdb_id' => 'tt0000009']);
});

test('it stores a title with a perfect rating', function (): void {
    Http::fake(['omdbapi.com/*' => Http::response([
        'Response' => 'True',
        'Title' => 'Matthew and Yoshi Play Hide and Seek',
        'Year' => '2023',
        'Released' => '03 Jun 2023',
        'Poster' => 'N/A',
        'Type' => 'movie',
        'imdbRating' => '10.0',
        'imdbVotes' => '15',
        'Genre' => 'Short, Family',
        'imdbID' => 'tt33838408',
    ])]);

    resolve(StoreTitleFromOmdb::class)->handle('tt33838408');

    expect((float) MovieDetail::query()->where('imdb_id', 'tt33838408')->value('imdb_rating'))->toBe(10.0);
});

test('it does not spend the crawler budget', function (): void {
    config()->set('omdb.bot_daily_budget', 1);
    Http::fake(['omdbapi.com/*' => Http::response([
        'Response' => 'True',
        'Title' => 'Heat',
        'Year' => '1995',
        'Type' => 'movie',
        'Released' => '15 Dec 1995',
        'Poster' => 'N/A',
        'Genre' => 'Crime',
        'imdbID' => 'tt0113277',
    ])]);

    resolve(StoreTitleFromOmdb::class)->handle('tt0113277');

    expect(resolve(BotFetchBudget::class)->spend())->toBeTrue();
});
