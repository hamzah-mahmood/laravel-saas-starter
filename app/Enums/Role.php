<?php

declare(strict_types=1);

namespace App\Enums;

enum Role: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Member = 'member';

    /**
     * Permissions granted to each role. Keep this the single source of truth;
     * policies call `$role->can('projects.delete')` instead of comparing roles.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => [...self::Admin->permissions(), 'tenant.delete', 'billing.manage', 'members.transfer-ownership'],
            self::Admin => [...self::Member->permissions(), 'tenant.update', 'members.invite', 'members.remove', 'members.update-role', 'projects.delete', 'audit.view'],
            self::Member => ['tenant.view', 'members.view', 'projects.view', 'projects.create', 'projects.update'],
        };
    }

    public function can(string $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /** Roles an actor with this role may assign to others (nobody assigns Owner; ownership is transferred). */
    public function assignable(): array
    {
        return match ($this) {
            self::Owner, self::Admin => [self::Admin, self::Member],
            self::Member => [],
        };
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
