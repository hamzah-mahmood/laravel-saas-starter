<x-mail::message>
# You've been invited

**{{ $inviterName }}** invited you to join **{{ $tenantName }}** as a {{ $role }}.

<x-mail::button :url="$acceptUrl">
Accept invitation
</x-mail::button>

This link expires on {{ $expiresAt->toDayDateTimeString() }}. If you weren't expecting it, you can ignore this email.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
