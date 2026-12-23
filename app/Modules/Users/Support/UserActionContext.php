<?php

declare(strict_types=1);

namespace App\Modules\Users\Support;

use App\Models\User;
use App\Modules\Shared\Auth\RequestActor;
use App\Modules\Shared\Data\UserViewData;
use App\Modules\Shared\Mutations\MutationContext;
use App\Modules\Shared\Mutations\MutationMetadata;
use Illuminate\Http\Request;

final readonly class UserActionContext
{
    public function __construct(
        public User $actorUser,
        public MutationMetadata $metadata,
    ) {}

    public static function fromRequest(Request $request): self
    {
        return new self(
            actorUser: RequestActor::from($request),
            metadata: MutationMetadata::fromRequest($request),
        );
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return MutationContext<UserViewData, UserViewData|null>
     */
    public function mutation(string $action, ?User $user, array $changes = []): MutationContext
    {
        return new MutationContext(
            action: $action,
            actor: $this->actorUser->toViewData(),
            target: $user?->toViewData(),
            metadata: $this->metadata,
            changes: $changes,
        );
    }
}
