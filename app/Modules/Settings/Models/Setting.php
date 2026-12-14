<?php

namespace App\Modules\Settings\Models;

use Database\Factories\SettingFactory;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use HasFactory;

    public const TYPES = ['string', 'text', 'boolean', 'integer', 'decimal', 'json', 'image', 'file'];

    protected $fillable = [
        'key', 'value', 'type', 'group', 'setting_group_id', 'description',
        'label', 'is_public', 'is_encrypted', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'array',
            'is_public' => 'boolean',
            'is_encrypted' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected static function newFactory(): SettingFactory
    {
        return SettingFactory::new();
    }

    public function settingGroup(): BelongsTo
    {
        return $this->belongsTo(SettingGroup::class);
    }

    /**
     * Settings store a JSON envelope {"v": mixed} so scalars, arrays and
     * null round-trip with their original type on MySQL and SQLite alike.
     * For encrypted settings the envelope holds a Crypt-encrypted JSON
     * string of the value; this method returns the decrypted value.
     */
    public function decodedValue(): mixed
    {
        $value = is_array($this->value) && array_key_exists('v', $this->value)
            ? $this->value['v']
            : $this->value;

        if (! $this->is_encrypted) {
            return $value;
        }

        if (! is_string($value) || $value === '') {
            return $value === '' ? '' : null;
        }

        try {
            $plain = Crypt::decryptString($value);
        } catch (DecryptException) {
            // Never fall back to exposing the stored payload.
            Log::warning('Encrypted setting could not be decrypted.', ['key' => $this->key]);

            return null;
        }

        $decoded = json_decode($plain, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $plain;
    }

    /** Raw stored envelope value (ciphertext for encrypted settings). */
    public function rawValue(): mixed
    {
        return is_array($this->value) && array_key_exists('v', $this->value)
            ? $this->value['v']
            : $this->value;
    }

    public static function encodeValue(mixed $value, bool $encrypted = false): array
    {
        if ($encrypted) {
            $value = Crypt::encryptString(json_encode($value));
        }

        return ['v' => $value];
    }
}
