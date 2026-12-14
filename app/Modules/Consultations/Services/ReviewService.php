<?php

namespace App\Modules\Consultations\Services;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerReview;
use App\Modules\Consultations\Exceptions\ConsultationStateException;
use App\Modules\Consultations\Models\ConsultationReview;
use App\Modules\Consultations\Models\ConsultationSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Post-consultation review: one per completed session, written to both
 * consultation_reviews (Phase 4 record) and astrologer_reviews (Phase 2
 * public review, whose model hook refreshes the profile rating
 * aggregate). consultation_id on the Phase 2 row is the session id.
 */
class ReviewService
{
    public function submit(User $customer, ConsultationSession $session, int $rating, ?string $body = null): ConsultationReview
    {
        if ($session->customer_id !== $customer->id) {
            throw ValidationException::withMessages([
                'session' => __('app.consultation.not_participant'),
            ]);
        }
        if ($session->state !== ConsultationSession::COMPLETED) {
            throw new ConsultationStateException(
                $session->state, null, __('app.consultation.review_not_allowed'),
            );
        }
        if ($rating < 1 || $rating > 5) {
            throw ValidationException::withMessages([
                'rating' => __('app.consultation.review_rating_invalid'),
            ]);
        }
        if ($session->review()->exists()) {
            throw ValidationException::withMessages([
                'review' => __('app.consultation.review_already_submitted'),
            ]);
        }

        return DB::transaction(function () use ($customer, $session, $rating, $body) {
            $review = ConsultationReview::create([
                'consultation_session_id' => $session->id,
                'customer_id' => $customer->id,
                'astrologer_profile_id' => $session->astrologer_profile_id,
                'rating' => $rating,
                'body' => $body !== null && trim($body) !== '' ? trim($body) : null,
                'status' => 'published',
            ]);

            AstrologerReview::query()->updateOrCreate(
                ['customer_id' => $customer->id, 'consultation_id' => $session->id],
                [
                    'astrologer_profile_id' => $session->astrologer_profile_id,
                    'rating' => $rating,
                    'body' => $review->body,
                    'status' => 'published',
                ],
            );

            return $review;
        });
    }
}
