<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ProjectStatus;
use App\Services\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

final class StoreProjectRequest extends FormRequest
{
    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->id();

        return [
            // Uniqueness is per tenant, not global — two tenants may both have "Website".
            'name' => ['required', 'string', 'max:120', Rule::unique('projects', 'name')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['sometimes', new Enum(ProjectStatus::class)],
        ];
    }
}
