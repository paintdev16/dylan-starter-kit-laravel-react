<?php

namespace App\Http\Controllers\Api\Auth;

use App\Actions\Auth\RevokeUserSessionsAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\ForgotPasswordRequest;
use App\Http\Requests\Api\Auth\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    /**
     * Send a password reset link to the given email address.
     */
    public function sendResetLink(ForgotPasswordRequest $request): JsonResponse
    {
        /** @var string $status */
        $status = Password::sendResetLink($request->only('email'));

        if ($status !== Password::RESET_LINK_SENT) {
            throw ValidationException::withMessages([
                'email' => [__($status)],
            ]);
        }

        return response()->json([
            'message' => __($status),
        ]);
    }

    /**
     * Reset the user's password and revoke all existing API tokens.
     */
    public function reset(ResetPasswordRequest $request, RevokeUserSessionsAction $revokeUserSessions): JsonResponse
    {
        /** @var string $status */
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) use ($revokeUserSessions): void {
                $user->forceFill([
                    'password' => $password,
                ])->save();

                $revokeUserSessions->handle($user);

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [__($status)],
            ]);
        }

        return response()->json([
            'message' => __($status),
        ]);
    }
}
