<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Symfony\Component\Mailer\Exception\TransportException;

test('registration screen can be rendered', function (): void {
    $response = $this->get('/register');

    $response->assertStatus(200);
});

test('new users can register', function (): void {
    $response = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect('/');
});

test('new users are signed in even when the verification email cannot be sent', function (): void {
    Exceptions::fake();
    Event::listen(Registered::class, fn () => throw new TransportException('Mail server unreachable'));

    $response = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertRedirect('/')->assertSessionHas('warning');
    $this->assertAuthenticatedAs(User::query()->where('email', 'test@example.com')->sole());
    Exceptions::assertReported(TransportException::class);
});
