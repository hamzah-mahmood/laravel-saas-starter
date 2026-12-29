<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\Tenant;

it('creates an extra workspace and switches the default tenant', function (): void {
    [$user, $first] = $this->actingAsMember(Role::Member);

    $second = $this->postJson('/api/v1/tenants', ['name' => 'Side Project'])->assertCreated()->assertJsonPath('data.role', 'owner')->json('data.id');

    $this->getJson('/api/v1/tenants')->assertOk()->assertJsonCount(2, 'data');

    $this->postJson("/api/v1/tenants/{$second}/switch")->assertOk();
    expect($user->fresh()->current_tenant_id)->toBe($second);

    // Without a header, the default tenant is used.
    $this->getJson('/api/v1/tenant')->assertOk()->assertJsonPath('data.id', $second);
});

it('generates unique slugs', function (): void {
    $a = Tenant::factory()->create(['name' => 'Acme Inc']);
    $b = Tenant::factory()->create(['name' => 'Acme Inc']);

    expect($a->slug)->toBe('acme-inc')->and($b->slug)->toBe('acme-inc-2');
});

it('only owners can update or delete the tenant', function (): void {
    [$admin, $tenant] = $this->actingAsMember(Role::Admin);
    $this->patchJson('/api/v1/tenant', ['name' => 'Renamed'], $this->tenantHeaders($tenant))->assertOk()->assertJsonPath('data.name', 'Renamed');
    $this->deleteJson('/api/v1/tenant', [], $this->tenantHeaders($tenant))->assertForbidden();

    [$owner, $tenant2] = $this->actingAsMember(Role::Owner);
    $this->deleteJson('/api/v1/tenant', [], $this->tenantHeaders($tenant2))->assertNoContent();
    $this->assertSoftDeleted('tenants', ['id' => $tenant2->id]);
});

it('forbids a user who is not a member from switching into a tenant', function (): void {
    [$user] = $this->actingAsMember(Role::Member);
    $foreign = Tenant::factory()->create();

    $this->postJson("/api/v1/tenants/{$foreign->id}/switch")->assertForbidden();
});
