<?php

declare(strict_types=1);

use App\Actions\RefreshStreamingSources;
use App\Enums\StreamingPlatform;
use App\Models\MovieDetail;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('services.watchmode.key', 'key-one');
});

test('it saves india sources and the fetch time', function (): void {
    Http::fake([
        'api.watchmode.com/v1/title/tt7000020/sources/*' => Http::response([
            ['source_id' => 203, 'name' => 'Netflix', 'type' => 'sub', 'region' => 'IN', 'web_url' => 'https://www.netflix.com/title/1'],
        ]),
        'api.watchmode.com/v1/sources/*' => Http::response([
            ['id' => 203, 'name' => 'Netflix', 'type' => 'sub', 'logo_100px' => 'https://cdn.example/netflix.png'],
        ]),
    ]);
    $movie = MovieDetail::factory()->create(['imdb_id' => 'tt7000020', 'source_last_fetched_at' => now()->subYear()]);

    $isRefreshed = resolve(RefreshStreamingSources::class)->handle('tt7000020');

    $movie->refresh();
    expect($isRefreshed)->toBeTrue()
        ->and(StreamingPlatform::Netflix->isAvailableIn($movie->sources))->toBeTrue()
        ->and($movie->source_last_fetched_at->isToday())->toBeTrue();
});

test('it leaves stored sources untouched when watchmode returns nothing', function (): void {
    Http::fake([
        'api.watchmode.com/v1/title/tt7000021/sources/*' => Http::response([]),
        'api.watchmode.com/v1/sources/*' => Http::response([
            ['id' => 203, 'name' => 'Netflix', 'type' => 'sub', 'logo_100px' => 'https://cdn.example/netflix.png'],
        ]),
    ]);
    $movie = MovieDetail::factory()->streamingOn('Netflix')->create([
        'imdb_id' => 'tt7000021',
        'source_last_fetched_at' => '2026-11-01 10:00:00',
    ]);

    $isRefreshed = resolve(RefreshStreamingSources::class)->handle('tt7000021');

    $movie->refresh();
    expect($isRefreshed)->toBeFalse()
        ->and(StreamingPlatform::Netflix->isAvailableIn($movie->sources))->toBeTrue()
        ->and($movie->source_last_fetched_at->toDateTimeString())->toBe('2026-11-01 10:00:00');
});
