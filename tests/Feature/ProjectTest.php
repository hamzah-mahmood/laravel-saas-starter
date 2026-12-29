<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\User;

it('lists, searches, sorts and paginates projects', function (): void {
    [$user, $tenant] = $this->actingAsMember(Role::Member);
    Project::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Alpha website']);
    Project::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Beta app']);
    Project::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Gamma website']);

    $this->getJson('/api/v1/projects?search=website&sort=name&dir=asc', $this->tenantHeaders($tenant))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.name', 'Alpha website')
        ->assertJsonPath('data.1.name', 'Gamma website');

    $this->getJson('/api/v1/projects?per_page=2', $this->tenantHeaders($tenant))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 3);
});

it('creates a project owned by the caller and records an audit entry', function (): void {
    [$user, $tenant] = $this->actingAsMember(Role::Member);

    $this->postJson('/api/v1/projects', ['name' => 'Launch', 'description' => 'Q1'], $this->tenantHeaders($tenant))
        ->assertCreated()
        ->assertJsonPath('data.name', 'Launch')
        ->assertJsonPath('data.owner.id', $user->id);

    $this->assertDatabaseHas('projects', ['tenant_id' => $tenant->id, 'owner_id' => $user->id, 'name' => 'Launch']);

    $log = AuditLog::query()->where('action', 'created')->where('auditable_type', (new Project)->getMorphClass())->firstOrFail();
    expect($log->tenant_id)->toBe($tenant->id)
        ->and($log->user_id)->toBe($user->id)
        ->and($log->changes['after']['name'])->toBe('Launch');
});

it('enforces per-tenant unique names (same name allowed in another tenant)', function (): void {
    [$user, $tenant] = $this->actingAsMember(Role::Admin);
    Project::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Website']);
    Project::factory()->create(['name' => 'Website']); // different tenant

    $this->postJson('/api/v1/projects', ['name' => 'Website'], $this->tenantHeaders($tenant))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);

    $this->postJson('/api/v1/projects', ['name' => 'Website 2'], $this->tenantHeaders($tenant))->assertCreated();
});

it('lets members update but only admins (or the owner of the project) delete', function (): void {
    [$member, $tenant] = $this->actingAsMember(Role::Member);
    $other = User::factory()->create();
    $tenant->addMember($other, Role::Member);
    $theirs = Project::factory()->create(['tenant_id' => $tenant->id, 'owner_id' => $other->id]);
    $mine = Project::factory()->create(['tenant_id' => $tenant->id, 'owner_id' => $member->id]);

    $this->patchJson("/api/v1/projects/{$theirs->id}", ['status' => 'paused'], $this->tenantHeaders($tenant))
        ->assertOk()->assertJsonPath('data.status', 'paused');

    $this->deleteJson("/api/v1/projects/{$theirs->id}", [], $this->tenantHeaders($tenant))->assertForbidden();
    $this->deleteJson("/api/v1/projects/{$mine->id}", [], $this->tenantHeaders($tenant))->assertNoContent();
    $this->assertSoftDeleted('projects', ['id' => $mine->id]);
});

it('records before/after on update', function (): void {
    [$user, $tenant] = $this->actingAsMember(Role::Admin);
    $project = Project::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Old']);

    $this->patchJson("/api/v1/projects/{$project->id}", ['name' => 'New'], $this->tenantHeaders($tenant))->assertOk();

    $log = AuditLog::query()->where('action', 'updated')->latest('id')->firstOrFail();
    expect($log->changes['before'])->toBe(['name' => 'Old'])
        ->and($log->changes['after'])->toBe(['name' => 'New']);

    $this->getJson('/api/v1/audit-logs', $this->tenantHeaders($tenant))->assertOk()->assertJsonPath('data.0.action', 'updated');
});

it('hides audit logs from members', function (): void {
    [$user, $tenant] = $this->actingAsMember(Role::Member);

    $this->getJson('/api/v1/audit-logs', $this->tenantHeaders($tenant))->assertForbidden();
});
