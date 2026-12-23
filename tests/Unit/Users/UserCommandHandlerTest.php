<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\User;
use App\Modules\Users\Data\UserCreateData;
use App\Modules\Users\Data\UserUpdateData;
use App\Modules\Users\Enums\UsersRealtimeAction;
use App\Modules\Users\Events\UserManagementEvent;
use App\Modules\Users\Handlers\UserCommandHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

test('create dispatches management event with context metadata', function (): void {
    Event::fake([UserManagementEvent::class]);

    $actorUser = User::factory()->create(['role' => UserRole::Admin]);
    $userCommandResult = resolve(UserCommandHandler::class)->create(
        new UserCreateData(
            name: 'Created User',
            email: 'created-handler@example.com',
            role: UserRole::User,
            password: 'Password123!@#',
        ),
        $this->userActionContext($actorUser),
    );

    Event::assertDispatched(static fn (UserManagementEvent $userManagementEvent): bool => $userManagementEvent->context->action === 'create'
        && $userManagementEvent->context->actor->id === $actorUser->id
        && $userManagementEvent->context->target?->id === $userCommandResult->user->id
        && $userManagementEvent->context->ipAddress() === '127.0.0.1'
        && $userManagementEvent->context->userAgent() === 'Pest'
        && $userManagementEvent->context->socketId() === '1234.5678'
        && $userManagementEvent->context->changes === []);
});
test('update dispatches management event with audited changes', function (): void {
    Event::fake([UserManagementEvent::class]);

    $actorUser = User::factory()->create(['role' => UserRole::Admin]);
    $targetUser = User::factory()->create([
        'name' => 'Before Name',
        'email' => 'before@example.com',
        'role' => UserRole::User,
    ]);

    resolve(UserCommandHandler::class)->update(
        $targetUser,
        new UserUpdateData(
            name: 'After Name',
            email: 'after@example.com',
            role: UserRole::Admin,
            password: 'Password456!@#',
        ),
        $this->userActionContext($actorUser),
    );

    Event::assertDispatched(static function (UserManagementEvent $userManagementEvent) use ($actorUser, $targetUser): bool {
        expect($userManagementEvent->context->changes)->toBe([
            'name' => ['before' => 'Before Name', 'after' => 'After Name'],
            'email' => ['before' => 'before@example.com', 'after' => 'after@example.com'],
            'role' => ['before' => 'user', 'after' => 'admin'],
            'password' => ['before' => '[REDACTED]', 'after' => '[REDACTED]'],
        ]);

        return $userManagementEvent->context->action === 'update'
            && $userManagementEvent->context->actor->id === $actorUser->id
            && $userManagementEvent->context->target?->id === $targetUser->id;
    });
});
test('delete dispatches management event after removing user', function (): void {
    Event::fake([UserManagementEvent::class]);

    $actorUser = User::factory()->create(['role' => UserRole::Admin]);
    $targetUser = User::factory()->create(['role' => UserRole::User]);

    resolve(UserCommandHandler::class)->delete($targetUser, $this->userActionContext($actorUser));

    Event::assertDispatched(static fn (UserManagementEvent $userManagementEvent): bool => $userManagementEvent->context->action === 'delete'
        && $userManagementEvent->context->actor->id === $actorUser->id
        && $userManagementEvent->context->target?->id === $targetUser->id
        && $userManagementEvent->context->socketId() === '1234.5678'
        && $userManagementEvent->context->changes === []);

    expect($targetUser->exists)->toBeFalse();
    $this->assertDatabaseMissing('users', ['id' => $targetUser->id]);
});

test('failed deletion does not announce a successful mutation', function (): void {
    Event::fake([UserManagementEvent::class]);
    $actorUser = User::factory()->create(['role' => UserRole::Admin]);
    $targetUser = User::factory()->create();
    User::deleting(static function (): never {
        throw new RuntimeException('Deletion failed');
    });

    expect(fn () => resolve(UserCommandHandler::class)->delete($targetUser, $this->userActionContext($actorUser)))
        ->toThrow(RuntimeException::class, 'Deletion failed');

    Event::assertNotDispatched(UserManagementEvent::class);
    $this->assertDatabaseHas('users', ['id' => $targetUser->id]);
});

