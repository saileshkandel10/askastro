<?php

namespace Database\Factories;

use App\Modules\Consultations\Models\ChatAttachment;
use App\Modules\Consultations\Models\ChatMessage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ChatAttachment> */
class ChatAttachmentFactory extends Factory
{
    protected $model = ChatAttachment::class;

    public function definition(): array
    {
        return ['chat_message_id' => ChatMessage::factory(), 'disk' => 'private', 'path' => 'consultations/'.Str::uuid().'.jpg', 'original_name' => 'photo.jpg', 'mime' => 'image/jpeg', 'size' => 102400];
    }
}
