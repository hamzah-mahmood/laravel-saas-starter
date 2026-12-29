<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Exceptions\TenantRequiredException;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Laravel\Sanctum\Sanctum;

it('only returns the current tenant\'s rows through the global scope', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    Project::factory()->count(3)->create(['tenant_id' => $a->id]);
    Project::factory()->count(2)->create(['tenant_id' => $b->id]);

    app(TenantContext::class)->set($a);
    expect(Project::query()->count())->toBe(3);

    app(TenantContext::class)->set($b);
    expect(Project::query()->count())->toBe(2);

    expect(Project::withoutTenancy()->count())->toBe(5);
});

it('returns nothing when no tenant is in context (fails closed)', function (): void {
    Project::factory()->count(3)->create();

    app(TenantContext::class)->set(null);

    expect(Project::query()->count())->toBe(0);
});

it('fills tenant_id automatically on create and refuses to create without a tenant', function (): void {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create();

    app(TenantContext::class)->set($tenant);
    $project = Project::query()->create(['owner_id' => $user->id, 'name' => 'Auto-scoped']);
    expect($project->tenant_id)->toBe($tenant->id);

    app(TenantContext::class)->set(null);
    expect(fn () => Project::query()->create(['owner_id' => $user->id, 'name' => 'Orphan']))
        ->toThrow(TenantRequiredException::class);
});

it('blocks cross-tenant access over HTTP even with a guessed id', function (): void {
    [$user, $mine] = $this->actingAsMember(Role::Admin);
    $theirs = Tenant::factory()->create();
    $foreign = Project::factory()->create(['tenant_id' => $theirs->id]);

    // Scoped to my tenant → their project is simply not found.
    $this->getJson("/api/v1/projects/{$foreign->id}", $this->tenantHeaders($mine))->assertNotFound();

    // Trying to act as their tenant → forbidden, not a silent fallback.
    $this->getJson('/api/v1/projects', $this->tenantHeaders($theirs))->assertForbidden();
});

it('requires a tenant to be selected', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/projects')->assertStatus(422);
});

it('lets one token switch tenants via the X-Tenant-Id header', function (): void {
    [$user, $a] = $this->actingAsMember(Role::Owner);
    $b = Tenant::factory()->withMember($user, Role::Member)->create();
    Project::factory()->count(2)->create(['tenant_id' => $a->id]);
    Project::factory()->count(5)->create(['tenant_id' => $b->id]);

    $this->getJson('/api/v1/projects', $this->tenantHeaders($a))->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/projects', $this->tenantHeaders($b))->assertOk()->assertJsonCount(5, 'data');
});
