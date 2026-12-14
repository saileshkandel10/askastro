<?php

namespace App\Modules\Astrologers\Models;

use Database\Factories\AstrologerLanguageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AstrologerLanguage extends Model
{
    /** @use HasFactory<AstrologerLanguageFactory> */
    use HasFactory;

    protected $fillable = ['astrologer_profile_id', 'language_code', 'language_name', 'proficiency'];

    protected function casts(): array
    {
        return [];
    }

    protected static function newFactory(): AstrologerLanguageFactory
    {
        return AstrologerLanguageFactory::new();
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class, 'astrologer_profile_id');
    }
}
