<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\RegisterRequest;
use App\Http\Resources\Api\Auth\UserResource;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;

class RegisteredUserController extends Controller
{
    /**
     * Register a new user and issue a Sanctum personal access token.
     */
    public function store(RegisterRequest $request): JsonResponse
    {
        abort_unless(Features::enabled(Features::registration()), 404);
        $user = User::query()->create([
            'name' => $request->string('name')->trim()->value(),
            'email' => $request->string('email')->value(),
            'password' => $request->string('password')->value(),
        ]);

        event(new Registered($user));

        $deviceName = $request->string('device_name')->trim()->value();
        $tokenName = $deviceName !== ''
            ? Str::limit($deviceName, 255, '')
            : (trim((string) $request->userAgent()) !== '' ? Str::limit(trim((string) $request->userAgent()), 255, '') : 'api');

        $token = $user->createToken($tokenName);
        $user->loadMissing(['roles.permissions', 'permissions']);

        return response()->json([
            'message' => 'Usuario registrado correctamente.',
            'user' => new UserResource($user),
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
        ], 201);
    }
}
