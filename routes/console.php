<?php

declare(strict_types=1);

use App\Models\Invitation;
use Illuminate\Support\Facades\Schedule;

// Housekeeping: purge expired, never-accepted invitations nightly.
Schedule::call(function (): void {
    Invitation::withoutTenancy()->whereNull('accepted_at')->where('expires_at', '<', now()->subDays(30))->delete();
})->daily()->name('invitations:purge')->onOneServer();

// Prune stale Sanctum tokens (expired > 24h ago).
Schedule::command('sanctum:prune-expired --hours=24')->daily()->onOneServer();
