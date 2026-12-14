<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\AdminRoleRequest;
use App\Modules\Admin\Services\AdminManagementService;
use App\Modules\Identity\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API v1 admin roles with permission sync. */
class AdminRoleController extends ApiController
{
    public function __construct(private readonly AdminManagementService $admin) {}

    public function index(Request $request): JsonResponse
    {
        $roles = Role::query()->withCount(['users', 'permissions'])->orderBy('id')->get();

        return $this->success(['roles' => $roles->map(fn (Role $r) => $this->props($r))->all()]);
    }

    public function store(AdminRoleRequest $request): JsonResponse
    {
        $role = $this->admin->createRole($request->user(), $request->validated(), $request);

        return $this->success(['role' => $this->props($role->loadCount(['users', 'permissions']))],
            __('app.admin.role_created'), 201);
    }

    public function show(Request $request, Role $role): JsonResponse
    {
        return $this->success(['role' => $this->props($role->loadCount(['users', 'permissions']))]);
    }

    public function update(AdminRoleRequest $request, Role $role): JsonResponse
    {
        $role = $this->admin->updateRole($request->user(), $role, $request->validated(), $request);

        return $this->success(['role' => $this->props($role->loadCount(['users', 'permissions']))],
            __('app.admin.role_updated'));
    }

    public function destroy(Request $request, Role $role): JsonResponse
    {
        $this->admin->deleteRole($request->user(), $role, $request);

        return $this->success(message: __('app.admin.role_deleted'));
    }

    /** @return array<string, mixed> */
    private function props(Role $role): array
    {
        return [
            'id' => $role->id, 'slug' => $role->slug, 'name' => $role->name,
            'description' => $role->description, 'is_system' => (bool) $role->is_system,
            'users_count' => $role->users_count ?? $role->users()->count(),
            'permissions_count' => $role->permissions_count ?? $role->permissions()->count(),
            'permissions' => $role->permissions()->pluck('slug')->all(),
        ];
    }
}
