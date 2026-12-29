<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Tenant> */
class TenantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'plan' => 'free',
        ];
    }

    /** Attach a user with a role after creation: `Tenant::factory()->withMember($user, Role::Admin)`. */
    public function withMember(User $user, Role $role = Role::Member): static
    {
        return $this->afterCreating(fn (Tenant $tenant) => $tenant->addMember($user, $role));
    }

    public function withOwner(User $user): static
    {
        return $this->withMember($user, Role::Owner);
    }
}
