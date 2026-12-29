<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Role;
use App\Events\TenantCreated;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Sign-up use case: create the user (if new), the tenant, and the owner membership atomically. */
final class TenantRegistrar
{
    /**
     * @param  array{name: string, email: string, password: string}  $userData
     */
    public function register(array $userData, string $tenantName): Tenant
    {
        return DB::transaction(function () use ($userData, $tenantName): Tenant {
            $user = User::query()->create([...$userData, 'current_tenant_id' => null]);

            return $this->createForUser($user, $tenantName);
        });
    }

    public function createForUser(User $user, string $tenantName): Tenant
    {
        return DB::transaction(function () use ($user, $tenantName): Tenant {
            $tenant = Tenant::query()->create(['name' => $tenantName]);
            $tenant->addMember($user, Role::Owner);

            if ($user->current_tenant_id === null) {
                $user->forceFill(['current_tenant_id' => $tenant->id])->save();
            }

            TenantCreated::dispatch($tenant, $user);

            return $tenant;
        });
    }
}
