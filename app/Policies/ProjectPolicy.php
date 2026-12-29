<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Services\TenantContext;

final class ProjectPolicy
{
    public function __construct(private readonly TenantContext $context) {}

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'projects.view');
    }

    public function view(User $user, Project $project): bool
    {
        return $this->sameTenant($project) && $this->can($user, 'projects.view');
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'projects.create');
    }

    public function update(User $user, Project $project): bool
    {
        return $this->sameTenant($project) && $this->can($user, 'projects.update');
    }

    public function delete(User $user, Project $project): bool
    {
        // Admins may delete anything; members may delete only their own projects.
        return $this->sameTenant($project)
            && ($this->can($user, 'projects.delete') || $project->owner_id === $user->id);
    }

    private function can(User $user, string $permission): bool
    {
        $tenant = $this->context->get();

        return $tenant !== null && $user->canInTenant($permission, $tenant);
    }

    private function sameTenant(Project $project): bool
    {
        return $project->tenant_id === $this->context->id();
    }
}
