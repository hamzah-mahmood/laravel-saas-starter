<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Exceptions\TenantRequiredException;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Apply to every model that is owned by a tenant.
 *
 *  - Adds a global scope so `Model::query()` only ever sees the current tenant's rows.
 *  - Fills `tenant_id` automatically on create.
 *  - Refuses to create a row when no tenant is in context (fail closed, not open).
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            if ($model->getAttribute('tenant_id') !== null) {
                return;
            }

            $tenantId = app(TenantContext::class)->id();

            if ($tenantId === null) {
                throw new TenantRequiredException(static::class);
            }

            $model->setAttribute('tenant_id', $tenantId);
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** Escape hatch for cross-tenant admin/reporting queries. Use sparingly and audit it. */
    public static function withoutTenancy(): Builder
    {
        return static::withoutGlobalScope(TenantScope::class);
    }
}
