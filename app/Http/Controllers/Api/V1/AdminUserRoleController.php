<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\UserResource;
use App\Models\User;
use App\Modules\Identity\Services\RoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminUserRoleController extends ApiController
{
    public function __construct(private readonly RoleService $roles) {}

    public function update(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in(config('askastro.roles', []))],
        ]);

        $this->roles->sync($user, $validated['roles'], actor: $request->user(), request: $request);

        return $this->success(['user' => new UserResource($user->fresh())]);
    }
}
