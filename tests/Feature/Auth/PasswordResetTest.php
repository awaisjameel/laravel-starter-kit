<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Auth\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('reset password link screen can be rendered', function (): void {
    $testResponse = $this->get('/auth/forgot-password');

    $testResponse
        ->assertStatus(200)
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('status', null)
        );
});
test('reset password link can be requested', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/auth/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPasswordNotification::class);
});
test('reset password screen can be rendered', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/auth/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $resetPasswordNotification): true {
        $testResponse = $this->get('/auth/reset-password/'.$resetPasswordNotification->token);

        $testResponse
            ->assertStatus(200)
            ->assertInertia(fn (Assert $assert): Assert => $assert
                ->where('email', '')
                ->where('token', $resetPasswordNotification->token)
            );

        return true;
    });
});
test('password can be reset with valid token', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/auth/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $resetPasswordNotification) use ($user): true {
        $testResponse = $this->post('/auth/reset-password', [
            'token' => $resetPasswordNotification->token,
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $testResponse
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('auth.login.create', absolute: false));

        return true;
    });
});

test('the worker sends the reset link after the request and the queue holds no readable token', function (): void {
    config()->set('queue.default', 'database');
    Event::fake([MessageSent::class]);
    $user = User::factory()->create();

    $this->post('/auth/forgot-password', ['email' => $user->email])->assertRedirect();
    Event::assertNotDispatched(MessageSent::class);
    expect(DB::table('jobs')->where('queue', 'high')->pluck('payload')->implode(''))
        ->toContain('ResetPasswordNotification')
        ->not->toContain('"token');

    Artisan::call('queue:work', ['--once' => true, '--queue' => 'high']);
    Event::assertDispatched(MessageSent::class);
});
