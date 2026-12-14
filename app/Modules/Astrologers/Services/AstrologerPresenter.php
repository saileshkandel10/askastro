<?php

namespace App\Modules\Astrologers\Services;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;

/** Shapes astrologer profiles for Inertia + API (single source of truth). */
class AstrologerPresenter
{
    public function __construct(private readonly PricingEngine $pricing) {}

    /** @return array<string, mixed> */
    public function card(AstrologerProfile $profile, ?User $viewer = null, ?int $countryId = null): array
    {
        $locale = app()->getLocale();
        $rates = [];
        foreach (AstrologerProfile::SERVICES as $service) {
            $resolved = $this->pricing->resolve($profile, $service, $countryId);
            $rates[$service] = [
                'rate_paisa' => $resolved['rate_paisa'],
                'currency' => $resolved['currency'],
                'scope' => $resolved['scope'],
            ];
        }

        return [
            'id' => $profile->id,
            'slug' => $profile->slug,
            'display_name' => $profile->display_name,
            'headline' => $profile->headline,
            'bio' => $profile->bio,
            'experience_years' => $profile->experience_years,
            'qualifications' => $profile->qualifications,
            'timezone' => $profile->timezone,
            'country' => $profile->country ? ['id' => $profile->country->id, 'name' => $profile->country->name, 'iso2' => $profile->country->iso2] : null,
            'status' => $profile->status,
            'verified' => $profile->status === 'approved',
            'online_status' => $profile->online_status,
            'last_seen_at' => $profile->last_seen_at?->toIso8601String(),
            'rating_average' => (float) $profile->rating_average,
            'rating_count' => $profile->rating_count,
            'profile_completion' => $profile->profile_completion,
            'avatar_url' => $profile->user?->avatarUrl(),
            'specializations' => $profile->specializations->map(fn ($s) => [
                'slug' => $s->slug, 'name' => $s->localizedName($locale), 'icon' => $s->icon,
            ])->values()->all(),
            'languages' => $profile->languages->map(fn ($l) => [
                'code' => $l->language_code, 'name' => $l->language_name, 'proficiency' => $l->proficiency,
            ])->values()->all(),
            'rates' => $rates,
            'is_favorite' => $viewer ? $profile->favorites()->where('user_id', $viewer->id)->exists() : false,
        ];
    }

    /** Own-profile shape (onboarding/dashboard): includes payout masked. */
    public function own(AstrologerProfile $profile): array
    {
        $profile->loadMissing(['specializations', 'languages', 'pricing', 'documents', 'availability', 'exceptions', 'schedule', 'country']);

        return [
            ...$this->card($profile),
            'is_active' => $profile->is_active,
            'is_visible' => $profile->is_visible,
            'country_id' => $profile->country_id,
            'review_notes' => $profile->review_notes,
            'submitted_at' => $profile->submitted_at?->toIso8601String(),
            'approved_at' => $profile->approved_at?->toIso8601String(),
            'agreement_accepted_at' => $profile->agreement_accepted_at?->toIso8601String(),
            'agreement_version' => $profile->agreement_version,
            'payout' => [
                'method' => $profile->payout_method,
                'account_name' => $profile->payout_account_name,
                'account_number_masked' => $profile->maskedPayoutAccount(),
                'bank_name' => $profile->payout_bank_name,
                'branch' => $profile->payout_branch,
            ],
            'specialization_slugs' => $profile->specializations->pluck('slug')->all(),
            'pricing' => $profile->pricing->map(fn ($p) => [
                'service' => $p->service, 'rate_paisa' => $p->rate_paisa,
                'currency' => $p->currency, 'is_active' => $p->is_active,
            ])->values()->all(),
            'documents' => $profile->documents->map(fn ($d) => [
                'id' => $d->id, 'type' => $d->type, 'original_name' => $d->original_name,
                'verification_status' => $d->verification_status, 'size_bytes' => $d->size_bytes,
                'created_at' => $d->created_at?->toIso8601String(),
            ])->values()->all(),
            'availability' => $profile->availability->map(fn ($a) => [
                'id' => $a->id, 'weekday' => $a->weekday,
                'start_time' => substr((string) $a->start_time, 0, 5),
                'end_time' => substr((string) $a->end_time, 0, 5),
                'timezone' => $a->timezone, 'is_break' => $a->is_break,
            ])->values()->all(),
            'exceptions' => $profile->exceptions->map(fn ($e) => [
                'id' => $e->id, 'date' => $e->date->toDateString(), 'type' => $e->type,
                'start_time' => $e->start_time ? substr((string) $e->start_time, 0, 5) : null,
                'end_time' => $e->end_time ? substr((string) $e->end_time, 0, 5) : null,
                'timezone' => $e->timezone, 'reason' => $e->reason,
            ])->values()->all(),
            'schedule' => $profile->schedule ? [
                'slot_duration_minutes' => $profile->schedule->slot_duration_minutes,
                'buffer_minutes' => $profile->schedule->buffer_minutes,
                'minimum_notice_minutes' => $profile->schedule->minimum_notice_minutes,
                'max_advance_days' => $profile->schedule->max_advance_days,
            ] : null,
        ];
    }
}
