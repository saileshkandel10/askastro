<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Requests\AdminUserRequest;
use App\Http\Resources\ProfileResource;
use App\Http\Resources\UserDeviceResource;
use App\Models\User;
use App\Modules\Admin\Services\AdminManagementService;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends AdminController
{
    public function __construct(
        private readonly AdminManagementService $admin,
        private readonly ProfileService $profiles,
    ) {}

    public function index(Request $request): Response
    {
        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'role' => (string) $request->query('role', ''),
            'status' => (string) $request->query('status', ''),
            'sort' => (string) $request->query('sort', 'created_at'),
            'direction' => $request->query('direction') === 'asc' ? 'asc' : 'desc',
        ];
        $sort = in_array($filters['sort'], ['name', 'email', 'created_at', 'last_login_at'], true)
            ? $filters['sort'] : 'created_at';

        $users = User::query()
            ->with('roles:id,slug,name')
            ->when($filters['search'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', $this->like($filters['search']))
                ->orWhere('email', 'like', $this->like($filters['search']))
                ->orWhere('phone', 'like', $this->like($filters['search']))))
            ->when($filters['role'] !== '', fn ($q) => $q->whereHas('roles',
                fn ($r) => $r->where('slug', $filters['role'])))
            ->when(in_array($filters['status'], array_column(UserStatus::cases(), 'value'), true),
                fn ($q) => $q->where('status', $filters['status']))
            ->orderBy($sort, $filters['direction'])
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('Admin/Users/Index', [
            'users' => $this->paginated($users, fn (User $user) => $this->summary($user)),
            'filters' => $filters,
            'roles' => Role::query()->orderBy('id')->get(['id', 'slug', 'name'])
                ->map(fn (Role $r) => ['slug' => $r->slug, 'name' => $r->name])->all(),
            'statuses' => array_column(UserStatus::cases(), 'value'),
            'can' => $this->abilities($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Admin/Users/Form', [
            'user' => null,
            'roles' => $this->roleOptions(),
            'statuses' => array_column(UserStatus::cases(), 'value'),
            'locales' => config('askastro.locale_names', []),
        ]);
    }

    public function store(AdminUserRequest $request): RedirectResponse
    {
        $user = $this->admin->createUser($request->user(), $request->validated(), $request);

        return redirect()->route('admin.users.show', $user)
            ->with('success', __('app.admin.user_created'));
    }

    public function show(Request $request, User $user): Response
    {
        $user->load(['roles:id,slug,name', 'profile.country:id,name,iso2']);

        return Inertia::render('Admin/Users/Show', [
            'user' => [
                ...$this->summary($user),
                'profile' => (new ProfileResource($user))->resolve($request)['profile'],
                'country' => $user->profile?->country?->name,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'phone_verified_at' => $user->phone_verified_at?->toIso8601String(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'devices' => UserDeviceResource::collection(
                $user->devices()->whereNull('revoked_at')->latest('last_seen_at')->limit(20)->get(),
            )->resolve($request),
            'consents' => $this->profiles->currentConsents($user),
            'audit' => $request->user()->hasPermission('audit-logs.view')
                ? AuditLog::query()->with('actor:id,name')
                    ->where(fn ($q) => $q
                        ->where(fn ($w) => $w->where('subject_type', $user->getMorphClass())
                            ->where('subject_id', $user->id))
                        ->orWhere('actor_id', $user->id))
                    ->latest('id')->limit(20)->get()
                    ->map(fn (AuditLog $log) => [
                        'id' => $log->id, 'action' => $log->action,
                        'actor' => $log->actor?->name,
                        'created_at' => $log->created_at?->toIso8601String(),
                    ])->all()
                : [],
            'can' => $this->abilities($request),
            'isSelf' => $request->user()->id === $user->id,
        ]);
    }

    public function edit(Request $request, User $user): Response
    {
        $user->load('roles:id,slug');

        return Inertia::render('Admin/Users/Form', [
            'user' => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'phone' => $user->phone, 'locale' => $user->locale,
                'status' => $user->status?->value, 'roles' => $user->roleSlugs(),
            ],
            'roles' => $this->roleOptions(),
            'statuses' => array_column(UserStatus::cases(), 'value'),
            'locales' => config('askastro.locale_names', []),
        ]);
    }

    public function update(AdminUserRequest $request, User $user): RedirectResponse
    {
        $this->admin->updateUser($request->user(), $user, $request->validated(), $request);

        return redirect()->route('admin.users.show', $user)
            ->with('success', __('app.admin.user_updated'));
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->admin->deleteUser($request->user(), $user, $request);

        return redirect()->route('admin.users.index')
            ->with('success', __('app.admin.user_deleted'));
    }

    /** @return array<string, mixed> */
    private function summary(User $user): array
    {
        return [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
            'phone' => $user->phone, 'locale' => $user->locale,
            'status' => $user->status?->value,
            'avatar_url' => $user->avatarUrl(),
            'roles' => $user->roleSlugs(),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }

    /** @return list<array{slug: string, name: string, is_system: bool}> */
    private function roleOptions(): array
    {
        return Role::query()->orderBy('id')->get(['slug', 'name', 'is_system'])
            ->map(fn (Role $r) => ['slug' => $r->slug, 'name' => $r->name, 'is_system' => (bool) $r->is_system])
            ->all();
    }

    /** @return array<string, bool> */
    private function abilities(Request $request): array
    {
        $user = $request->user();

        return [
            'create' => $user->hasPermission('users.create'),
            'update' => $user->hasPermission('users.update'),
            'delete' => $user->hasPermission('users.delete'),
            'audit' => $user->hasPermission('audit-logs.view'),
        ];
    }
}
