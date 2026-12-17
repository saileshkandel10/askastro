<?php

namespace App\Modules\Ai\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiMessage extends Model
{
    protected $fillable = [
        'uuid', 'conversation_id', 'role', 'content', 'topic', 'feedback',
        'prompt_tokens', 'completion_tokens', 'total_tokens', 'tokens_estimated',
        'charged_paisa', 'charge_source', 'provider', 'model', 'status',
        'safeguard_flags', 'client_uuid', 'subscription_id', 'membership_id', 'journal_entry_id',
    ];

    protected function casts(): array
    {
        return [
            'tokens_estimated' => 'boolean',
            'safeguard_flags' => 'array',
            'charged_paisa' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AiMessage $message) {
            $message->uuid ??= (string) Str::uuid();
        });
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'conversation_id');
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(AiSubscription::class, 'subscription_id');
    }

    /** @return array<string, mixed> */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'conversation_id' => $this->conversation_id,
            'role' => $this->role,
            'content' => $this->content,
            'topic' => $this->topic,
            'feedback' => $this->feedback,
            'total_tokens' => $this->total_tokens,
            'charged_paisa' => (int) $this->charged_paisa,
            'charge_source' => $this->charge_source,
            'provider' => $this->provider,
            'model' => $this->model,
            'status' => $this->status,
            'safeguard_flags' => $this->safeguard_flags ?? [],
            'client_uuid' => $this->client_uuid,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
