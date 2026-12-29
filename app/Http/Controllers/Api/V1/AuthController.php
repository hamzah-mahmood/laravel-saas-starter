<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\TenantResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\TenantRegistrar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\TransientToken;
use Symfony\Component\HttpFoundation\Response;

final class AuthController extends Controller
{
    public function register(RegisterRequest $request, TenantRegistrar $registrar): JsonResponse
    {
        $tenant = $registrar->register($request->safe()->only(['name', 'email', 'password']), $request->string('tenant_name')->toString());
        /** @var User $user */
        $user = $tenant->owner();
        $token = $user->createToken($request->userAgent() ?? 'api')->plainTextToken;

        // The resource reports the caller's role; the caller is the user we just created.
        Auth::setUser($user);

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
            'tenant' => new TenantResource($tenant),
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        /** @var User|null $user */
        $user = User::query()->where('email', $request->string('email')->lower()->toString())->first();

        if ($user === null || ! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages(['email' => ['These credentials do not match our records.']]);
        }

        $token = $user->createToken($request->input('device_name', $request->userAgent() ?? 'api'))->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
            'tenants' => TenantResource::collection($user->tenants()->get()),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'user' => new UserResource($user),
            'tenants' => TenantResource::collection($user->tenants()->get()),
        ]);
    }

    public function logout(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        /** @var PersonalAccessToken|TransientToken|null $token */
        $token = $user->currentAccessToken();

        // Under Sanctum::actingAs() the token is a TransientToken, which has nothing to delete.
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->noContent();
    }

    public function logoutAll(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $user->tokens()->delete();

        return response()->noContent();
    }
}
