<?php

namespace Database\Factories;

use App\Modules\Consultations\Models\ChatMessage;
use App\Modules\Consultations\Models\ConsultationSession;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ChatMessage> */
class ChatMessageFactory extends Factory
{
    protected $model = ChatMessage::class;

    public function definition(): array
    {
        return ['uuid' => (string) Str::uuid(), 'consultation_session_id' => ConsultationSession::factory(), 'sender_id' => fn (array $a) => ConsultationSession::find($a['consultation_session_id'])->customer_id, 'body' => fake()->sentence(), 'type' => 'text', 'client_uuid' => (string) Str::uuid()];
    }
}
