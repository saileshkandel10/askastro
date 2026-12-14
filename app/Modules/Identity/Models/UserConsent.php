<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use Database\Factories\UserConsentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserConsent extends Model
{
    /** @use HasFactory<UserConsentFactory> */
    use HasFactory;

    public const TYPES = ['terms', 'privacy', 'marketing', 'cookies', 'data_processing'];

    protected $fillable = [
        'user_id', 'consent_type', 'version', 'granted',
        'ip_address', 'user_agent', 'granted_at', 'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'granted' => 'boolean',
            'granted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    protected static function newFactory(): UserConsentFactory
    {
        return UserConsentFactory::new();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
