<?php

declare(strict_types=1);

use App\DTOs\SlowQuery;
use App\Notifications\SlowQuerySummary;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->logDirectory = storage_path('framework/testing/slow-query-' . uniqid());
    config()->set('logging.channels.slow-query.path', $this->logDirectory . '/slow-query.log');
    config()->set('database.slow_query_ms', 500);
    config()->set('mail.admin.address', 'admin@movieguru.test');
    Log::forgetChannel('slow-query');
    Notification::fake();
    $this->withoutDefer();
});

afterEach(function (): void {
    Log::forgetChannel('slow-query');
    File::deleteDirectory($this->logDirectory);
});

test('many fast queries that add up to a slow request are not reported', function (): void {
    foreach (range(1, 20) as $ignored) {
        DB::connection()->logQuery('select * from `movie_details` where `imdb_id` = ?', ['tt0111161'], 450.0);
    }

    $this->travel(1)->days();
    $this->artisan('admin:slow-queries')->assertSuccessful();

    expect(File::exists($this->logDirectory))->toBeFalse();
    Notification::assertNothingSent();
});

test('slow queries arrive as one email the next day, grouped by query', function (): void {
    DB::connection()->logQuery('select * from `searches` where `id` in (?, ?)', [1, 2], 700.0);
    DB::connection()->logQuery('select * from `searches` where `id` in (?, ?, ?)', [1, 2, 3], 900.0);
    DB::connection()->logQuery('select count(*) from `movie_details`', [], 1500.0);
    Notification::assertNothingSent();

    $this->travel(1)->days();
    $this->artisan('admin:slow-queries')->assertSuccessful();

    Notification::assertSentOnDemandTimes(SlowQuerySummary::class, 1);
    Notification::assertSentOnDemand(
        SlowQuerySummary::class,
        static fn (SlowQuerySummary $summary, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'admin@movieguru.test'
            && array_map(static fn (SlowQuery $query): array => [$query->sql, $query->count, $query->slowestMs], $summary->queries) === [
                ['select count(*) from `movie_details`', 1, 1500.0],
                ['select * from `searches` where `id` in (?, ...)', 2, 900.0],
            ],
    );
});

test('visitor details in the bindings are never written down', function (): void {
    DB::connection()->logQuery('insert into `show_page_analytics` (`ip_address`) values (?)', ['203.0.113.7'], 800.0);

    $written = implode('', array_map(static fn (SplFileInfo $file): string => File::get($file->getPathname()), File::files($this->logDirectory)));

    expect($written)->toContain('show_page_analytics')->not->toContain('203.0.113.7');
});

test('the email shows the ten slowest queries and counts the rest', function (): void {
    $queries = array_map(static fn (int $number): SlowQuery => new SlowQuery("select {$number}", 3, 2000.0 - $number), range(1, 12));

    $html = (string) new SlowQuerySummary('2026-12-28', $queries)->toMail(new AnonymousNotifiable())->render();

    expect($html)
        ->toContain('2.00 seconds at worst')
        ->toContain('select 10<')
        ->toContain('slow 3 times')
        ->toContain('2 more in the slow-query log.')
        ->not->toContain('select 11<');
});
