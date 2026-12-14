<?php

namespace Database\Factories;

use App\Modules\Consultations\Models\ConsultationReview;
use App\Modules\Consultations\Models\ConsultationSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ConsultationReview> */
class ConsultationReviewFactory extends Factory
{
    protected $model = ConsultationReview::class;

    public function definition(): array
    {
        return ['consultation_session_id' => ConsultationSession::factory(), 'customer_id' => fn (array $a) => ConsultationSession::find($a['consultation_session_id'])->customer_id, 'astrologer_profile_id' => fn (array $a) => ConsultationSession::find($a['consultation_session_id'])->astrologer_profile_id, 'rating' => 5, 'body' => fake()->sentence(), 'status' => 'published'];
    }
}
