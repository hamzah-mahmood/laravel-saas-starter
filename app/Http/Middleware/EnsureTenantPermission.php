<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route-level permission gate: `->middleware('tenant.can:members.invite')`.
 * Policies still guard individual models; this is the coarse first line.
 */
final class EnsureTenantPermission
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        /** @var User $user */
        $user = $request->user();
        $tenant = $this->context->get();

        if ($tenant === null || ! $user->canInTenant($permission, $tenant)) {
            abort(403, "Missing permission: {$permission}");
        }

        return $next($request);
    }
}
