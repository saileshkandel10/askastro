<?php

namespace App\Modules\Puja\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class PujaProvider extends Model
{
    public const STATUSES = ['draft', 'submitted', 'under_review', 'needs_correction', 'approved', 'rejected', 'suspended'];

    protected $fillable = ['user_id', 'status', 'display_name', 'bio', 'skills', 'languages', 'service_areas', 'modes', 'weekly_availability', 'unavailable_dates', 'timezone', 'is_available', 'payout_method', 'payout_details', 'terms_accepted_at', 'terms_version', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_reason', 'suspended_at'];

    protected $hidden = ['payout_details'];

    protected function casts(): array
    {
        return [
            'skills' => 'array', 'languages' => 'array', 'service_areas' => 'array',
            'modes' => 'array', 'weekly_availability' => 'array', 'unavailable_dates' => 'array',
            'is_available' => 'boolean', 'payout_details' => 'encrypted',
            'terms_accepted_at' => 'datetime', 'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime', 'suspended_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function documents()
    {
        return $this->hasMany(PujaProviderDocument::class, 'provider_id');
    }

    public function services()
    {
        return $this->belongsToMany(PujaService::class, 'puja_provider_services', 'provider_id', 'service_id')->withTimestamps();
    }

    public function bookings()
    {
        return $this->hasMany(PujaBooking::class, 'provider_id');
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    /** Masked payout detail for display; raw value never leaves the server. */
    public function maskedPayoutDetails(): ?string
    {
        $value = $this->payout_details;
        if (! $value) {
            return null;
        }
        $tail = mb_substr($value, -4);

        return str_repeat('*', max(0, mb_strlen($value) - 4)).$tail;
    }
}
