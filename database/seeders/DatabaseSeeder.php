<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Two tenants, one shared user, so you can see tenant isolation immediately:
     *   owner@acme.test   → owner of Acme, admin of Globex
     *   member@acme.test  → member of Acme only
     * Password for everyone: password
     */
    public function run(TenantContext $context): void
    {
        $owner = User::factory()->create(['name' => 'Olivia Owner', 'email' => 'owner@acme.test']);
        $member = User::factory()->create(['name' => 'Max Member', 'email' => 'member@acme.test']);

        $acme = Tenant::factory()->withOwner($owner)->withMember($member)->create(['name' => 'Acme Inc']);
        $globex = Tenant::factory()->withMember($owner, Role::Admin)->create(['name' => 'Globex Corp']);
        $globexOwner = User::factory()->create(['name' => 'Gina Globex', 'email' => 'owner@globex.test']);
        $globex->addMember($globexOwner, Role::Owner);

        $owner->forceFill(['current_tenant_id' => $acme->id])->save();
        $member->forceFill(['current_tenant_id' => $acme->id])->save();
        $globexOwner->forceFill(['current_tenant_id' => $globex->id])->save();

        $context->runAs($acme, fn () => Project::factory()->count(8)->create(['owner_id' => $owner->id]));
        $context->runAs($globex, fn () => Project::factory()->count(3)->create(['owner_id' => $globexOwner->id]));
    }
}
