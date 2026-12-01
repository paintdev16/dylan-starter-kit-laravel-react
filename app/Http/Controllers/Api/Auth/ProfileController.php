<?php

namespace App\Http\Controllers\Api\Auth;

use App\Actions\AccessControl\SuperAdminGuard;
use App\Actions\Auth\RevokeUserSessionsAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\DeleteAccountRequest;
use App\Http\Requests\Api\Auth\UpdatePasswordRequest;
use App\Http\Requests\Api\Auth\UpdateProfileRequest;
use App\Http\Resources\Api\Auth\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

class ProfileController extends Controller
{
    /**
     * Update the authenticated user's profile information.
     */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $user->fill($request->validated());

        $emailChanged = $user->isDirty('email');

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        $user->loadMissing(['roles.permissions', 'permissions']);

        return response()->json([
            'message' => 'Perfil actualizado correctamente.',
            'user' => new UserResource($user),
        ]);
    }

    /**
     * Update the authenticated user's password.
     */
    public function updatePassword(
        UpdatePasswordRequest $request,
        RevokeUserSessionsAction $revokeUserSessions,
    ): JsonResponse {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $user->update([
            'password' => $request->string('password')->value(),
        ]);

        if ($request->boolean('revoke_other_tokens', true)) {
            $currentToken = $request->user()?->currentAccessToken();

            if ($request->bearerToken() !== null && $currentToken instanceof PersonalAccessToken) {
                $revokeUserSessions->handle(
                    $user,
                    exceptTokenId: $currentToken->id,
                );
            } else {
                $revokeUserSessions->handle(
                    $user,
                    exceptSessionId: $request->hasSession() ? $request->session()->getId() : null,
                );
            }
        }

        return response()->json([
            'message' => 'Contraseña actualizada correctamente.',
        ]);
    }

    /**
     * Delete the authenticated user's account and revoke all tokens.
     */
    public function destroy(
        DeleteAccountRequest $request,
        RevokeUserSessionsAction $revokeUserSessions,
        SuperAdminGuard $superAdminGuard,
    ): JsonResponse {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $superAdminGuard->transaction($user, retainsSuperAdmin: false, operation: function () use ($request, $user, $revokeUserSessions): void {
            if ($request->bearerToken() === null) {
                Auth::guard('web')->logout();
            }

            $revokeUserSessions->handle($user, rotateRememberToken: false);

            $user->delete();
        });

        if ($request->bearerToken() === null && $request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json([
            'message' => 'Cuenta eliminada correctamente.',
        ]);
    }
}
