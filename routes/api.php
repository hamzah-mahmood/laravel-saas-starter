<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\TenantController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    // ---- Public ---------------------------------------------------------
    Route::middleware('throttle:auth')->group(function (): void {
        Route::post('auth/register', [AuthController::class, 'register'])->name('auth.register');
        Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
    });

    // ---- Authenticated, no tenant context -------------------------------
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('auth/logout-all', [AuthController::class, 'logoutAll'])->name('auth.logout-all');

        Route::get('tenants', [TenantController::class, 'index'])->name('tenants.index');
        Route::post('tenants', [TenantController::class, 'store'])->name('tenants.store');
        Route::post('tenants/{tenant}/switch', [TenantController::class, 'switchTo'])->name('tenants.switch');

        Route::post('invitations/{token}/accept', [MemberController::class, 'accept'])->name('invitations.accept');
    });

    // ---- Authenticated + tenant resolved --------------------------------
    Route::middleware(['auth:sanctum', 'tenant'])->group(function (): void {
        Route::get('tenant', [TenantController::class, 'show'])->name('tenant.show');
        Route::patch('tenant', [TenantController::class, 'update'])->name('tenant.update');
        Route::delete('tenant', [TenantController::class, 'destroy'])->name('tenant.destroy');

        Route::get('members', [MemberController::class, 'index'])->name('members.index');
        Route::patch('members/{membership}', [MemberController::class, 'update'])->name('members.update');
        Route::delete('members/{membership}', [MemberController::class, 'destroy'])->name('members.destroy');

        Route::middleware('tenant.can:members.invite')->group(function (): void {
            Route::get('invitations', [MemberController::class, 'invitations'])->name('invitations.index');
            Route::post('invitations', [MemberController::class, 'invite'])->name('invitations.store');
        });

        Route::apiResource('projects', ProjectController::class);

        Route::get('audit-logs', [AuditLogController::class, 'index'])
            ->middleware('tenant.can:audit.view')
            ->name('audit-logs.index');
    });
});
