<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property int|null $current_tenant_id
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'current_tenant_id'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** @return BelongsToMany<Tenant, $this, Membership> */
    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'memberships')
            ->using(Membership::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /** @return BelongsTo<Tenant, $this> */
    public function currentTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'current_tenant_id');
    }

    public function membershipFor(Tenant|int $tenant): ?Membership
    {
        $tenantId = $tenant instanceof Tenant ? $tenant->id : $tenant;

        /** @var Membership|null */
        return Membership::query()->where('tenant_id', $tenantId)->where('user_id', $this->id)->first();
    }

    public function roleIn(Tenant|int $tenant): ?Role
    {
        return $this->membershipFor($tenant)?->role;
    }

    public function belongsToTenant(Tenant|int $tenant): bool
    {
        return $this->membershipFor($tenant) !== null;
    }

    /** Permission check against a tenant. Policies should prefer this over role comparisons. */
    public function canInTenant(string $permission, Tenant|int $tenant): bool
    {
        return $this->roleIn($tenant)?->can($permission) ?? false;
    }
}
