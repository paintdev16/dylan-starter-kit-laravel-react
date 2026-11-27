<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\LoginRequest;
use App\Http\Resources\Api\Auth\UserResource;
use App\Models\User;
use App\Services\Dining\DiningVersions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthenticatedSessionController extends Controller
{
    /**
     * Authenticate a user and issue a Sanctum personal access token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $request->ensureIsNotRateLimited();

        $user = User::query()
            ->where('email', $request->string('email')->value())
            ->first();

        $error = match (true) {
            ! $user instanceof User || ! Hash::check($request->string('password')->value(), $user->password) => 'auth.failed',
            ! $user->canSignIn() => 'auth.client_sign_in_disabled',
            default => null,
        };

        if ($error !== null) {
            $request->hitRateLimiter();

            throw ValidationException::withMessages([
                'email' => [__($error)],
            ]);
        }

        $request->clearRateLimiter();

        $token = $user->createToken($this->resolveDeviceName($request));
        $user->loadMissing(['roles.permissions', 'permissions']);

        return response()->json([
            'message' => 'Inicio de sesión exitoso.',
            'user' => new UserResource($user),
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'dining_versions' => DiningVersions::forUser($user),
        ]);
    }

    /**
     * Return the currently authenticated user.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $user->loadMissing(['roles.permissions', 'permissions']);

        return response()->json([
            'user' => new UserResource($user),
        ]);
    }

    /**
     * Revoke the current access token.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        if ($request->bearerToken() !== null) {
            $user->currentAccessToken()->delete();
        }

        return response()->json([
            'message' => 'Sesión cerrada correctamente.',
        ]);
    }

    /**
     * Revoke all personal access tokens for the authenticated user.
     */
    public function logoutAll(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $user->tokens()->delete();

        return response()->json([
            'message' => 'Se cerraron todas las sesiones activas.',
        ]);
    }

    /**
     * Resolve a safe device name for the personal access token.
     */
    private function resolveDeviceName(Request $request): string
    {
        $deviceName = $request->string('device_name')->trim()->value();

        if ($deviceName !== '') {
            return Str::limit($deviceName, 255, '');
        }

        $userAgent = trim((string) $request->userAgent());

        return $userAgent !== '' ? Str::limit($userAgent, 255, '') : 'api';
    }
}
