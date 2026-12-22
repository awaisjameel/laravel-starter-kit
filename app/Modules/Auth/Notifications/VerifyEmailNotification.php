<?php

declare(strict_types=1);

namespace App\Modules\Auth\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

#[Queue('high')]
#[Tries(5)]
#[Backoff(5, 30, 120)]
#[Timeout(30)]
final class VerifyEmailNotification extends VerifyEmail implements ShouldQueue
{
    use Queueable;
}
