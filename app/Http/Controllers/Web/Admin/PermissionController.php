<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Requests\AdminPermissionRequest;
use App\Modules\Admin\Services\AdminManagementService;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PermissionController extends AdminController
{
    public function __construct(private readonly AdminManagementService $admin) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $permissions = Permission::query()
            ->with(['roles:id,slug,name'])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', $this->like($search))
                ->orWhere('slug', 'like', $this->like($search))
                ->orWhere('group', 'like', $this->like($search))))
            ->orderBy('group')->orderBy('slug')
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Admin/Permissions/Index', [
            'permissions' => $this->paginated($permissions, fn (Permission $p) => [
                'id' => $p->id, 'slug' => $p->slug, 'name' => $p->name,
                'group' => $p->group, 'description' => $p->description,
                'roles' => $p->roles->map(fn (Role $r) => ['slug' => $r->slug, 'name' => $r->name])->all(),
            ]),
            'filters' => ['search' => $search],
            'canUpdate' => $request->user()->hasPermission('permissions.update'),
        ]);
    }

    public function edit(Request $request, Permission $permission): Response
    {
        return Inertia::render('Admin/Permissions/Form', [
            'permission' => [
                'id' => $permission->id, 'slug' => $permission->slug,
                'name' => $permission->name, 'group' => $permission->group,
                'description' => $permission->description,
            ],
        ]);
    }

    /** Slug is immutable — it is referenced by middleware, gates and code. */
    public function update(AdminPermissionRequest $request, Permission $permission): RedirectResponse
    {
        $this->admin->updatePermission($request->user(), $permission, $request->validated(), $request);

        return redirect()->route('admin.permissions.index')
            ->with('success', __('app.admin.permission_updated'));
    }
}
