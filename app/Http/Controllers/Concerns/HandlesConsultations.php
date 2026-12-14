<?php

namespace App\Http\Controllers\Concerns;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Consultations\Models\ConsultationSession;
use App\Modules\Consultations\Services\ConsultationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Shared request handling for web + API consultation controllers so both
 * surfaces validate and create identically (API parity rule).
 */
trait HandlesConsultations
{
    protected function findSession(string $uuid): ConsultationSession
    {
        return ConsultationSession::query()
            ->with(['request', 'customer', 'astrologerProfile.user', 'participants', 'summary.invoice', 'review', 'disputes'])
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    /**
     * Validate + create a consultation from the shared payload:
     * {astrologer_slug|astrologer_profile_id, type, mode,
     *  scheduled_at?, estimated_minutes?, message?}
     */
    protected function createConsultation(Request $request, ConsultationService $consultations): ConsultationSession
    {
        $data = $request->validate([
            'astrologer_slug' => ['nullable', 'string', 'max:191'],
            'astrologer_profile_id' => ['nullable', 'integer'],
            'type' => ['required', 'string', 'in:chat,audio,video'],
            'mode' => ['nullable', 'string', 'in:instant,scheduled,free_intro'],
            'scheduled_at' => ['nullable', 'date'],
            'estimated_minutes' => ['nullable', 'integer', 'min:1', 'max:480'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        $profile = null;
        if (! empty($data['astrologer_slug'])) {
            $profile = AstrologerProfile::query()->where('slug', $data['astrologer_slug'])->first();
        } elseif (! empty($data['astrologer_profile_id'])) {
            $profile = AstrologerProfile::query()->find($data['astrologer_profile_id']);
        }
        if ($profile === null) {
            throw ValidationException::withMessages([
                'astrologer_slug' => __('app.consultation.astrologer_not_available'),
            ]);
        }

        /** @var User $customer */
        $customer = $request->user();
        $mode = $data['mode'] ?? 'instant';

        return match ($mode) {
            'scheduled' => $consultations->createScheduled(
                $customer,
                $profile,
                $data['type'],
                $this->scheduledAt($data['scheduled_at'] ?? null),
                $data['estimated_minutes'] ?? null,
                $data['message'] ?? null,
            ),
            'free_intro' => $consultations->createFreeIntro(
                $customer, $profile, $data['type'], $data['message'] ?? null,
            ),
            default => $consultations->createInstant(
                $customer, $profile, $data['type'], $data['message'] ?? null,
            ),
        };
    }

    private function scheduledAt(?string $value): CarbonImmutable
    {
        if ($value === null || $value === '') {
            throw ValidationException::withMessages([
                'scheduled_at' => __('app.consultation.scheduled_at_required'),
            ]);
        }

        return CarbonImmutable::parse($value)->setTimezone('UTC');
    }
}
