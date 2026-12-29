<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\AuditLog;
use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Generic audit trail. Register for any model: `Project::observe(AuditObserver::class)`.
 * Records only the changed attributes (minus noise) so the log stays small and useful.
 */
final class AuditObserver
{
    /** @var list<string> */
    private const IGNORED = ['updated_at', 'created_at', 'remember_token', 'password'];

    public function __construct(private readonly TenantContext $context) {}

    public function created(Model $model): void
    {
        $this->record('created', $model, ['after' => $this->clean($model->getAttributes())]);
    }

    public function updated(Model $model): void
    {
        $changed = $this->clean($model->getChanges());

        if ($changed === []) {
            return;
        }

        $before = array_intersect_key($model->getOriginal(), $changed);
        $this->record('updated', $model, ['before' => $before, 'after' => $changed]);
    }

    public function deleted(Model $model): void
    {
        $this->record(method_exists($model, 'isForceDeleting') && $model->isForceDeleting() ? 'force_deleted' : 'deleted', $model);
    }

    public function restored(Model $model): void
    {
        $this->record('restored', $model);
    }

    /** @param  array<string, mixed>|null  $changes */
    private function record(string $action, Model $model, ?array $changes = null): void
    {
        AuditLog::query()->create([
            'tenant_id' => $model->getAttribute('tenant_id') ?? $this->context->id(),
            'user_id' => auth()->id(),
            'action' => $action,
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'changes' => $changes,
            'ip_address' => request()?->ip(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function clean(array $attributes): array
    {
        return array_diff_key($attributes, array_flip(self::IGNORED));
    }
}
