<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Role;
use App\Events\MemberInvited;
use App\Exceptions\InvitationException;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class InvitationService
{
    public function invite(Tenant $tenant, User $invitedBy, string $email, Role $role): Invitation
    {
        $email = mb_strtolower(trim($email));

        if (! in_array($role, $invitedBy->roleIn($tenant)?->assignable() ?? [], true)) {
            throw InvitationException::roleNotAssignable($role);
        }

        if ($tenant->users()->where('email', $email)->exists()) {
            throw InvitationException::alreadyMember($email);
        }

        // Re-inviting replaces the previous pending invitation (new token, new expiry).
        $invitation = DB::transaction(function () use ($tenant, $invitedBy, $email, $role): Invitation {
            $tenant->invitations()->where('email', $email)->whereNull('accepted_at')->delete();

            /** @var Invitation */
            return $tenant->invitations()->create([
                'invited_by_id' => $invitedBy->id,
                'email' => $email,
                'role' => $role,
            ]);
        });

        MemberInvited::dispatch($invitation);

        return $invitation;
    }

    /**
     * Accept by token. The accepting user must have the invited email — a leaked link
     * cannot be redeemed by someone else.
     */
    public function accept(string $token, User $user): Membership
    {
        /** @var Invitation|null $invitation */
        $invitation = Invitation::withoutTenancy()->where('token', $token)->first();

        if ($invitation === null || ! $invitation->isPending()) {
            throw InvitationException::invalid();
        }

        if (mb_strtolower($user->email) !== $invitation->email) {
            throw InvitationException::emailMismatch();
        }

        return DB::transaction(function () use ($invitation, $user): Membership {
            /** @var Tenant $tenant */
            $tenant = Tenant::query()->findOrFail($invitation->tenant_id);
            $membership = $tenant->addMember($user, $invitation->role);
            $invitation->forceFill(['accepted_at' => CarbonImmutable::now()])->save();

            if ($user->current_tenant_id === null) {
                $user->forceFill(['current_tenant_id' => $tenant->id])->save();
            }

            return $membership;
        });
    }
}
