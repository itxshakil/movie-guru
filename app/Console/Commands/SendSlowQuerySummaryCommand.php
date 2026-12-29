<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Notifications\SlowQuerySummary;
use App\Services\Core\AdminAlerter;
use App\Services\Core\SlowQueryLog;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'admin:slow-queries', description: "Email the admin yesterday's slow queries, if there were any")]
final class SendSlowQuerySummaryCommand extends Command
{
    protected $signature = 'admin:slow-queries';

    public function handle(SlowQueryLog $slowQueryLog, AdminAlerter $adminAlerter): int
    {
        $yesterday = CarbonImmutable::yesterday();
        $queries = $slowQueryLog->forDay($yesterday);

        if ($queries === []) {
            $this->info('No slow queries yesterday.');

            return self::SUCCESS;
        }

        $adminAlerter->send('slow-queries', new SlowQuerySummary($yesterday->toDateString(), $queries));
        $this->info(sprintf('Sent %d slow queries.', count($queries)));

        return self::SUCCESS;
    }
}
