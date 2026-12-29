<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\MemberInvited;
use App\Mail\InvitationMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/** Queued so the HTTP request never waits on SMTP. Retries with backoff; dead-letters after 3 tries. */
final class SendInvitationEmail implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function handle(MemberInvited $event): void
    {
        $invitation = $event->invitation->loadMissing(['tenant', 'invitedBy']);

        Mail::to($invitation->email)->send(new InvitationMail($invitation));
    }
}
