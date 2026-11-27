<?php

namespace App\Http\Controllers\Api\AccessControl;

use App\Actions\AccessControl\CreateUserAction;
use App\Actions\AccessControl\DeleteUserAction;
use App\Actions\AccessControl\UpdateUserAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\AccessControl\StoreUserRequest;
use App\Http\Requests\AccessControl\UpdateUserRequest;
use App\Http\Resources\Api\AccessControl\ManagedUserResource;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    /**
     * Display a listing of users and available web guard roles.
     */
    public function index(Request $request): JsonResponse
    {
        $query = User::query()
            ->with('roles:id,name')
            ->orderBy('name');

        $search = $request->string('search')->trim()->value();

        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $roleFilter = $request->string('role')->trim()->value();

        if ($roleFilter !== '') {
            $query->whereHas('roles', function (Builder $builder) use ($roleFilter): void {
                $builder->where('guard_name', 'web');

                if (ctype_digit($roleFilter)) {
                    $builder->where('id', (int) $roleFilter);
                } else {
                    $builder->where('name', $roleFilter);
                }
            });
        }

        $roles = Role::query()
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
            ])
            ->values()
            ->all();

        $perPage = $request->integer('per_page');

        if ($perPage > 0) {
            $paginator = $query->paginate(min($perPage, 100));

            return response()->json([
                'users' => ManagedUserResource::collection($paginator->getCollection()),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
                'roles' => $roles,
            ]);
        }

        return response()->json([
            'users' => ManagedUserResource::collection($query->get()),
            'roles' => $roles,
        ]);
    }

    /**
     * Display the specified user.
     */
    public function show(User $user): JsonResponse
    {
        $user->loadMissing('roles:id,name');

        return response()->json([
            'user' => new ManagedUserResource($user),
        ]);
    }

    /**
     * Store a newly created user and assign roles.
     */
    public function store(StoreUserRequest $request, CreateUserAction $createUser): JsonResponse
    {
        $user = $createUser->handle($request->validated());
        $user->loadMissing('roles:id,name');

        return response()->json([
            'message' => 'Usuario creado correctamente.',
            'user' => new ManagedUserResource($user),
        ], 201);
    }

    /**
     * Update the specified user and sync their roles.
     */
    public function update(UpdateUserRequest $request, User $user, UpdateUserAction $updateUser): JsonResponse
    {
        $updatedUser = $updateUser->handle($user, $request->validated());
        $updatedUser->loadMissing('roles:id,name');

        return response()->json([
            'message' => 'Usuario actualizado correctamente.',
            'user' => new ManagedUserResource($updatedUser),
        ]);
    }

    /**
     * Remove the specified user and revoke their Sanctum tokens.
     */
    public function destroy(User $user, DeleteUserAction $deleteUser): JsonResponse
    {
        $deleteUser->handle($user);

        return response()->json([
            'message' => 'Usuario eliminado correctamente.',
        ]);
    }
}
