<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Consultations\Models\ConsultationRequest;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ConsultationRequest> */
class ConsultationRequestFactory extends Factory
{
    protected $model = ConsultationRequest::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'customer_id' => User::factory(),
            'astrologer_profile_id' => AstrologerProfile::factory()->approved(),
            'type' => 'chat',
            'mode' => 'instant',
            'estimated_minutes' => 5,
            'status' => 'requested',
            'expires_at' => now()->addSeconds(120),
        ];
    }

    public function scheduled(): static
    {
        return $this->state(fn () => ['mode' => 'scheduled', 'scheduled_at' => now()->addDay(), 'estimated_minutes' => 30, 'expires_at' => now()->addDay()->addMinutes(15)]);
    }

    public function freeIntro(): static
    {
        return $this->state(fn () => ['mode' => 'free_intro', 'estimated_minutes' => 3]);
    }
}
