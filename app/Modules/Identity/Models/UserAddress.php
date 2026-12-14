<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use App\Modules\Identity\Enums\AddressType;
use App\Modules\Platform\Models\Country;
use Database\Factories\UserAddressFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAddress extends Model
{
    /** @use HasFactory<UserAddressFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id', 'type', 'label', 'recipient_name', 'phone', 'line1', 'line2',
        'city', 'district', 'postal_code', 'country_id', 'is_default',
    ];

    protected function casts(): array
    {
        return ['type' => AddressType::class, 'is_default' => 'boolean'];
    }

    protected static function newFactory(): UserAddressFactory
    {
        return UserAddressFactory::new();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** Alias for district (state/province wording varies by country). */
    public function getStateAttribute(): ?string
    {
        return $this->district;
    }
}
