<?php

declare(strict_types=1);

use App\Notifications\DatabaseApproachingMaxConnections;
use App\Services\Core\AdminAlerter;
use Illuminate\Database\Events\DatabaseBusy;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * A request that raises an alert while it is being answered.
 */
function registerAlertingRoute(): void
{
    Route::get('/_test/alert', static function (): string {
        event(new DatabaseBusy('mysql', 90));

        return 'done';
    });
}

test('a request still succeeds when the mail server refuses the alert', function (): void {
    Mail::extend('refusing', static fn (): AbstractTransport => new class extends AbstractTransport
    {
        public function __toString(): string
        {
            return 'refusing';
        }

        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('451 4.7.1 Ratelimit "hostinger_out_ratelimit" exceeded');
        }
    });
    config()->set('mail.mailers.refusing', ['transport' => 'refusing']);
    config()->set('mail.default', 'refusing');
    config()->set('mail.admin.address', 'admin@movieguru.test');

    $warnings = collect();
    Log::listen(static function (MessageLogged $log) use ($warnings): void {
        if ($log->level === 'warning') {
            $warnings->push($log);
        }
    });
    registerAlertingRoute();

    $this->get('/_test/alert')->assertSuccessful()->assertSee('done');

    expect($warnings)->toHaveCount(1)
        ->and($warnings->first()->message)->toBe('Could not send the admin alert email.')
        ->and($warnings->first()->context['kind'])->toBe('database-busy')
        ->and($warnings->first()->context['error'])->toContain('hostinger_out_ratelimit');
});

test('each kind of alert is emailed at most once per window', function (): void {
    Notification::fake();
    $this->withoutDefer();
    config()->set('mail.admin.address', 'admin@movieguru.test');
    $alerter = resolve(AdminAlerter::class);
    $alert = static fn (): DatabaseApproachingMaxConnections => new DatabaseApproachingMaxConnections('mysql', 90);

    $alerter->send('database-busy', $alert());
    $alerter->send('database-busy', $alert());
    $alerter->send('slow-queries', $alert());

    Notification::assertSentOnDemandTimes(DatabaseApproachingMaxConnections::class, 2);

    $this->travel(AdminAlerter::WINDOW_SECONDS + 1)->seconds();
    $alerter->send('database-busy', $alert());

    Notification::assertSentOnDemandTimes(DatabaseApproachingMaxConnections::class, 3);
});

test('a busy database alerts the configured admin instead of a placeholder address', function (): void {
    Notification::fake();
    $this->withoutDefer();
    config()->set('mail.admin.address', 'admin@movieguru.test');

    event(new DatabaseBusy('mysql', 90));

    Notification::assertSentOnDemand(
        DatabaseApproachingMaxConnections::class,
        static fn (DatabaseApproachingMaxConnections $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'admin@movieguru.test' && $notification->connections === 90,
    );
});

test('no alert is sent while no admin address is configured', function (): void {
    Notification::fake();
    $this->withoutDefer();
    config()->set('mail.admin.address', '');

    resolve(AdminAlerter::class)->send('slow-queries', new DatabaseApproachingMaxConnections('mysql', 90));

    Notification::assertNothingSent();
});
