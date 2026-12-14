<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\AdminPermissionRequest;
use App\Modules\Admin\Services\AdminManagementService;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API v1 admin permissions. Read + metadata update only (slug immutable);
 * the role => permission matrix is managed via /admin/roles. Mirrors the
 * web panel; mutations go through the audited AdminManagementService.
 */
class AdminPermissionController extends ApiController
{
    public function __construct(private readonly AdminManagementService $admin) {}

    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $permissions = Permission::query()
            ->with(['roles:id,slug,name'])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', $this->like($search))
                ->orWhere('slug', 'like', $this->like($search))
                ->orWhere('group', 'like', $this->like($search))))
            ->orderBy('group')->orderBy('slug')
            ->paginate($this->perPage($request));

        return $this->success([
            'permissions' => collect($permissions->items())
                ->map(fn (Permission $p) => $this->props($p))->all(),
            'pagination' => $this->pagination($permissions),
        ]);
    }

    public function update(AdminPermissionRequest $request, Permission $permission): JsonResponse
    {
        $permission = $this->admin->updatePermission(
            $request->user(), $permission, $request->validated(), $request,
        );

        return $this->success(
            ['permission' => $this->props($permission->load('roles:id,slug,name'))],
            __('app.admin.permission_updated'),
        );
    }

    /** @return array<string, mixed> */
    private function props(Permission $permission): array
    {
        return [
            'id' => $permission->id, 'slug' => $permission->slug,
            'name' => $permission->name, 'group' => $permission->group,
            'description' => $permission->description,
            'roles' => $permission->roles
                ->map(fn (Role $r) => ['slug' => $r->slug, 'name' => $r->name])->all(),
        ];
    }
}
