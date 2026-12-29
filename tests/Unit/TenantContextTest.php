<?php

declare(strict_types=1);

use App\Models\Tenant;
use App\Services\TenantContext;

it('restores the previous tenant after runAs, even when the callback throws', function (): void {
    $context = new TenantContext;
    $a = new Tenant(['name' => 'A']);
    $a->id = 1;
    $b = new Tenant(['name' => 'B']);
    $b->id = 2;

    $context->set($a);

    try {
        $context->runAs($b, function () use ($context): void {
            expect($context->id())->toBe(2);
            throw new RuntimeException('boom');
        });
    } catch (RuntimeException) {
    }

    expect($context->id())->toBe(1);
});

it('is scoped per container resolution cycle', function (): void {
    $first = app(TenantContext::class);
    expect(app(TenantContext::class))->toBe($first);

    app()->forgetScopedInstances();
    expect(app(TenantContext::class))->not->toBe($first);
});
