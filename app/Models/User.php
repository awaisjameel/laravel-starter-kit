<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use App\Modules\Auth\Notifications\ResetPasswordNotification;
use App\Modules\Auth\Notifications\VerifyEmailNotification;
use App\Modules\Shared\Data\UserViewData;
use App\Modules\Shared\Enums\SharedRealtimeChannel;
use App\Modules\Shared\Realtime\Support\ChannelPatternResolver;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Override;
use SensitiveParameter;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property UserRole $role
 * @property CarbonInterface|null $email_verified_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Unguarded]
#[Hidden(['password', 'remember_token'])]
final class User extends Authenticatable implements MustVerifyEmailContract
{
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use MustVerifyEmail;
    use Notifiable;

    public function receivesBroadcastNotificationsOn(): string
    {
        return ChannelPatternResolver::resolve(SharedRealtimeChannel::UserNotifications->value, ['userId' => $this->id]);
    }

    /**
     * @param  string  $token
     */
    #[Override]
    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    public function toViewData(): UserViewData
    {
        return UserViewData::fromModel($this);
    }

    protected static function booted(): void
    {
        self::updating(function (self $user): void {
            if ($user->isDirty('email') && ! $user->isDirty('email_verified_at')) {
                $user->email_verified_at = null;
            }
        });
    }

    /**
     * @return array<string, class-string<UserRole>|string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }
}
