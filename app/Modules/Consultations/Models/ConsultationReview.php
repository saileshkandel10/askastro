<?php

namespace App\Modules\Consultations\Models;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use Database\Factories\ConsultationReviewFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultationReview extends Model
{
    /** @use HasFactory<ConsultationReviewFactory> */
    use HasFactory;

    protected $fillable = ['consultation_session_id', 'customer_id', 'astrologer_profile_id', 'rating', 'body', 'status'];

    protected function casts(): array
    {
        return ['rating' => 'integer'];
    }

    protected static function newFactory(): ConsultationReviewFactory
    {
        return ConsultationReviewFactory::new();
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ConsultationSession::class, 'consultation_session_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function astrologerProfile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class);
    }
}
