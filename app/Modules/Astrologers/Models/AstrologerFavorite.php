<?php

namespace App\Modules\Astrologers\Models;

use App\Models\User;
use Database\Factories\AstrologerFavoriteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AstrologerFavorite extends Model
{
    /** @use HasFactory<AstrologerFavoriteFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'astrologer_profile_id'];

    protected function casts(): array
    {
        return [];
    }

    protected static function newFactory(): AstrologerFavoriteFactory
    {
        return AstrologerFavoriteFactory::new();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class, 'astrologer_profile_id');
    }
}
