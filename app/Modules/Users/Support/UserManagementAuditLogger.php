<?php

declare(strict_types=1);

namespace App\Modules\Users\Support;

use App\Modules\Shared\Data\UserViewData;
use App\Modules\Shared\Mutations\MutationContext;
use Illuminate\Support\Facades\Log;

final class UserManagementAuditLogger
{
    /**
     * @param  MutationContext<UserViewData, UserViewData|null>  $mutationContext
     */
    public static function log(MutationContext $mutationContext): void
    {
        $actorUserViewData = $mutationContext->actor;
        $targetUserViewData = $mutationContext->target;

        Log::channel('audit')->info('audit.user_management', [
            'action' => $mutationContext->action,
            'actor_id' => $actorUserViewData->id,
            'actor_email' => $actorUserViewData->email,
            'target_id' => $targetUserViewData?->id,
            'target_email' => $targetUserViewData?->email,
            'target_role' => $targetUserViewData?->role->value,
            'changes' => $mutationContext->changes,
            'ip_address' => $mutationContext->ipAddress(),
            'user_agent' => $mutationContext->userAgent(),
            'occurred_at' => $mutationContext->occurredAt()->toISOString(),
        ]);
    }
}
