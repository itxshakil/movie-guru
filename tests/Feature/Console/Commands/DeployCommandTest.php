<?php

declare(strict_types=1);

use App\Console\Commands\DeployCommand;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Console\ClosureCommand;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/**
 * Takes a real command's place and notes each run, so a test never touches this copy's caches or database.
 */
function standInFor(string $signature, ArrayObject $ran, int $exitCode = 0): void
{
    $command = new ClosureCommand($signature, function () use ($ran, $exitCode): int {
        /** @var ClosureCommand $this */
        $ran[] = [$this->getName(), array_filter(array_intersect_key($this->options(), ['except' => 1, 'force' => 1]))];

        return $exitCode;
    });

    app(Kernel::class)->registerCommand($command);
}

beforeEach(function (): void {
    $this->ran = new ArrayObject();
    $this->envDirectory = storage_path('framework/testing/deploy-' . uniqid());
    File::ensureDirectoryExists($this->envDirectory);
    File::put($this->envDirectory . '/.env', '');
    $this->app->useEnvironmentPath($this->envDirectory);
    $this->app->detectEnvironment(static fn (): string => 'production');

    standInFor('optimize:clear {--except=}', $this->ran);
    standInFor('migrate {--force}', $this->ran);
    standInFor('optimize', $this->ran);
});

afterEach(function (): void {
    $this->app->detectEnvironment(static fn (): string => 'testing');
    File::deleteDirectory($this->envDirectory);
});

test('on the server it clears the caches, migrates, caches again and asks for a list warm-up', function (): void {
    $this->artisan('app:deploy')->assertSuccessful();

    expect($this->ran->getArrayCopy())->toBe([
        ['optimize:clear', ['except' => 'cache']],
        ['migrate', ['force' => true]],
        ['optimize', []],
    ])
        ->and(Cache::get(DeployCommand::WARM_LISTS_KEY))->toBeTrue();
});

test('it does nothing on other machines', function (string $environment): void {
    $this->app->detectEnvironment(static fn (): string => $environment);

    $this->artisan('app:deploy')->assertSuccessful();

    expect($this->ran->getArrayCopy())->toBe([])->and(Cache::has(DeployCommand::WARM_LISTS_KEY))->toBeFalse();
})->with(['local', 'testing']);

test('it does nothing before there is an env file', function (): void {
    File::delete($this->envDirectory . '/.env');

    $this->artisan('app:deploy')->assertSuccessful();

    expect($this->ran->getArrayCopy())->toBe([]);
});

test('a failed migration stops the deploy', function (): void {
    standInFor('migrate {--force}', $this->ran, exitCode: 1);

    expect(fn () => $this->artisan('app:deploy')->run())
        ->toThrow(RuntimeException::class, 'The deploy stopped: "migrate" failed.')
        ->and(array_column($this->ran->getArrayCopy(), 0))->toBe(['optimize:clear', 'migrate'])
        ->and(Cache::has(DeployCommand::WARM_LISTS_KEY))->toBeFalse();
});

test('composer runs it after both install and update', function (): void {
    $scripts = File::json(base_path('composer.json'))['scripts'];

    expect($scripts['post-install-cmd'])->toBe('@php artisan app:deploy --ansi')
        ->and($scripts['post-update-cmd'])->toContain('@php artisan app:deploy --ansi');
});

test('the scheduler warms the lists once after a deploy', function (): void {
    $event = collect(resolve(Schedule::class)->events())->sole(
        static fn (Event $event): bool => str_ends_with((string) $event->command, 'lists:warm') && $event->expression === '* * * * *',
    );

    expect($event->filtersPass($this->app))->toBeFalse();

    Cache::forever(DeployCommand::WARM_LISTS_KEY, true);

    expect($event->filtersPass($this->app))->toBeTrue()
        ->and($event->filtersPass($this->app))->toBeFalse();
});
