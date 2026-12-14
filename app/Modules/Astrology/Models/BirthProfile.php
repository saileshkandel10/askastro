<?php

namespace App\Modules\Astrology\Models;

use App\Models\User;
use App\Modules\Astrology\Support\BirthInput;
use App\Modules\Platform\Models\Country;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BirthProfile extends Model
{
    protected $fillable = [
        'user_id', 'name', 'gender', 'birth_date', 'birth_time', 'time_unknown',
        'time_accuracy', 'birth_place', 'country_id', 'country_code',
        'latitude', 'longitude', 'timezone', 'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date:Y-m-d',
            'time_unknown' => 'boolean',
            'is_primary' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function toBirthInput(): BirthInput
    {
        return BirthInput::fromArray([
            'name' => $this->name,
            'gender' => $this->gender,
            'birth_date' => $this->birth_date->format('Y-m-d'),
            'birth_time' => $this->birth_time ? substr((string) $this->birth_time, 0, 5) : null,
            'time_unknown' => $this->time_unknown,
            'time_accuracy' => $this->time_accuracy,
            'birth_place' => $this->birth_place,
            'country_code' => $this->country_code,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'timezone' => $this->timezone,
        ]);
    }

    /** @return array<string, mixed> */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'gender' => $this->gender,
            'birth_date' => $this->birth_date->format('Y-m-d'),
            'birth_time' => $this->birth_time ? substr((string) $this->birth_time, 0, 5) : null,
            'time_unknown' => (bool) $this->time_unknown,
            'time_accuracy' => $this->time_accuracy,
            'birth_place' => $this->birth_place,
            'country_id' => $this->country_id,
            'country_code' => $this->country_code,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'timezone' => $this->timezone,
            'is_primary' => (bool) $this->is_primary,
        ];
    }
}
