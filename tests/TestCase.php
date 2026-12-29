<?php

declare(strict_types=1);

namespace Tests;

use App\Enums\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    /**
     * Create a user who belongs to a tenant with the given role, authenticate as them,
     * and return both. Requests should then send `X-Tenant-Id`.
     *
     * @return array{0: User, 1: Tenant}
     */
    protected function actingAsMember(Role $role = Role::Owner, ?Tenant $tenant = null): array
    {
        $user = User::factory()->create();
        $tenant ??= Tenant::factory()->create();
        $tenant->addMember($user, $role);
        $user->forceFill(['current_tenant_id' => $tenant->id])->save();

        Sanctum::actingAs($user);

        return [$user, $tenant];
    }

    /** @return array<string, string> */
    protected function tenantHeaders(Tenant $tenant): array
    {
        return ['X-Tenant-Id' => (string) $tenant->id, 'Accept' => 'application/json'];
    }
}
