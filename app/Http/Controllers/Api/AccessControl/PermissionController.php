<?php

namespace App\Http\Controllers\Api\AccessControl;

use App\Actions\AccessControl\CreatePermissionAction;
use App\Actions\AccessControl\DeletePermissionAction;
use App\Actions\AccessControl\UpdatePermissionAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\AccessControl\StorePermissionRequest;
use App\Http\Requests\AccessControl\UpdatePermissionRequest;
use App\Http\Resources\Api\AccessControl\PermissionResource;
use App\Support\SqlLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;

class PermissionController extends Controller
{
    /**
     * Display a paginated listing of web guard permissions.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Permission::query()
            ->where('guard_name', 'web')
            ->orderBy('name');

        $search = $request->string('search')->trim()->value();

        if ($search !== '') {
            SqlLike::whereAnyContains($query, ['name', 'display_name', 'description'], $search);
        }

        $perPage = min(max($request->integer('per_page', 25), 1), 100);
        $paginator = $query->paginate($perPage);

        return response()->json([
            'permissions' => PermissionResource::collection($paginator->getCollection()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Display the specified web guard permission.
     */
    public function show(Permission $permission): JsonResponse
    {
        if ($permission->guard_name !== 'web') {
            abort(404);
        }

        return response()->json([
            'permission' => new PermissionResource($permission),
        ]);
    }

    /**
     * Store a newly created web guard permission.
     */
    public function store(StorePermissionRequest $request, CreatePermissionAction $createPermission): JsonResponse
    {
        $permission = $createPermission->handle($request->validated(), authorized: true);

        return response()->json([
            'message' => 'Permiso creado correctamente.',
            'permission' => new PermissionResource($permission),
        ], 201);
    }

    /**
     * Update the specified permission.
     */
    public function update(UpdatePermissionRequest $request, Permission $permission, UpdatePermissionAction $updatePermission): JsonResponse
    {
        $updated = $updatePermission->handle($permission, $request->validated(), authorized: true);

        return response()->json([
            'message' => 'Permiso actualizado correctamente.',
            'permission' => new PermissionResource($updated),
        ]);
    }

    /**
     * Remove the specified permission.
     */
    public function destroy(Permission $permission, DeletePermissionAction $deletePermission): JsonResponse
    {
        $deletePermission->handle($permission);

        return response()->json([
            'message' => 'Permiso eliminado correctamente.',
        ]);
    }
}
