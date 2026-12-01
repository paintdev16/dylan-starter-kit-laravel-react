<?php

namespace App\Http\Controllers\Api\Auth;

use App\Actions\Auth\RevokeUserSessionsAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\LoginRequest;
use App\Http\Resources\Api\Auth\UserResource;
use App\Models\User;
use App\Services\Dining\DiningVersions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthenticatedSessionController extends Controller
{
    /**
     * Authenticate a user and issue a Sanctum personal access token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $request->ensureIsNotRateLimited();

        $password = $request->string('password')->value();

        /** @var array{0: ?User, 1: ?string} $result */
        $result = (new Timebox)->call(function (Timebox $timebox) use ($request, $password): array {
            $user = User::query()
                ->where('email', $request->string('email')->value())
                ->first();

            $error = match (true) {
                ! $user instanceof User || ! Hash::check($password, $user->password) => 'auth.failed',
                ! $user->canSignIn() => 'auth.client_sign_in_disabled',
                default => null,
            };

            if ($error === null) {
                $timebox->returnEarly();
            }

            return [$user, $error];
        }, microseconds: 200_000);

        [$user, $error] = $result;

        if ($error !== null || ! $user instanceof User) {
            $request->hitRateLimiter();

            throw ValidationException::withMessages([
                'email' => [__($error ?? 'auth.failed')],
            ]);
        }

        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => $password])->save();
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
     * Revoke the current access token or end the stateful web session.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $currentToken = $request->user()?->currentAccessToken();

        if ($request->bearerToken() !== null && $currentToken instanceof PersonalAccessToken) {
            $currentToken->delete();
        } else {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        return response()->json([
            'message' => 'Sesión cerrada correctamente.',
        ]);
    }

    /**
     * Revoke all personal access tokens and active sessions for the authenticated user.
     */
    public function logoutAll(Request $request, RevokeUserSessionsAction $revokeUserSessions): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $revokeUserSessions->handle($user);

        if ($request->bearerToken() === null) {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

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
