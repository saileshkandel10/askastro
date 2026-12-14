<?php

namespace Database\Factories;

use App\Modules\Consultations\Models\ConsultationRequest;
use App\Modules\Consultations\Models\ConsultationSession;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ConsultationSession> */
class ConsultationSessionFactory extends Factory
{
    protected $model = ConsultationSession::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'consultation_request_id' => ConsultationRequest::factory(),
            'customer_id' => fn (array $a) => ConsultationRequest::find($a['consultation_request_id'])->customer_id,
            'astrologer_profile_id' => fn (array $a) => ConsultationRequest::find($a['consultation_request_id'])->astrologer_profile_id,
            'channel_name' => 'consultation-'.Str::uuid(),
            'state' => ConsultationSession::REQUESTED,
            'currency' => 'NPR',
            'rate_paisa_per_minute' => 2000,
        ];
    }

    public function active(): static
    {
        return $this->state(fn () => ['state' => ConsultationSession::ACTIVE, 'accepted_at' => now(), 'connecting_at' => now(), 'active_started_at' => now(), 'last_heartbeat_at' => now()]);
    }

    public function completed(): static
    {
        return $this->state(fn () => ['state' => ConsultationSession::COMPLETED, 'accepted_at' => now()->subMinutes(10), 'active_started_at' => now()->subMinutes(9), 'ended_at' => now(), 'billed_seconds' => 480, 'gross_paisa' => 16000, 'commission_paisa' => 3200, 'net_paisa' => 12800]);
    }
}
