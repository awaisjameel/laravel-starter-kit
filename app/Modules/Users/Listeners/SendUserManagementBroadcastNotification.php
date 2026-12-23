<?php

declare(strict_types=1);

namespace App\Modules\Users\Listeners;

use App\Enums\UserRole;
use App\Models\User;
use App\Modules\Users\Events\UserManagementEvent;
use App\Modules\Users\Notifications\UserManagementBroadcastNotification;
use Illuminate\Support\Facades\Notification;

final class SendUserManagementBroadcastNotification
{
    public function handle(UserManagementEvent $userManagementEvent): void
    {
        $mutationContext = $userManagementEvent->context;
        $adminUsers = User::query()
            ->where('role', UserRole::Admin)
            ->whereKeyNot($mutationContext->actor->id)
            ->get();

        if ($adminUsers->isEmpty()) {
            return;
        }

        Notification::send(
            $adminUsers,
            UserManagementBroadcastNotification::fromMutationContext($mutationContext),
        );
    }
}
