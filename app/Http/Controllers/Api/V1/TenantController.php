<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TenantResource;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use App\Services\TenantRegistrar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

final class TenantController extends Controller
{
    /** Tenants the current user belongs to (no tenant context needed). */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        return TenantResource::collection($user->tenants()->orderBy('name')->get());
    }

    /** Create an additional workspace; the creator becomes its owner. */
    public function store(Request $request, TenantRegistrar $registrar): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:120']]);
        /** @var User $user */
        $user = $request->user();

        return (new TenantResource($registrar->createForUser($user, $data['name'])))->response()->setStatusCode(201);
    }

    public function show(TenantContext $context): TenantResource
    {
        /** @var Tenant $tenant */
        $tenant = $context->get();
        $this->authorize('view', $tenant);

        return new TenantResource($tenant);
    }

    public function update(Request $request, TenantContext $context): TenantResource
    {
        /** @var Tenant $tenant */
        $tenant = $context->get();
        $this->authorize('update', $tenant);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'settings' => ['sometimes', 'array'],
        ]);
        $tenant->update($data);

        return new TenantResource($tenant->refresh());
    }

    /** Switch the user's default tenant (used when no X-Tenant-Id header is sent). */
    public function switchTo(Request $request, Tenant $tenant): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->belongsToTenant($tenant), 403);

        $user->forceFill(['current_tenant_id' => $tenant->id])->save();

        return response()->json(['tenant' => new TenantResource($tenant)]);
    }

    public function destroy(TenantContext $context): Response
    {
        /** @var Tenant $tenant */
        $tenant = $context->get();
        $this->authorize('delete', $tenant);
        $tenant->delete();

        return response()->noContent();
    }
}
