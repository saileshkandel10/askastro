<?php

namespace Database\Factories;

use App\Modules\Consultations\Models\ConsultationDispute;
use App\Modules\Consultations\Models\ConsultationSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ConsultationDispute> */
class ConsultationDisputeFactory extends Factory
{
    protected $model = ConsultationDispute::class;

    public function definition(): array
    {
        return ['consultation_session_id' => ConsultationSession::factory(), 'raised_by' => fn (array $a) => ConsultationSession::find($a['consultation_session_id'])->customer_id, 'reason' => 'poor_quality', 'details' => fake()->sentence(), 'status' => 'open'];
    }
}
