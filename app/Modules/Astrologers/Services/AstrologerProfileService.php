<?php

namespace App\Modules\Astrologers\Services;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Astrologers\Models\AstrologerStatusLog;
use App\Modules\Astrologers\Models\Specialization;
use App\Modules\Astrologers\Notifications\AstrologerApplicationNotification;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\UserConsent;
use App\Modules\Identity\Services\RoleService;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Astrologer application lifecycle: draft → pending → approved /
 * rejected / corrections_requested; approved ⇄ suspended.
 * Every transition is status-logged, audit-logged and notified.
 * The `astrologer` role is granted on approval only.
 */
class AstrologerProfileService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RoleService $roles,
        private readonly SettingsService $settings,
    ) {}

    public function draftFor(User $user): AstrologerProfile
    {
        $profile = AstrologerProfile::query()->firstOrNew(['user_id' => $user->id]);
        if (! $profile->exists) {
            $profile->fill([
                'slug' => $this->uniqueSlug($user->name),
                'display_name' => $user->name,
                'timezone' => (string) $this->settings->get('platform.timezone', 'Asia/Kathmandu'),
                'status' => 'draft',
            ])->save();
            $profile->schedule()->firstOrCreate([]);
            $this->logStatus($profile, null, 'draft', $user, null);
        }

        return $profile;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'astrologer';
        $slug = $base;
        $i = 1;
        while (AstrologerProfile::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$i);
        }

        return $slug;
    }

    /** Server-computed completion percentage across onboarding sections. */
    public function completionPercent(AstrologerProfile $profile): int
    {
        $profile->loadMissing(['specializations', 'languages', 'documents', 'pricing']);
        $checks = [
            filled($profile->display_name),
            filled($profile->headline),
            filled($profile->bio),
            $profile->experience_years > 0,
            filled($profile->qualifications),
            $profile->specializations->isNotEmpty(),
            $profile->languages->isNotEmpty(),
            $profile->documents->contains('type', 'certificate'),
            $profile->documents->contains('type', 'identity'),
            filled($profile->payout_method) && filled($profile->payout_account_number),
            $profile->pricing->isNotEmpty(),
            $profile->agreement_accepted_at !== null,
        ];

        return (int) round(collect($checks)->filter()->count() / count($checks) * 100);
    }

    public function refreshCompletion(AstrologerProfile $profile): AstrologerProfile
    {
        $profile->forceFill(['profile_completion' => $this->completionPercent($profile)])->save();

        return $profile;
    }

    /** Record platform-agreement acceptance (consent row + profile stamp). */
    public function acceptAgreement(AstrologerProfile $profile, ?string $ip = null, ?string $ua = null): void
    {
        $version = (string) $this->settings->get('astrologer.agreement_version', '1.0');
        $profile->forceFill([
            'agreement_accepted_at' => now(),
            'agreement_version' => $version,
        ])->save();
        UserConsent::create([
            'user_id' => $profile->user_id,
            'consent_type' => 'astrologer_agreement',
            'version' => $version,
            'granted' => true,
            'ip_address' => $ip,
            'user_agent' => $ua,
            'granted_at' => now(),
        ]);
    }

    public function agreementText(?string $locale = null): string
    {
        $override = trim((string) $this->settings->get('astrologer.agreement_text', ''));

        return $override !== '' ? $override : trans('app.astrologer.agreement_body', [], $locale);
    }

    /** Validate + submit (or resubmit after corrections). */
    public function submit(AstrologerProfile $profile, User $actor): AstrologerProfile
    {
        if (! in_array($profile->status, ['draft', 'corrections_requested', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => __('app.astrologer.cannot_submit')]);
        }
        $profile->loadMissing(['specializations', 'languages', 'documents', 'pricing']);
        $errors = [];
        if (! filled($profile->display_name)) {
            $errors['display_name'] = __('app.astrologer.required_display_name');
        }
        if (! filled($profile->headline)) {
            $errors['headline'] = __('app.astrologer.required_headline');
        }
        if (! filled($profile->bio)) {
            $errors['bio'] = __('app.astrologer.required_bio');
        }
        if ($profile->specializations->isEmpty()) {
            $errors['specializations'] = __('app.astrologer.required_specialization');
        }
        if ($profile->languages->isEmpty()) {
            $errors['languages'] = __('app.astrologer.required_language');
        }
        if (! $profile->documents->contains('type', 'identity')) {
            $errors['documents'] = __('app.astrologer.required_identity_document');
        }
        if (! filled($profile->payout_method) || ! filled($profile->payout_account_number)) {
            $errors['payout'] = __('app.astrologer.required_payout');
        }
        if ($profile->agreement_accepted_at === null) {
            $errors['agreement'] = __('app.astrologer.required_agreement');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $this->transition($profile, 'pending', $actor, null, [
            'submitted_at' => now(),
            'review_notes' => null,
        ], 'submitted');
    }

    public function approve(AstrologerProfile $profile, User $actor): AstrologerProfile
    {
        $this->assertStatus($profile, ['pending']);
        $profile = $this->transition($profile, 'approved', $actor, null, [
            'is_active' => true, 'approved_at' => now(), 'review_notes' => null,
        ], 'approved');
        // Role granted on approval only.
        $this->roles->assign($profile->user, 'astrologer', $actor);
        $profile->documents()->update([
            'verification_status' => 'verified',
            'reviewed_by' => $actor->id, 'reviewed_at' => now(),
        ]);

        return $profile;
    }

    public function reject(AstrologerProfile $profile, User $actor, string $reason): AstrologerProfile
    {
        $this->assertStatus($profile, ['pending']);

        return $this->transition($profile, 'rejected', $actor, $reason, [
            'is_active' => false, 'review_notes' => $reason, 'online_status' => 'offline',
        ], 'rejected');
    }

    public function requestCorrections(AstrologerProfile $profile, User $actor, string $notes): AstrologerProfile
    {
        $this->assertStatus($profile, ['pending']);

        return $this->transition($profile, 'corrections_requested', $actor, $notes, [
            'review_notes' => $notes,
        ], 'corrections_requested');
    }

    public function suspend(AstrologerProfile $profile, User $actor, string $reason): AstrologerProfile
    {
        $this->assertStatus($profile, ['approved']);

        return $this->transition($profile, 'suspended', $actor, $reason, [
            'is_active' => false, 'review_notes' => $reason, 'online_status' => 'offline',
        ], 'suspended');
    }

    public function reactivate(AstrologerProfile $profile, User $actor): AstrologerProfile
    {
        $this->assertStatus($profile, ['suspended']);

        return $this->transition($profile, 'approved', $actor, null, [
            'is_active' => true, 'review_notes' => null,
        ], 'reactivated');
    }

    public function setOnlineStatus(AstrologerProfile $profile, string $status): AstrologerProfile
    {
        if (! in_array($status, ['online', 'busy', 'offline'], true)) {
            throw ValidationException::withMessages(['online_status' => __('app.astrologer.invalid_online_status')]);
        }
        $profile->forceFill(['online_status' => $status, 'last_seen_at' => now()])->save();
        // Presence is reflected publicly from the DB; a Reverb broadcast
        // can layer on top of this persisted truth in Phase 4.

        return $profile;
    }

    private function assertStatus(AstrologerProfile $profile, array $allowed): void
    {
        if (! in_array($profile->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => __('app.astrologer.invalid_transition')]);
        }
    }

    private function transition(AstrologerProfile $profile, string $to, User $actor, ?string $reason, array $extra, string $event): AstrologerProfile
    {
        return DB::transaction(function () use ($profile, $to, $actor, $reason, $extra, $event) {
            $from = $profile->status;
            $profile->forceFill([...$extra, 'status' => $to])->save();
            $this->refreshCompletion($profile);
            $this->logStatus($profile, $from, $to, $actor, $reason);
            $this->audit->log('astrologer.'.$event, $profile,
                ['old' => ['status' => $from], 'new' => ['status' => $to]],
                ['reason' => $reason], $actor);
            $profile->user->notify(new AstrologerApplicationNotification($event, $reason));

            return $profile->refresh();
        });
    }

    /**
     * Apply onboarding/dashboard profile input (already validated).
     * Payout account number is only overwritten when a non-empty value
     * is supplied, so masked round-trips never erase it.
     */
    public function updateProfile(AstrologerProfile $profile, array $data, ?string $ip = null, ?string $ua = null): AstrologerProfile
    {
        return DB::transaction(function () use ($profile, $data, $ip, $ua) {
            $fields = array_intersect_key($data, array_flip([
                'display_name', 'headline', 'bio', 'experience_years', 'qualifications',
                'timezone', 'country_id', 'is_visible',
                'payout_method', 'payout_account_name', 'payout_bank_name', 'payout_branch',
            ]));
            if (! empty($data['payout_account_number'])) {
                $fields['payout_account_number'] = $data['payout_account_number'];
            }
            if ($fields !== []) {
                $profile->fill($fields)->save();
            }
            if (array_key_exists('specializations', $data)) {
                $ids = Specialization::query()->whereIn('slug', $data['specializations'] ?? [])->pluck('id');
                $profile->specializations()->sync($ids);
            }
            if (array_key_exists('languages', $data)) {
                $profile->languages()->delete();
                foreach ($data['languages'] ?? [] as $lang) {
                    $profile->languages()->create([
                        'language_code' => $lang['code'],
                        'language_name' => $lang['name'],
                        'proficiency' => $lang['proficiency'] ?? 'fluent',
                    ]);
                }
            }
            if (array_key_exists('pricing', $data)) {
                $engine = app(PricingEngine::class);
                foreach ($data['pricing'] ?? [] as $row) {
                    if (! in_array($row['service'] ?? null, AstrologerProfile::SERVICES, true)) {
                        continue;
                    }
                    $rate = (int) ($row['rate_paisa'] ?? 0);
                    if ($rate > 0) {
                        $engine->assertRateWithinBounds($rate);
                        $profile->pricing()->updateOrCreate(
                            ['service' => $row['service'], 'currency' => $row['currency'] ?? 'NPR'],
                            ['rate_paisa' => $rate, 'is_active' => $row['is_active'] ?? true],
                        );
                    }
                }
            }
            if (! empty($data['accept_agreement'])) {
                $this->acceptAgreement($profile, $ip, $ua);
            }
            $this->refreshCompletion($profile);

            return $profile->refresh();
        });
    }

    /** Validation rules shared by web + API profile updates. */
    public static function profileRules(): array
    {
        return [
            'display_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'headline' => ['sometimes', 'nullable', 'string', 'max:255'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'experience_years' => ['sometimes', 'integer', 'min:0', 'max:80'],
            'qualifications' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'timezone' => ['sometimes', 'timezone'],
            'country_id' => ['sometimes', 'nullable', 'exists:countries,id'],
            'is_visible' => ['sometimes', 'boolean'],
            'specializations' => ['sometimes', 'array'],
            'specializations.*' => ['string', 'exists:specializations,slug'],
            'languages' => ['sometimes', 'array', 'max:10'],
            'languages.*.code' => ['required_with:languages', 'string', 'max:16'],
            'languages.*.name' => ['required_with:languages', 'string', 'max:100'],
            'languages.*.proficiency' => ['sometimes', 'in:basic,conversational,fluent,native'],
            'pricing' => ['sometimes', 'array'],
            'pricing.*.service' => ['required_with:pricing', 'in:chat,audio,video'],
            'pricing.*.rate_paisa' => ['required_with:pricing', 'integer', 'min:0'],
            'pricing.*.currency' => ['sometimes', 'string', 'size:3'],
            'pricing.*.is_active' => ['sometimes', 'boolean'],
            'payout_method' => ['sometimes', 'nullable', 'in:bank,wallet'],
            'payout_account_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'payout_account_number' => ['sometimes', 'nullable', 'string', 'max:64'],
            'payout_bank_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'payout_branch' => ['sometimes', 'nullable', 'string', 'max:255'],
            'accept_agreement' => ['sometimes', 'boolean'],
        ];
    }

    public function logStatus(AstrologerProfile $profile, ?string $from, string $to, ?User $actor, ?string $reason): AstrologerStatusLog
    {
        return AstrologerStatusLog::create([
            'astrologer_profile_id' => $profile->id,
            'from_status' => $from, 'to_status' => $to,
            'actor_id' => $actor?->id, 'reason' => $reason,
        ]);
    }
}
