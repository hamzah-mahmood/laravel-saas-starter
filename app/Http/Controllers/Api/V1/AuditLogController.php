<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class AuditLogController extends Controller
{
    public function index(Request $request, TenantContext $context): AnonymousResourceCollection
    {
        // AuditLog intentionally does NOT use BelongsToTenant (it also records tenant-less events),
        // so scope it explicitly here. The route is additionally gated by tenant.can:audit.view.
        $logs = AuditLog::query()
            ->where('tenant_id', $context->id())
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->query('action')))
            ->latest('id')
            ->paginate(min((int) $request->query('per_page', '25'), 100));

        return AuditLogResource::collection($logs);
    }
}
