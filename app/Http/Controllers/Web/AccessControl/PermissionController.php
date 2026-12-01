<?php

namespace App\Http\Controllers\Web\AccessControl;

use App\Actions\AccessControl\CreatePermissionAction;
use App\Actions\AccessControl\DeletePermissionAction;
use App\Actions\AccessControl\UpdatePermissionAction;
use App\Concerns\RendersAccessControlPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\AccessControl\StorePermissionRequest;
use App\Http\Requests\AccessControl\UpdatePermissionRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Spatie\Permission\Models\Permission;

class PermissionController extends Controller
{
    use RendersAccessControlPage;

    public function index(Request $request): Response
    {
        return $this->renderAccessControlPage($request, 'permissions', [
            'permissions' => Permission::query()
                ->where('guard_name', 'web')
                ->orderBy('name')
                ->get(['id', 'name', 'display_name', 'description']),
        ]);
    }

    public function store(StorePermissionRequest $request, CreatePermissionAction $createPermission): RedirectResponse
    {
        $createPermission->handle($request->validated(), authorized: true);

        return back();
    }

    public function update(UpdatePermissionRequest $request, Permission $permission, UpdatePermissionAction $updatePermission): RedirectResponse
    {
        $updatePermission->handle($permission, $request->validated(), authorized: true);

        return back();
    }

    public function destroy(Permission $permission, DeletePermissionAction $deletePermission): RedirectResponse
    {
        $deletePermission->handle($permission);

        return back();
    }
}