test('rolled back mutations do not dispatch side effects', function (): void {
    Event::fake([UserManagementEvent::class]);
    $actorUser = User::factory()->create(['role' => UserRole::Admin]);

    DB::beginTransaction();
    resolve(UserCommandHandler::class)->create(
        new UserCreateData('Rolled Back', 'rollback@example.com', UserRole::User, 'Password123!@#'),
        $this->userActionContext($actorUser),
    );
    Event::assertNotDispatched(UserManagementEvent::class);
    DB::rollBack();

    Event::assertNotDispatched(UserManagementEvent::class);
    $this->assertDatabaseMissing('users', ['email' => 'rollback@example.com']);
});

test('cancelled persistence never dispatches a successful mutation', function (UsersRealtimeAction $usersRealtimeAction): void {
    Event::fake([UserManagementEvent::class]);
    $actorUser = User::factory()->create(['role' => UserRole::Admin]);
    $targetUser = User::factory()->create(['name' => 'Unchanged']);
    $userCommandHandler = resolve(UserCommandHandler::class);
    $userActionContext = $this->userActionContext($actorUser);

    User::saving(static fn (): bool => false);
    User::deleting(static fn (): bool => false);

    expect(fn () => match ($usersRealtimeAction) {
        UsersRealtimeAction::Create => $userCommandHandler->create(new UserCreateData('Cancelled', 'cancelled@example.com', UserRole::User, 'Password123!@#'), $userActionContext),
        UsersRealtimeAction::Update => $userCommandHandler->update($targetUser, new UserUpdateData('Cancelled', $targetUser->email, $targetUser->role), $userActionContext),
        UsersRealtimeAction::Delete => $userCommandHandler->delete($targetUser, $userActionContext),
    })->toThrow(RuntimeException::class);

    Event::assertNotDispatched(UserManagementEvent::class);
    $this->assertDatabaseHas('users', ['id' => $targetUser->id, 'name' => 'Unchanged']);
    $this->assertDatabaseMissing('users', ['email' => 'cancelled@example.com']);
})->with(UsersRealtimeAction::cases());

test('deferred events retain each mutation snapshot until commit', function (): void {
    Event::fake([UserManagementEvent::class]);
    $actorUser = User::factory()->create(['role' => UserRole::Admin]);
    $targetUser = User::factory()->create(['name' => 'Original']);
    $userCommandHandler = resolve(UserCommandHandler::class);

    DB::transaction(function () use ($userCommandHandler, $actorUser, $targetUser): void {
        $userCommandHandler->update($targetUser, new UserUpdateData('First', $targetUser->email, $targetUser->role), $this->userActionContext($actorUser));
        $userCommandHandler->update($targetUser, new UserUpdateData('Second', $targetUser->email, $targetUser->role), $this->userActionContext($actorUser));
        $userCommandHandler->delete($targetUser, $this->userActionContext($actorUser));

        $actorUser->name = 'Changed after dispatch';
        Event::assertNotDispatched(UserManagementEvent::class);
    });

    Event::assertDispatchedTimes(UserManagementEvent::class, 3);
    Event::assertDispatched(static fn (UserManagementEvent $userManagementEvent): bool => $userManagementEvent->context->action === 'update'
        && $userManagementEvent->context->target?->name === 'First'
        && $userManagementEvent->context->actor->name !== 'Changed after dispatch');
    Event::assertDispatched(static fn (UserManagementEvent $userManagementEvent): bool => $userManagementEvent->context->action === 'update'
        && $userManagementEvent->context->target?->name === 'Second');
    Event::assertDispatched(static fn (UserManagementEvent $userManagementEvent): bool => $userManagementEvent->context->action === 'delete'
        && $userManagementEvent->context->target?->name === 'Second');
});

test('a management event carries no password hash or token', function (): void {
    Event::fake([UserManagementEvent::class]);
    $actorUser = User::factory()->create(['role' => UserRole::Admin]);
    $targetUser = User::factory()->create();

    resolve(UserCommandHandler::class)->update($targetUser, new UserUpdateData('Renamed', $targetUser->email, $targetUser->role, 'Password456!@#'), $this->userActionContext($actorUser));

    Event::assertDispatched(static function (UserManagementEvent $userManagementEvent) use ($actorUser, $targetUser): true {
        expect(serialize($userManagementEvent))
            ->toContain('Renamed')
            ->not->toContain('Password456!@#')
            ->not->toContain($actorUser->password)
            ->not->toContain($targetUser->password)
            ->not->toContain((string) $actorUser->remember_token);

        return true;
    });
});
