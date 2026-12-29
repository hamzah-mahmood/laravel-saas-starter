<?php

declare(strict_types=1);

use App\Enums\Role;

it('grants owners a superset of admin permissions, and admins a superset of member permissions', function (): void {
    expect(Role::Owner->permissions())->toContain(...Role::Admin->permissions())
        ->and(Role::Admin->permissions())->toContain(...Role::Member->permissions());
});

it('reserves tenant deletion and billing for owners', function (): void {
    expect(Role::Owner->can('tenant.delete'))->toBeTrue()
        ->and(Role::Admin->can('tenant.delete'))->toBeFalse()
        ->and(Role::Member->can('billing.manage'))->toBeFalse();
});

it('never lets anyone assign the owner role directly', function (): void {
    foreach (Role::cases() as $role) {
        expect($role->assignable())->not->toContain(Role::Owner);
    }
    expect(Role::Member->assignable())->toBe([]);
});
