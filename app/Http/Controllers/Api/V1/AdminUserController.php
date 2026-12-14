<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\AdminUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Modules\Admin\Services\AdminManagementService;
use App\Modules\Identity\Enums\UserStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API v1 admin users (permission middleware on routes; audited service). */
class AdminUserController extends ApiController
{
    public function __construct(private readonly AdminManagementService $admin) {}

    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $users = User::query()->with('roles:id,slug')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->when($request->query('role'), fn ($q) => $q->whereHas('roles',
                fn ($r) => $r->where('slug', $request->query('role'))))
            ->when(in_array($request->query('status'), array_column(UserStatus::cases(), 'value'), true),
                fn ($q) => $q->where('status', $request->query('status')))
            ->orderByDesc('id')
            ->paginate(min(max((int) $request->query('per_page', 15), 5), 100));

        return $this->success([
            'users' => UserResource::collection($users->items()),
            'pagination' => [
                'current_page' => $users->currentPage(), 'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(), 'total' => $users->total(),
            ],
        ]);
    }

    public function store(AdminUserRequest $request): JsonResponse
    {
        $user = $this->admin->createUser($request->user(), $request->validated(), $request);

        return $this->success(['user' => new UserResource($user)], __('app.admin.user_created'), 201);
    }

    public function show(Request $request, User $user): JsonResponse
    {
        return $this->success(['user' => new UserResource($user->load('roles:id,slug'))]);
    }

    public function update(AdminUserRequest $request, User $user): JsonResponse
    {
        $user = $this->admin->updateUser($request->user(), $user, $request->validated(), $request);

        return $this->success(['user' => new UserResource($user)], __('app.admin.user_updated'));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->admin->deleteUser($request->user(), $user, $request);

        return $this->success(message: __('app.admin.user_deleted'));
    }
}
