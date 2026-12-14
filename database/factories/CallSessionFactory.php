<?php

namespace Database\Factories;

use App\Modules\Consultations\Models\CallSession;
use App\Modules\Consultations\Models\ConsultationSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CallSession> */
class CallSessionFactory extends Factory
{
    protected $model = CallSession::class;

    public function definition(): array
    {
        return ['consultation_session_id' => ConsultationSession::factory(), 'provider' => 'agora', 'channel_name' => fn (array $a) => ConsultationSession::find($a['consultation_session_id'])->channel_name, 'status' => 'pending'];
    }
}
