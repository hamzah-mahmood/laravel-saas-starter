<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Decides which tenant the authenticated user is acting on for this request.
 *
 * Resolution order:
 *   1. `X-Tenant-Id` header (lets one token switch between workspaces)
 *   2. the user's `current_tenant_id`
 *
 * In both cases the user must actually be a member — otherwise 403, never a silent fallback.
 */
final class ResolveTenant
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            abort(401);
        }

        $tenantId = $request->hasHeader('X-Tenant-Id')
            ? (int) $request->header('X-Tenant-Id')
            : $user->current_tenant_id;

        if ($tenantId === null || $tenantId <= 0) {
            abort(422, 'No tenant selected. Send an X-Tenant-Id header or set a current tenant.');
        }

        if (! $user->belongsToTenant($tenantId)) {
            abort(403, 'You are not a member of this tenant.');
        }

        $tenant = Tenant::query()->findOrFail($tenantId);
        $this->context->set($tenant);

        try {
            return $next($request);
        } finally {
            $this->context->set(null);
        }
    }
}
