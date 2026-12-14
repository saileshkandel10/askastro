<?php

namespace App\Modules\Astrologers\Models;

use App\Models\User;
use Database\Factories\AstrologerStatusLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AstrologerStatusLog extends Model
{
    /** @use HasFactory<AstrologerStatusLogFactory> */
    use HasFactory;

    protected $fillable = ['astrologer_profile_id', 'from_status', 'to_status', 'actor_id', 'reason'];

    protected function casts(): array
    {
        return [];
    }

    protected static function newFactory(): AstrologerStatusLogFactory
    {
        return AstrologerStatusLogFactory::new();
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class, 'astrologer_profile_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
