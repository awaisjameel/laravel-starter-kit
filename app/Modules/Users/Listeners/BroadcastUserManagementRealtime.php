<?php

declare(strict_types=1);

namespace App\Modules\Users\Listeners;

use App\Modules\Shared\Realtime\Contracts\RealtimeDispatcher;
use App\Modules\Users\Data\UsersListChangedBroadcastData;
use App\Modules\Users\Enums\UsersRealtimeAction;
use App\Modules\Users\Events\Broadcast\UsersListChanged;
use App\Modules\Users\Events\UserManagementEvent;

final readonly class BroadcastUserManagementRealtime
{
    public function __construct(
        private RealtimeDispatcher $realtimeDispatcher,
    ) {}

    public function handle(UserManagementEvent $userManagementEvent): void
    {
        $mutationContext = $userManagementEvent->context;

        $this->realtimeDispatcher->dispatchToOthers(
            new UsersListChanged(new UsersListChangedBroadcastData(
                action: UsersRealtimeAction::from($mutationContext->action),
                actorUserId: $mutationContext->actor->id,
                targetUserId: $mutationContext->target?->id,
                occurredAt: $mutationContext->occurredAt(),
            )),
            $mutationContext->socketId(),
        );
    }
}
