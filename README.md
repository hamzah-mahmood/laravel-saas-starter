# laravel-saas-starter

[![ci](https://github.com/hamzah-mahmood/laravel-saas-starter/actions/workflows/ci.yml/badge.svg)](https://github.com/hamzah-mahmood/laravel-saas-starter/actions/workflows/ci.yml)
![laravel](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)
![php](https://img.shields.io/badge/PHP-8.3%20%7C%208.4-777BB4?logo=php&logoColor=white)
![pest](https://img.shields.io/badge/tests-Pest-5C2D91)
![phpstan](https://img.shields.io/badge/PHPStan-level%205-4F5B93)
![license](https://img.shields.io/badge/license-MIT-blue)

An **API-first, multi-tenant SaaS skeleton** for Laravel 12. One database, a
`tenant_id` on every tenant-owned table, and a small set of primitives that make
it hard to leak data between tenants by accident:

- a request-scoped `TenantContext`
- a `BelongsToTenant` trait (global scope + auto-fill + *fail closed*)
- `ResolveTenant` middleware that runs **before** route-model binding
- role → permission mapping in one enum, enforced by policies and a route middleware
- invitations, membership management, audit log, queued mail, scheduler, Docker, CI

It is intentionally small (≈ 40 application files) so the design is readable in
one sitting, and every behaviour that matters is covered by a Pest test.

---

## The tenancy model in 60 seconds

```
users ──< memberships >── tenants          (role per membership: owner | admin | member)
                           │
                           ├──< projects   (example tenant-owned resource)
                           ├──< invitations
                           └──< audit_logs
```

**Which tenant is a request acting on?** `ResolveTenant` reads `X-Tenant-Id`
(or falls back to the user's `current_tenant_id`), verifies the user is a member
(else `403`), and stores the tenant in `TenantContext`. One token can therefore
work across all of a user's workspaces.

**How are rows isolated?** Any model using `BelongsToTenant` gets a global scope
`WHERE tenant_id = <current>`. With no tenant in context the scope becomes
`WHERE 1 = 0` — a forgotten middleware returns *nothing*, never *everything*.
Creating a row without a tenant throws `TenantRequiredException`.

**Why does middleware order matter?** Laravel resolves `{project}` route bindings
in `SubstituteBindings`, which runs before route middleware. The starter slots
`ResolveTenant` into the global priority list right after `Authenticate`, so the
binding query is already scoped and a foreign id is simply a `404`
(`tests/Feature/TenantIsolationTest.php`).

```php
// app/Models/Project.php
class Project extends Model
{
    use BelongsToTenant;   // that's the whole integration
}
```

## Roles & permissions

```php
enum Role: string {
    case Owner = 'owner'; case Admin = 'admin'; case Member = 'member';

    public function permissions(): array { /* single source of truth */ }
    public function can(string $permission): bool { … }
    public function assignable(): array { /* nobody hands out Owner */ }
}
```

Three enforcement points, from coarse to fine:

| Layer | Example |
|---|---|
| Route middleware | `->middleware('tenant.can:audit.view')` |
| Policy | `ProjectPolicy::delete` → admins, or the project's own owner |
| Code | `$user->canInTenant('members.invite', $tenant)` |

## API

Base path `/api/v1`. Tenant-scoped routes need `Authorization: Bearer …` **and** `X-Tenant-Id`.

| Method | Path | Notes |
|---|---|---|
| `POST` | `/auth/register` | creates user + tenant + owner membership + starter project (one transaction) |
| `POST` | `/auth/login` | Sanctum token + list of tenants |
| `GET` | `/auth/me` · `POST /auth/logout` · `POST /auth/logout-all` | |
| `GET/POST` | `/tenants` | my workspaces / create another |
| `POST` | `/tenants/{id}/switch` | change default tenant |
| `GET/PATCH/DELETE` | `/tenant` | current tenant (delete = owner only, soft) |
| `GET` | `/members` · `PATCH/DELETE /members/{id}` | role changes; owner protected; anyone may leave |
| `GET/POST` | `/invitations` | admins+; re-invite rotates the token |
| `POST` | `/invitations/{token}/accept` | outside tenant scope; email must match |
| `GET/POST/GET/PATCH/DELETE` | `/projects…` | search, sort, paginate; per-tenant unique names |
| `GET` | `/audit-logs` | who changed what, before/after diffs |

Errors are JSON everywhere (`shouldRenderJsonWhen`), validation is `422` with
Laravel's standard shape, domain errors carry meaningful codes (`409` already a
member, `410` invitation expired).

## Run it

```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite          # default DB is SQLite for zero-setup local dev
php artisan migrate --seed              # seeds two tenants; password for all users: password
php artisan serve
```

```bash
# sign in and call a tenant-scoped endpoint
TOKEN=$(curl -s localhost:8000/api/v1/auth/login -H 'Accept: application/json' \
  -d email=owner@acme.test -d password=password | jq -r .token)
curl -s localhost:8000/api/v1/projects -H "Authorization: Bearer $TOKEN" -H 'X-Tenant-Id: 1' | jq
```

Seeded accounts: `owner@acme.test` (owner of Acme, admin of Globex), `member@acme.test`, `owner@globex.test`.

### Quality gates

```bash
composer lint     # pint --test + phpstan (larastan, level 5)
composer test     # pest — tenancy isolation, auth, projects, memberships, invitations, audit
```

CI runs the same on PHP 8.3 and 8.4 against SQLite **and** MySQL 8.4, then builds the Docker image.

### Docker (production-shaped)

```bash
docker compose up --build       # nginx :8080 → php-fpm, MySQL 8.4, Redis, queue worker, scheduler
docker compose exec app php artisan migrate --seed
```

Multi-stage image: Composer deps built separately, `php:8.3-fpm-alpine` runtime with
opcache tuned (`validate_timestamps=0`), non-root `www-data`, health checks on every service.

## Project layout

```
app/
  Enums/Role.php                 permissions per role, assignable roles
  Services/TenantContext.php     request-scoped current tenant (scoped singleton, Octane-safe)
  Services/TenantRegistrar.php   sign-up / new-workspace use case (transactional)
  Services/InvitationService.php invite + accept rules
  Models/Concerns/BelongsToTenant.php, Models/Scopes/TenantScope.php
  Http/Middleware/ResolveTenant.php, EnsureTenantPermission.php
  Http/Controllers/Api/V1/*      thin controllers: validate → authorize → service → resource
  Http/Requests/*, Http/Resources/*
  Policies/ProjectPolicy.php, TenantPolicy.php
  Observers/AuditObserver.php    generic before/after audit trail
  Events/*, Listeners/*          TenantCreated → seed defaults; MemberInvited → queued mail
database/migrations, factories (withOwner/withMember helpers), seeders
tests/Feature/*                  HTTP-level behaviour; tests/Unit/* enum + context
docker/, Dockerfile, docker-compose.yml, .github/workflows/ci.yml
```

## Design notes

- **Single database, shared schema.** Simplest to operate, works with every Laravel
  feature, and fine until a tenant needs its own backups or region. The seams to move
  to database-per-tenant later are `TenantContext` and `TenantScope` — nothing else knows
  how isolation is implemented.
- **Scoped, not singleton.** `TenantContext` is bound with `$app->scoped()`, so Octane
  workers and queued jobs never inherit a previous request's tenant. Jobs that need a
  tenant call `$context->runAs($tenant, fn () => …)`.
- **Fail closed.** Missing tenant → empty result set and refused writes, never a
  cross-tenant leak. The test suite asserts this explicitly.
- **Strict models in dev/test.** `Model::shouldBeStrict()` turns N+1 lazy loads, silently
  discarded attributes and missing-attribute reads into exceptions before they reach prod.
- **Owner is special.** Ownership is never assigned through member endpoints; owners can't
  be demoted or removed there. (Transfer-ownership is a permission reserved for a dedicated
  flow you'd add with billing.)
- **Audit log is append-only and generic.** One observer, registered per model, stores
  only the changed keys. `AuditLog` deliberately does not use `BelongsToTenant` so it can
  also record tenant-less events; the endpoint scopes it explicitly.

## Adding a tenant-owned resource

1. Migration: `foreignId('tenant_id')->constrained()->cascadeOnDelete()` + an index starting with `tenant_id`.
2. Model: `use BelongsToTenant;` (and `Project::observe(AuditObserver::class)` if you want history).
3. Policy using `$user->canInTenant(...)`, permissions added to `Role::permissions()`.
4. Form requests: per-tenant uniqueness via `Rule::unique(...)->where('tenant_id', $context->id())`.
5. Tests: copy `ProjectTest.php`.

## Licence

MIT © Hamzah Mahmood
