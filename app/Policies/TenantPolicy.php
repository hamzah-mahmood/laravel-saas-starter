<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;

final class TenantPolicy
{
    public function view(User $user, Tenant $tenant): bool
    {
        return $user->canInTenant('tenant.view', $tenant);
    }

    public function update(User $user, Tenant $tenant): bool
    {
        return $user->canInTenant('tenant.update', $tenant);
    }

    public function delete(User $user, Tenant $tenant): bool
    {
        return $user->canInTenant('tenant.delete', $tenant);
    }

    public function invite(User $user, Tenant $tenant): bool
    {
        return $user->canInTenant('members.invite', $tenant);
    }

    public function updateMember(User $user, Tenant $tenant, Membership $membership): bool
    {
        if ($membership->tenant_id !== $tenant->id || ! $user->canInTenant('members.update-role', $tenant)) {
            return false;
        }

        // The owner's role can only change through ownership transfer.
        return $membership->role !== Role::Owner;
    }

    public function removeMember(User $user, Tenant $tenant, Membership $membership): bool
    {
        if ($membership->tenant_id !== $tenant->id) {
            return false;
        }

        if ($membership->role === Role::Owner) {
            return false;
        }

        // Anyone may leave; admins may remove others.
        return $membership->user_id === $user->id || $user->canInTenant('members.remove', $tenant);
    }
}
