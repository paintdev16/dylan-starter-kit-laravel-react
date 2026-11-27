<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Auth\PersonalAccessTokenResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TokenController extends Controller
{
    /**
     * List all active personal access tokens for the authenticated user.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $tokens = $user->tokens()->latest()->get();

        return response()->json([
            'tokens' => PersonalAccessTokenResource::collection($tokens),
        ]);
    }

    /**
     * Revoke a specific personal access token belonging to the authenticated user.
     */
    public function destroy(Request $request, int $tokenId): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $token = $user->tokens()->whereKey($tokenId)->first();

        if ($token === null) {
            return response()->json([
                'message' => 'Token no encontrado.',
            ], 404);
        }

        $token->delete();

        return response()->json([
            'message' => 'Token revocado correctamente.',
        ]);
    }
}
