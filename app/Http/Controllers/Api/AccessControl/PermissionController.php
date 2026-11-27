<?php

namespace App\Http\Controllers\Api\AccessControl;

use App\Http\Controllers\Controller;
use App\Http\Requests\AccessControl\StorePermissionRequest;
use App\Http\Requests\AccessControl\UpdatePermissionRequest;
use App\Http\Resources\Api\AccessControl\PermissionResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;

class PermissionController extends Controller
{
    /**
     * Display a listing of web guard permissions.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Permission::query()
            ->where('guard_name', 'web')
            ->orderBy('name');

        $search = $request->string('search')->trim()->value();

        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('display_name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $perPage = $request->integer('per_page');

        if ($perPage > 0) {
            $paginator = $query->paginate(min($perPage, 100));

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

        return response()->json([
            'permissions' => PermissionResource::collection($query->get()),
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
    public function store(StorePermissionRequest $request): JsonResponse
    {
        $data = $request->validated();

        $permission = Permission::query()->create([
            'name' => $data['name'],
            'display_name' => $data['display_name'] ?? null,
            'description' => $data['description'] ?? null,
            'guard_name' => 'web',
        ]);

        return response()->json([
            'message' => 'Permiso creado correctamente.',
            'permission' => new PermissionResource($permission),
        ], 201);
    }

    /**
     * Update the specified permission.
     */
    public function update(UpdatePermissionRequest $request, Permission $permission): JsonResponse
    {
        $permission->update($request->validated());

        return response()->json([
            'message' => 'Permiso actualizado correctamente.',
            'permission' => new PermissionResource($permission->fresh()),
        ]);
    }

    /**
     * Remove the specified permission.
     */
    public function destroy(Permission $permission): JsonResponse
    {
        Gate::authorize('delete', $permission);

        $permission->delete();

        return response()->json([
            'message' => 'Permiso eliminado correctamente.',
        ]);
    }
}
