<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use Database\Factories\UserDeviceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\PersonalAccessToken;

class UserDevice extends Model
{
    /** @use HasFactory<UserDeviceFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id', 'device_name', 'device_type', 'platform', 'browser',
        'ip_address', 'user_agent', 'session_id', 'sanctum_token_id',
        'last_seen_at', 'revoked_at',
    ];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    protected static function newFactory(): UserDeviceFactory
    {
        return UserDeviceFactory::new();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sanctumToken(): BelongsTo
    {
        return $this->belongsTo(PersonalAccessToken::class, 'sanctum_token_id');
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function scopeActive($query)
    {
        return $query->whereNull('revoked_at');
    }
}
