<?php

namespace App\Http\Controllers\Web\Settings;

use App\Actions\AccessControl\SuperAdminGuard;
use App\Actions\Auth\RevokeUserSessionsAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();

        $tokens = $user instanceof User
            ? $user->tokens()->latest()->get()->map(fn (PersonalAccessToken $token): array => [
                'id' => $token->id,
                'name' => $token->name,
                'last_used_at' => $token->last_used_at?->toISOString(),
                'expires_at' => $token->expires_at?->toISOString(),
                'created_at' => $token->created_at?->toISOString(),
            ])->values()->all()
            : [];

        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => (bool) config('fortify.require_verified_email') && $user instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'apiTokens' => $tokens,
            'newApiToken' => $request->session()->get('new_api_token'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Perfil actualizado.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(
        ProfileDeleteRequest $request,
        RevokeUserSessionsAction $revokeUserSessions,
        SuperAdminGuard $superAdminGuard,
    ): RedirectResponse {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        try {
            $superAdminGuard->transaction($user, retainsSuperAdmin: false, operation: function () use ($user, $revokeUserSessions): void {
                Auth::logout();
                $revokeUserSessions->handle($user, rotateRememberToken: false);

                $user->delete();
            });
        } catch (AuthorizationException $exception) {
            $message = $exception->getMessage() ?: SuperAdminGuard::MESSAGE;
            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return back()->withErrors(['password' => $message]);
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
