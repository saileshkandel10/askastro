<?php

namespace Database\Factories;

use App\Modules\Consultations\Models\ConsultationSession;
use App\Modules\Consultations\Models\SessionSummary;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SessionSummary> */
class SessionSummaryFactory extends Factory
{
    protected $model = SessionSummary::class;

    public function definition(): array
    {
        return ['consultation_session_id' => ConsultationSession::factory(), 'duration_seconds' => 600, 'gross_paisa' => 16000, 'commission_paisa' => 3200, 'net_paisa' => 12800];
    }
}
