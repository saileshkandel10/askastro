<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Consultations\Models\ConsultationParticipant;
use App\Modules\Consultations\Models\ConsultationSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ConsultationParticipant> */
class ConsultationParticipantFactory extends Factory
{
    protected $model = ConsultationParticipant::class;

    public function definition(): array
    {
        return ['consultation_session_id' => ConsultationSession::factory(), 'user_id' => User::factory(), 'role' => 'customer', 'connection_status' => 'invited'];
    }
}
