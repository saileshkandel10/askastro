<?php

namespace App\Modules\Consultations\Models;

use Database\Factories\ChatAttachmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatAttachment extends Model
{
    /** @use HasFactory<ChatAttachmentFactory> */
    use HasFactory;

    protected $fillable = ['chat_message_id', 'disk', 'path', 'original_name', 'mime', 'size'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    protected static function newFactory(): ChatAttachmentFactory
    {
        return ChatAttachmentFactory::new();
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'chat_message_id');
    }
}
