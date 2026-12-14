<?php

namespace App\Modules\Ai\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiUsageLog extends Model
{
    protected $fillable = [
        'user_id', 'conversation_id', 'provider', 'model',
        'prompt_tokens', 'completion_tokens', 'total_tokens', 'tokens_estimated',
        'estimated_cost_paisa', 'charged_paisa', 'source', 'latency_ms',
        'status', 'error',
    ];

    protected function casts(): array
    {
        return ['tokens_estimated' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'conversation_id');
    }
}
