<?php

namespace Database\Factories;

use App\Modules\Consultations\Models\ConsultationSession;
use App\Modules\Consultations\Models\SessionBillingLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SessionBillingLog> */
class SessionBillingLogFactory extends Factory
{
    protected $model = SessionBillingLog::class;

    public function definition(): array
    {
        return ['consultation_session_id' => ConsultationSession::factory(), 'period_index' => 1, 'period_start' => now(), 'period_end' => now()->addMinute(), 'seconds' => 60, 'rate_paisa_per_minute' => 2000, 'amount_paisa' => 2000, 'status' => 'captured'];
    }
}
