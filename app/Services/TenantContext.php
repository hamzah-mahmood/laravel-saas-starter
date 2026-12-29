<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;

/**
 * Request-scoped holder for "which tenant is this request acting on".
 *
 * Bound as a scoped singleton (see AppServiceProvider) so Octane/queue workers never
 * leak a tenant between requests/jobs. Everything that needs the tenant asks this class;
 * nothing reads it from the session or a global.
 */
final class TenantContext
{
    private ?Tenant $tenant = null;

    public function set(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->id;
    }

    public function has(): bool
    {
        return $this->tenant !== null;
    }

    /** Run a callback as a given tenant (jobs, commands, seeders) and restore the previous one after. */
    public function runAs(?Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->tenant;
        $this->tenant = $tenant;

        try {
            return $callback();
        } finally {
            $this->tenant = $previous;
        }
    }
}
