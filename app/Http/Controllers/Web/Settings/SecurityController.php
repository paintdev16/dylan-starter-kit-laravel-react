<?php

namespace App\Http\Controllers\Web\Settings;

use App\Actions\Auth\RevokeUserSessionsAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class SecurityController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(PasswordUpdateRequest $request, RevokeUserSessionsAction $revokeUserSessions): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $user->update([
            'password' => $request->string('password')->value(),
        ]);

        $revokeUserSessions->handle(
            $user,
            exceptSessionId: $request->hasSession() ? $request->session()->getId() : null,
        );

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Contraseña actualizada.')]);

        return back();
    }
}
