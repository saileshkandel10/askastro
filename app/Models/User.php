<?php

namespace App\Models;

use App\Modules\Astrologers\Models\AstrologerFavorite;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\SocialAccount;
use App\Modules\Identity\Models\UserAddress;
use App\Modules\Identity\Models\UserConsent;
use App\Modules\Identity\Models\UserDevice;
use App\Modules\Identity\Models\UserProfile;
use App\Modules\Identity\Services\RoleService;
use App\Modules\Notifications\Notifications\ResetPasswordNotification;
use App\Modules\Notifications\Notifications\VerifyEmailNotification;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'locale', 'phone', 'status', 'avatar_path'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /** @var list<string>|null Per-request permission slug cache. */
    private ?array $permissionSlugCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'status' => UserStatus::class,
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')
            ->withPivot('assigned_at');
    }

    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(UserAddress::class);
    }

    public function defaultAddress(): HasOne
    {
        return $this->hasOne(UserAddress::class)->where('is_default', true);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(UserDevice::class);
    }

    public function mobileDevices(): HasMany
    {
        return $this->hasMany(\App\Modules\Mobile\Models\MobileDevice::class);
    }

    public function consents(): HasMany
    {
        return $this->hasMany(UserConsent::class);
    }

    public function astrologerProfile(): HasOne
    {
        return $this->hasOne(AstrologerProfile::class);
    }

    public function astrologerFavorites(): HasMany
    {
        return $this->hasMany(AstrologerFavorite::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(\App\Modules\Marketing\Models\Membership::class);
    }

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function hasRole(string $slug): bool
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->contains('slug', $slug);
        }

        return $this->roles()->where('slug', $slug)->exists();
    }

    /**
     * @param  list<string>  $slugs
     */
    public function hasAnyRole(array $slugs): bool
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->pluck('slug')->intersect($slugs)->isNotEmpty();
        }

        return $this->roles()->whereIn('slug', $slugs)->exists();
    }

    public function isAdmin(): bool
    {
        return $this->hasAnyRole(config('askastro.admin_roles', ['super_admin', 'admin']));
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /**
     * Permission slugs granted through the user's roles, cached on the
     * model instance for the request. Eager-loaded roles.permissions are
     * used when available; otherwise one query loads the slugs.
     *
     * @return list<string>
     */
    public function permissionSlugs(): array
    {
        if ($this->permissionSlugCache !== null) {
            return $this->permissionSlugCache;
        }

        if ($this->relationLoaded('roles')
            && $this->roles->every(fn (Role $role) => $role->relationLoaded('permissions'))) {
            $slugs = $this->roles
                ->flatMap(fn (Role $role) => $role->permissions->pluck('slug'))
                ->unique()->values()->all();
        } else {
            $slugs = Permission::query()
                ->join('role_permissions', 'role_permissions.permission_id', '=', 'permissions.id')
                ->join('user_roles', 'user_roles.role_id', '=', 'role_permissions.role_id')
                ->where('user_roles.user_id', $this->id)
                ->distinct()
                ->pluck('permissions.slug')
                ->all();
        }

        return $this->permissionSlugCache = $slugs;
    }

    public function forgetPermissionCache(): void
    {
        $this->permissionSlugCache = null;
    }

    /**
     * Super Admin bypasses the permission matrix (mirrors Gate::before);
     * every other role must hold the permission through a role.
     */
    public function hasPermission(string $slug): bool
    {
        return $this->isSuperAdmin() || in_array($slug, $this->permissionSlugs(), true);
    }

    /**
     * @param  list<string>  $slugs
     */
    public function hasAnyPermission(array $slugs): bool
    {
        return $this->isSuperAdmin()
            || array_intersect($slugs, $this->permissionSlugs()) !== [];
    }

    /**
     * @param  list<string>  $slugs
     */
    public function hasAllPermissions(array $slugs): bool
    {
        return $this->isSuperAdmin()
            || array_diff($slugs, $this->permissionSlugs()) === [];
    }

    /**
     * Convenience wrapper; audited assignments should go through RoleService.
     */
    public function assignRole(string $slug): void
    {
        app(RoleService::class)->assign($this, $slug);
    }

    /**
     * @return list<string>
     */
    /** Template-driven verification mail (notification_templates + lang fallback). */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    /** Template-driven password reset mail (notification_templates + lang fallback). */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path
            ? Storage::disk('public')->url($this->avatar_path)
            : null;
    }

    public function birthProfiles(): HasMany
    {
        return $this->hasMany(\App\Modules\Astrology\Models\BirthProfile::class);
    }

    public function astrologyReports(): HasMany
    {
        return $this->hasMany(\App\Modules\Astrology\Models\AstrologyReport::class);
    }

    public function roleSlugs(): array
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->pluck('slug')->all();
        }

        return $this->roles()->pluck('slug')->all();
    }
}
