<?php

declare(strict_types=1);

use App\Console\Commands\DeployCommand;
use App\Jobs\HeartBeat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Schedule::job(new HeartBeat())->everyMinute();
Schedule::command('sitemap:generate')
    ->dailyAt('02:00')->timezone('Asia/Kolkata');

Schedule::command('newsletter:send weekly')
    ->saturdays()->at('18:00');

Schedule::command('newsletter:send monthly')
    ->lastDayOfMonth('18:00');

Schedule::command('admin:digest weekly')
    ->mondays()->at('08:00');

Schedule::command('admin:digest monthly')
    ->monthlyOn(1, '08:00');

Schedule::command('admin:slow-queries')
    ->dailyAt('08:00');

Schedule::command('lists:warm')
    ->dailyAt('03:00')->timezone('Asia/Kolkata');

// Once after each deploy, so new lists do not wait for the nightly run.
Schedule::command('lists:warm')
    ->everyMinute()
    ->when(static fn (): bool => Cache::pull(DeployCommand::WARM_LISTS_KEY) === true);

Schedule::command('lists:warm --platforms')
    ->sundays()->at('03:30')->timezone('Asia/Kolkata');
