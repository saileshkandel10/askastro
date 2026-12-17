<?php

namespace App\Modules\Puja\Models;

use Illuminate\Database\Eloquent\Model;

class PujaBookingEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['booking_id', 'actor_id', 'from_status', 'to_status', 'note', 'metadata', 'created_at'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'created_at' => 'datetime'];
    }

    public function booking()
    {
        return $this->belongsTo(PujaBooking::class, 'booking_id');
    }
}
