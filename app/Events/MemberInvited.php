<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Invitation;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class MemberInvited
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Invitation $invitation) {}
}
