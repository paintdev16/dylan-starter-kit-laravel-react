<?php

namespace App\Http\Controllers\Web\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ApiTokenController extends Controller
{
    /**
     * Create a new Sanctum personal access token for the authenticated user.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $token = $user->createToken(trim((string) $validated['name']));

        $request->session()->flash('new_api_token', [
            'name' => $token->accessToken->name,
            'token' => $token->plainTextToken,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Token de acceso creado.']);

        return to_route('profile.edit');
    }

    /**
     * Revoke a specific Sanctum personal access token.
     */
    public function destroy(Request $request, int $tokenId): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $token = $user->tokens()->whereKey($tokenId)->first();

        if ($token === null) {
            abort(404);
        }

        $token->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Token revocado.']);

        return to_route('profile.edit');
    }

    /**
     * Revoke all Sanctum personal access tokens for the authenticated user.
     */
    public function destroyAll(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $user->tokens()->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Todos los tokens API fueron revocados.']);

        return to_route('profile.edit');
    }
}
