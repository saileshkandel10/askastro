<?php

namespace App\Modules\Astrologers\Models;

use App\Models\User;
use Database\Factories\AstrologerDocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AstrologerDocument extends Model
{
    /** @use HasFactory<AstrologerDocumentFactory> */
    use HasFactory;

    protected $fillable = ['astrologer_profile_id', 'type', 'original_name', 'path', 'mime_type', 'size_bytes', 'verification_status', 'reviewed_by', 'reviewed_at', 'notes'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'reviewed_at' => 'datetime'];
    }

    protected static function newFactory(): AstrologerDocumentFactory
    {
        return AstrologerDocumentFactory::new();
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class, 'astrologer_profile_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
