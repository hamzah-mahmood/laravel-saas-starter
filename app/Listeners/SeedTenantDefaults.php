<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\TenantCreated;
use App\Models\Project;
use App\Services\TenantContext;

/** Example of tenant-scoped work triggered by an event: give every new workspace a starter project. */
final class SeedTenantDefaults
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(TenantCreated $event): void
    {
        $this->context->runAs($event->tenant, function () use ($event): void {
            Project::query()->create([
                'owner_id' => $event->owner->id,
                'name' => 'Getting started',
                'description' => 'Your first project. Rename or delete it.',
            ]);
        });
    }
}
