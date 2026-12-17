<?php

namespace App\Modules\Puja\Models;

use Illuminate\Database\Eloquent\Model;

class PujaProviderDocument extends Model
{
    protected $fillable = ['provider_id', 'type', 'disk', 'path', 'original_name', 'mime', 'size_bytes', 'status'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }

    public function provider()
    {
        return $this->belongsTo(PujaProvider::class, 'provider_id');
    }
}
