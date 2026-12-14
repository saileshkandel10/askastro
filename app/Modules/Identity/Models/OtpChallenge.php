<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use Database\Factories\OtpChallengeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Hash;

class OtpChallenge extends Model
{
    /** @use HasFactory<OtpChallengeFactory> */
    use HasFactory;

    public const PURPOSES = ['login', 'phone_verification', 'password_reset', 'registration'];

    protected $fillable = [
        'user_id', 'phone', 'purpose', 'code_hash', 'attempts', 'max_attempts',
        'expires_at', 'verified_at', 'ip_address',
    ];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    protected static function newFactory(): OtpChallengeFactory
    {
        return OtpChallengeFactory::new();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at === null || $this->expires_at->isPast();
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public function attemptsExhausted(): bool
    {
        return $this->attempts >= $this->max_attempts;
    }

    /** Constant-shape check only; attempt counting/locking is the caller's job. */
    public function matchesCode(string $code): bool
    {
        return ! $this->isExpired() && ! $this->isVerified()
            && ! $this->attemptsExhausted()
            && Hash::check($code, $this->code_hash);
    }
}
