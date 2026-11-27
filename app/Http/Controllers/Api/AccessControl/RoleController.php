<?php

namespace App\Http\Controllers\Api\AccessControl;

use App\Actions\AccessControl\CreateRoleAction;
use App\Actions\AccessControl\UpdateRoleAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\AccessControl\StoreRoleRequest;
use App\Http\Requests\AccessControl\UpdateRoleRequest;
use App\Http\Resources\Api\AccessControl\PermissionResource;
use App\Http\Resources\Api\AccessControl\RoleResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    /**
     * Display a listing of web guard roles and available permissions.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Role::query()
            ->where('guard_name', 'web')
            ->with('permissions:id,name,display_name')
            ->orderBy('name');

        $search = $request->string('search')->trim()->value();

        if ($search !== '') {
            $query->where('name', 'like', "%{$search}%");
        }

        $permissions = Permission::query()
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->get();

        $perPage = $request->integer('per_page');

        if ($perPage > 0) {
            $paginator = $query->paginate(min($perPage, 100));

            return response()->json([
                'roles' => RoleResource::collection($paginator->getCollection()),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
                'permissions' => PermissionResource::collection($permissions),
            ]);
        }

        return response()->json([
            'roles' => RoleResource::collection($query->get()),
            'permissions' => PermissionResource::collection($permissions),
        ]);
    }

    /**
     * Display the specified web guard role.
     */
    public function show(Role $role): JsonResponse
    {
        if ($role->guard_name !== 'web') {
            abort(404);
        }

        $role->loadMissing('permissions:id,name,display_name');

        return response()->json([
            'role' => new RoleResource($role),
        ]);
    }

    /**
     * Store a newly created role and sync its permissions.
     */
    public function store(StoreRoleRequest $request, CreateRoleAction $createRole): JsonResponse
    {
        $role = $createRole->handle($request->validated());
        $role->loadMissing('permissions:id,name,display_name');

        return response()->json([
            'message' => 'Rol creado correctamente.',
            'role' => new RoleResource($role),
        ], 201);
    }

    /**
     * Update the specified role and sync its permissions.
     */
    public function update(UpdateRoleRequest $request, Role $role, UpdateRoleAction $updateRole): JsonResponse
    {
        $updatedRole = $updateRole->handle($role, $request->validated());
        $updatedRole->loadMissing('permissions:id,name,display_name');

        return response()->json([
            'message' => 'Rol actualizado correctamente.',
            'role' => new RoleResource($updatedRole),
        ]);
    }

    /**
     * Remove the specified role.
     */
    public function destroy(Role $role): JsonResponse
    {
        Gate::authorize('delete', $role);

        $role->delete();

        return response()->json([
            'message' => 'Rol eliminado correctamente.',
        ]);
    }
}
