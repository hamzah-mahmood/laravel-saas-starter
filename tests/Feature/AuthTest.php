<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\User;

it('registers a user, creates their tenant, makes them owner and seeds a starter project', function (): void {
    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'password' => 'correct-horse-9',
        'tenant_name' => 'Analytical Engines',
    ]);

    $response->assertCreated()
        ->assertJsonStructure(['token', 'user' => ['id', 'email'], 'tenant' => ['id', 'slug', 'role', 'permissions']])
        ->assertJsonPath('tenant.role', 'owner')
        ->assertJsonPath('tenant.slug', 'analytical-engines');

    $tenant = Tenant::query()->firstOrFail();
    $user = User::query()->firstOrFail();

    expect($user->roleIn($tenant))->toBe(Role::Owner)
        ->and($user->current_tenant_id)->toBe($tenant->id)
        ->and(Project::withoutTenancy()->where('tenant_id', $tenant->id)->count())->toBe(1);
});

it('validates registration input', function (): void {
    $this->postJson('/api/v1/auth/register', ['email' => 'nope', 'password' => 'short'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'email', 'password', 'tenant_name']);
});

it('logs in with valid credentials and lists tenants', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'secret-password-1']);
    Tenant::factory()->withOwner($user)->create();
    Tenant::factory()->withMember($user)->create();

    $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.com', 'password' => 'secret-password-1'])
        ->assertOk()
        ->assertJsonStructure(['token'])
        ->assertJsonCount(2, 'tenants');
});

it('rejects bad credentials with a validation error, not a 500', function (): void {
    User::factory()->create(['email' => 'ada@example.com']);

    $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.com', 'password' => 'wrong'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});

it('uses a real token end to end and can revoke it', function (): void {
    $user = User::factory()->create(['password' => 'secret-password-1']);
    $tenant = Tenant::factory()->withOwner($user)->create();

    $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'secret-password-1'])->json('token');
    $headers = ['Authorization' => "Bearer {$token}", 'X-Tenant-Id' => (string) $tenant->id];

    $this->getJson('/api/v1/tenant', $headers)->assertOk()->assertJsonPath('data.id', $tenant->id);
    $this->postJson('/api/v1/auth/logout', [], $headers)->assertNoContent();
    $this->assertDatabaseCount('personal_access_tokens', 0);

    // The test client keeps the resolved guard between requests; drop it so the next call re-authenticates.
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/tenant', $headers)->assertUnauthorized();
});

it('throttles login attempts', function (): void {
    for ($i = 0; $i < 10; $i++) {
        $this->postJson('/api/v1/auth/login', ['email' => 'x@example.com', 'password' => 'bad']);
    }
    $this->postJson('/api/v1/auth/login', ['email' => 'x@example.com', 'password' => 'bad'])->assertStatus(429);
});
