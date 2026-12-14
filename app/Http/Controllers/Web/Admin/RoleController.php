<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Requests\AdminRoleRequest;
use App\Models\User;
use App\Modules\Admin\Services\AdminManagementService;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends AdminController
{
    public function __construct(private readonly AdminManagementService $admin) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $roles = Role::query()
            ->withCount(['users', 'permissions'])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', $this->like($search))
                ->orWhere('slug', 'like', $this->like($search))))
            ->orderBy('id')
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Admin/Roles/Index', [
            'roles' => $this->paginated($roles, fn (Role $role) => $this->summary($role)),
            'filters' => ['search' => $search],
            'can' => $this->abilities($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Admin/Roles/Form', [
            'role' => null,
            'permissionGroups' => $this->permissionGroups(),
        ]);
    }

    public function store(AdminRoleRequest $request): RedirectResponse
    {
        $role = $this->admin->createRole($request->user(), $request->validated(), $request);

        return redirect()->route('admin.roles.show', $role)
            ->with('success', __('app.admin.role_created'));
    }

    public function show(Request $request, Role $role): Response
    {
        $role->loadCount(['users', 'permissions'])->load('permissions:id,slug,name,group');

        return Inertia::render('Admin/Roles/Show', [
            'role' => [
                ...$this->summary($role),
                'description' => $role->description,
                'permissions' => $role->permissions->map(fn (Permission $p) => [
                    'slug' => $p->slug, 'name' => $p->name, 'group' => $p->group,
                ])->all(),
            ],
            'users' => $role->users()->orderBy('name')->limit(50)->get(['users.id', 'name', 'email', 'status'])
                ->map(fn (User $u) => [
                    'id' => $u->id, 'name' => $u->name, 'email' => $u->email,
                    'status' => $u->status?->value,
                ])->all(),
            'can' => $this->abilities($request),
            'canViewUsers' => $request->user()->hasPermission('users.view'),
        ]);
    }

    public function edit(Request $request, Role $role): Response
    {
        return Inertia::render('Admin/Roles/Form', [
            'role' => [
                'id' => $role->id, 'name' => $role->name, 'slug' => $role->slug,
                'description' => $role->description, 'is_system' => (bool) $role->is_system,
                'permissions' => $role->permissions()->pluck('slug')->all(),
            ],
            'permissionGroups' => $this->permissionGroups(),
        ]);
    }

    public function update(AdminRoleRequest $request, Role $role): RedirectResponse
    {
        $this->admin->updateRole($request->user(), $role, $request->validated(), $request);

        return redirect()->route('admin.roles.show', $role)
            ->with('success', __('app.admin.role_updated'));
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        $this->admin->deleteRole($request->user(), $role, $request);

        return redirect()->route('admin.roles.index')
            ->with('success', __('app.admin.role_deleted'));
    }

    /** @return array<string, mixed> */
    private function summary(Role $role): array
    {
        return [
            'id' => $role->id, 'name' => $role->name, 'slug' => $role->slug,
            'is_system' => (bool) $role->is_system,
            'users_count' => $role->users_count ?? $role->users()->count(),
            'permissions_count' => $role->permissions_count ?? $role->permissions()->count(),
        ];
    }

    /** @return list<array{group: string, permissions: list<array{slug: string, name: string}>}> */
    private function permissionGroups(): array
    {
        return Permission::query()->orderBy('group')->orderBy('slug')->get()
            ->groupBy('group')
            ->map(fn ($permissions, string $group) => [
                'group' => $group,
                'permissions' => $permissions->map(fn (Permission $p) => [
                    'slug' => $p->slug, 'name' => $p->name,
                ])->values()->all(),
            ])->values()->all();
    }

    /** @return array<string, bool> */
    private function abilities(Request $request): array
    {
        $user = $request->user();

        return [
            'create' => $user->hasPermission('roles.create'),
            'update' => $user->hasPermission('roles.update'),
            'delete' => $user->hasPermission('roles.delete'),
        ];
    }
}
