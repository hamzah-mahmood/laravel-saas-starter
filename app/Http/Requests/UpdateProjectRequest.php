<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Services\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

final class UpdateProjectRequest extends FormRequest
{
    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->id();
        /** @var Project $project */
        $project = $this->route('project');

        return [
            'name' => ['sometimes', 'string', 'max:120', Rule::unique('projects', 'name')->where('tenant_id', $tenantId)->whereNull('deleted_at')->ignore($project->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['sometimes', new Enum(ProjectStatus::class)],
        ];
    }
}
