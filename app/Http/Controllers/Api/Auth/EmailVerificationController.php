<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Auth\UserResource;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    /**
     * Resend the email verification notification.
     */
    public function send(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        if ($user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Tu correo electrónico ya está verificado.',
            ]);
        }

        $user->sendEmailVerificationNotification();

        return response()->json([
            'message' => 'Se ha enviado un nuevo enlace de verificación a tu correo electrónico.',
        ]);
    }

    /**
     * Mark the authenticated user's email address as verified.
     */
    public function verify(Request $request, string $id, string $hash): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        if (
            (string) $user->getKey() !== $id
            || ! hash_equals(sha1($user->getEmailForVerification()), $hash)
        ) {
            abort(403, 'Enlace de verificación inválido.');
        }

        if ($user->hasVerifiedEmail()) {
            $user->loadMissing(['roles.permissions', 'permissions']);

            return response()->json([
                'message' => 'Tu correo electrónico ya está verificado.',
                'user' => new UserResource($user),
            ]);
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        $user->loadMissing(['roles.permissions', 'permissions']);

        return response()->json([
            'message' => 'Correo electrónico verificado correctamente.',
            'user' => new UserResource($user),
        ]);
    }
}
