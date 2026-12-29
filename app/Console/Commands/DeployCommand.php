<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Composer runs this at the end of every install (composer.json), and the server installs on every push.
 */
#[AsCommand(name: 'app:deploy', description: 'Run new migrations and rebuild the caches after a deploy')]
final class DeployCommand extends Command
{
    /** Set by a deploy; the scheduler then runs lists:warm once, which can outlast Composer's five-minute limit. */
    public const string WARM_LISTS_KEY = 'deploy:warm-lists';

    protected $signature = 'app:deploy';

    public function handle(): int
    {
        // Without a .env Laravel calls itself production: that is CI or a fresh clone, not the server.
        if (! $this->laravel->isProduction() || ! is_file($this->laravel->environmentFilePath())) {
            $this->info('Not the server, so there is nothing to deploy.');

            return self::SUCCESS;
        }

        // The cache store stays: it holds the rate limits and the crawler budget.
        $this->runStep('optimize:clear', ['--except' => 'cache']);
        $this->runStep('migrate', ['--force' => true]);
        $this->runStep('optimize');

        Cache::forever(self::WARM_LISTS_KEY, true);

        return self::SUCCESS;
    }

    /**
     * Thrown rather than returned, so a failed deploy is reported by email like any other error.
     *
     * @param array<string, bool|string> $options
     */
    private function runStep(string $command, array $options = []): void
    {
        if ($this->call($command, $options) !== self::SUCCESS) {
            throw new RuntimeException("The deploy stopped: \"{$command}\" failed.");
        }
    }
}
