<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\User;
use App\Modules\Users\Enums\UsersRealtimeChannel;
use App\Modules\Users\Events\Broadcast\UsersListChanged;
use App\Modules\Users\Notifications\UserManagementBroadcastNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

test('creating a user dispatches realtime events and notifications', function (): void {
    Event::fake([UsersListChanged::class]);
    Notification::fake();

    $adminUser = User::factory()->create(['role' => UserRole::Admin]);
    $otherAdminUser = User::factory()->create(['role' => UserRole::Admin]);

    $this->actingAs($adminUser)
        ->withHeader('X-Socket-ID', '1234.5678')
        ->post('/app/admin/users', [
            'name' => 'Realtime User',
            'email' => 'realtime-user@example.com',
            'password' => 'Password123!@#',
            'role' => UserRole::User->value,
        ])
        ->assertRedirect('/app/admin/users');

    Event::assertDispatched(static function (UsersListChanged $usersListChanged) use ($adminUser): true {
        expect($usersListChanged->broadcastAs())->toBe('users.list.changed')
            ->and((string) ($usersListChanged->broadcastOn()[0] ?? ''))->toBe('private-'.UsersRealtimeChannel::Index->value)
            ->and($usersListChanged->broadcastWith())->toMatchArray([
                'action' => 'create',
                'actorUserId' => $adminUser->id,
            ]);

        return true;
    });

    Notification::assertSentTo($otherAdminUser, UserManagementBroadcastNotification::class);
});
test('updating a user dispatches realtime events', function (): void {
    Event::fake([UsersListChanged::class]);

    $adminUser = User::factory()->create(['role' => UserRole::Admin]);
    $targetUser = User::factory()->create(['role' => UserRole::User]);

    $this->actingAs($adminUser)
        ->withHeader('X-Socket-ID', '1234.5678')
        ->put('/app/admin/users/'.$targetUser->id, [
            'name' => 'Realtime Updated',
            'email' => 'realtime-updated@example.com',
            'password' => '',
            'role' => UserRole::Admin->value,
        ])
        ->assertRedirect('/app/admin/users');

    Event::assertDispatched(static function (UsersListChanged $usersListChanged): true {
        expect($usersListChanged->broadcastWith())->toMatchArray(['action' => 'update']);

        return true;
    });
});
test('deleting a user dispatches realtime events', function (): void {
    Event::fake([UsersListChanged::class]);

    $adminUser = User::factory()->create(['role' => UserRole::Admin]);
    $targetUser = User::factory()->create(['role' => UserRole::User]);

    $this->actingAs($adminUser)
        ->withHeader('X-Socket-ID', '1234.5678')
        ->delete('/app/admin/users/'.$targetUser->id)
        ->assertRedirect('/app/admin/users');

    Event::assertDispatched(static function (UsersListChanged $usersListChanged): true {
        expect($usersListChanged->broadcastWith())->toMatchArray(['action' => 'delete']);

        return true;
    });
});
