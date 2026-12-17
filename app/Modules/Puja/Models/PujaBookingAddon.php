<?php

namespace App\Modules\Puja\Models;

use Illuminate\Database\Eloquent\Model;

class PujaBookingAddon extends Model
{
    protected $fillable = ['booking_id', 'addon_id', 'name_snapshot', 'price_paisa', 'quantity'];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer', 'quantity' => 'integer'];
    }

    public function booking()
    {
        return $this->belongsTo(PujaBooking::class, 'booking_id');
    }
}
