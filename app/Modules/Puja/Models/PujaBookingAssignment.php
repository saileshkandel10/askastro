<?php

namespace App\Modules\Puja\Models;

use Illuminate\Database\Eloquent\Model;

class PujaBookingAssignment extends Model
{
    protected $fillable = ['booking_id', 'provider_id', 'assigned_by', 'reason', 'assigned_at', 'unassigned_at'];

    protected function casts(): array
    {
        return ['assigned_at' => 'datetime', 'unassigned_at' => 'datetime'];
    }

    public function booking()
    {
        return $this->belongsTo(PujaBooking::class, 'booking_id');
    }

    public function provider()
    {
        return $this->belongsTo(PujaProvider::class, 'provider_id');
    }
}
