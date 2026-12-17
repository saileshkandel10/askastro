<?php

namespace App\Modules\Puja\Models;

use Illuminate\Database\Eloquent\Model;

class PujaCompletionEvidence extends Model
{
    protected $fillable = ['booking_id', 'provider_id', 'type', 'disk', 'path', 'url', 'note'];

    protected function casts(): array
    {
        return [];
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
