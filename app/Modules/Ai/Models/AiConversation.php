<?php

namespace App\Modules\Ai\Models;

use App\Models\User;
use App\Modules\Astrology\Models\BirthProfile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class AiConversation extends Model
{
    protected $fillable = [
        'uuid', 'user_id', 'birth_profile_id', 'second_birth_profile_id',
        'topic', 'language', 'title',
    ];

    protected static function booted(): void
    {
        static::creating(function (AiConversation $conversation) {
            $conversation->uuid ??= (string) Str::uuid();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function birthProfile(): BelongsTo
    {
        return $this->belongsTo(BirthProfile::class);
    }

    public function secondBirthProfile(): BelongsTo
    {
        return $this->belongsTo(BirthProfile::class, 'second_birth_profile_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class, 'conversation_id')->orderBy('id');
    }

    /** @return array<string, mixed> */
    public function toPublicArray(bool $withMessages = false): array
    {
        $data = [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'birth_profile_id' => $this->birth_profile_id,
            'second_birth_profile_id' => $this->second_birth_profile_id,
            'topic' => $this->topic,
            'language' => $this->language,
            'title' => $this->title,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
        if ($withMessages) {
            $data['messages'] = $this->messages
                ->map(fn (AiMessage $m) => $m->toPublicArray())->all();
        }

        return $data;
    }
}
