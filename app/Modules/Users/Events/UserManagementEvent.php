<?php

declare(strict_types=1);

namespace App\Modules\Users\Events;

use App\Modules\Shared\Data\UserViewData;
use App\Modules\Shared\Mutations\MutationContext;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Event dispatched when user management actions occur.
 * Listeners can handle side effects like audit logging, notifications, etc.
 * It carries what others may see of an account and never the model, so a queued
 * listener cannot store a password hash in the queue.
 */
final readonly class UserManagementEvent implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  MutationContext<UserViewData, UserViewData|null>  $context
     */
    public function __construct(public MutationContext $context) {}
}
