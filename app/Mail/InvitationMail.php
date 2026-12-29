<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class InvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly Invitation $invitation) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "You're invited to join {$this->invitation->tenant->name}");
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.invitation',
            with: [
                'tenantName' => $this->invitation->tenant->name,
                'inviterName' => $this->invitation->invitedBy->name,
                'role' => $this->invitation->role->label(),
                'acceptUrl' => rtrim((string) config('app.frontend_url', config('app.url')), '/').'/invitations/'.$this->invitation->token,
                'expiresAt' => $this->invitation->expires_at,
            ],
        );
    }
}
