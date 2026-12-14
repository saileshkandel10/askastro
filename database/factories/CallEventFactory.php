<?php

namespace Database\Factories;

use App\Modules\Consultations\Models\CallEvent;
use App\Modules\Consultations\Models\ConsultationSession;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<CallEvent> */
class CallEventFactory extends Factory
{
    protected $model = CallEvent::class;

    public function definition(): array
    {
        return ['consultation_session_id' => ConsultationSession::factory(), 'source' => 'system', 'event_type' => 'session_started', 'payload' => [], 'idempotency_key' => (string) Str::uuid()];
    }
}
