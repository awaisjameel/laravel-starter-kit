<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a forgotten eager load fails outside production', function (): void {
    User::factory()->count(2)->create();

    expect(static fn () => User::all()->each(static fn (User $user): int => $user->tokens->count()))
        ->toThrow(LazyLoadingViolationException::class);
});
