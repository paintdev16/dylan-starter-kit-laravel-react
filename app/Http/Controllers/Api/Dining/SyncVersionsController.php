<?php

namespace App\Http\Controllers\Api\Dining;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Dining\DiningVersions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SyncVersionsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return response()->json(['data' => DiningVersions::forUser($user)])
            ->header('Cache-Control', 'no-store');
    }
}
