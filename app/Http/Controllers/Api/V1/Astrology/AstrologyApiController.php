<?php

namespace App\Http\Controllers\Api\V1\Astrology;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Astrology\Exceptions\AstrologyProviderException;
use App\Modules\Astrology\Models\AstrologyReport;
use App\Modules\Astrology\Models\BirthProfile;
use App\Modules\Astrology\Models\HoroscopeContent;
use App\Modules\Astrology\Services\AstrologyService;
use App\Modules\Astrology\Services\ReportPdfService;
use App\Modules\Astrology\Support\BirthProfileRules;
use App\Modules\Astrology\Support\Vedic;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;

/**
 * API v1 parity for Phase 5: birth profiles, kundli, matchmaking,
 * panchang, muhurat, editorial horoscope, PDF download.
 */
class AstrologyApiController extends ApiController
{
    public function __construct(
        private readonly AstrologyService $astrology,
        private readonly ReportPdfService $pdf,
    ) {}

    // ---- Birth profiles (own only) ----

    public function birthProfiles(Request $request): JsonResponse
    {
        return $this->success(
            $request->user()->birthProfiles()->orderByDesc('is_primary')->latest()->get()
                ->map(fn (BirthProfile $p) => $p->toPublicArray())->all()
        );
    }

    public function storeBirthProfile(Request $request): JsonResponse
    {
        $data = BirthProfileRules::normalize($request->validate(BirthProfileRules::rules()));
        $profile = $request->user()->birthProfiles()->create($data);
        $this->syncPrimary($request, $profile);

        return $this->success($profile->toPublicArray(), null, 201);
    }

    public function updateBirthProfile(Request $request, BirthProfile $birthProfile): JsonResponse
    {
        abort_unless($birthProfile->user_id === $request->user()->id, 403);
        $data = BirthProfileRules::normalize($request->validate(BirthProfileRules::rules()));
        $birthProfile->update($data);
        $this->syncPrimary($request, $birthProfile);

        return $this->success($birthProfile->fresh()->toPublicArray());
    }

    public function destroyBirthProfile(Request $request, BirthProfile $birthProfile): JsonResponse
    {
        abort_unless($birthProfile->user_id === $request->user()->id, 403);
        $birthProfile->delete();

        return $this->success(['deleted' => true]);
    }

    // ---- Kundli / matchmaking ----

    public function storeKundli(Request $request): JsonResponse
    {
        $data = $request->validate([
            'profile_id' => ['required', 'integer'],
            'chart_style' => ['nullable', Rule::in(['north', 'south'])],
        ]);
        $profile = $request->user()->birthProfiles()->findOrFail($data['profile_id']);

        try {
            $report = $this->astrology->generateKundliReport($request->user(), $profile, $data['chart_style'] ?? null);
        } catch (InsufficientFundsException) {
            return $this->error('insufficient_balance', __('app.astrology.insufficient_balance'), 422);
        } catch (AstrologyProviderException $e) {
            return $this->providerError($e);
        }

        return $this->success($report->toPublicArray(), null, 201);
    }

    public function showKundli(Request $request, string $uuid): JsonResponse
    {
        return $this->success($this->ownReport($request, $uuid, 'kundli')->toPublicArray());
    }

    public function kundliPdf(Request $request, string $uuid): HttpResponse
    {
        $report = $this->ownReport($request, $uuid, 'kundli');

        return response($this->pdf->kundliPdf($report, (string) $request->query('locale', app()->getLocale())), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="askastro-kundli-'.$report->uuid.'.pdf"',
        ]);
    }

    public function storeMatchmaking(Request $request): JsonResponse
    {
        $data = $request->validate([
            'profile_a_id' => ['required', 'integer', 'different:profile_b_id'],
            'profile_b_id' => ['required', 'integer'],
        ]);
        $a = $request->user()->birthProfiles()->findOrFail($data['profile_a_id']);
        $b = $request->user()->birthProfiles()->findOrFail($data['profile_b_id']);

        try {
            $report = $this->astrology->generateMatchmakingReport($request->user(), $a, $b);
        } catch (InsufficientFundsException) {
            return $this->error('insufficient_balance', __('app.astrology.insufficient_balance'), 422);
        } catch (AstrologyProviderException $e) {
            return $this->providerError($e);
        }

        return $this->success($report->toPublicArray(), null, 201);
    }

    public function showMatchmaking(Request $request, string $uuid): JsonResponse
    {
        return $this->success($this->ownReport($request, $uuid, 'matchmaking')->toPublicArray());
    }

    public function matchmakingPdf(Request $request, string $uuid): HttpResponse
    {
        $report = $this->ownReport($request, $uuid, 'matchmaking');

        return response($this->pdf->matchmakingPdf($report, (string) $request->query('locale', app()->getLocale())), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="askastro-matchmaking-'.$report->uuid.'.pdf"',
        ]);
    }

    // ---- Panchang / muhurat / horoscope (public) ----

    public function panchang(Request $request): JsonResponse
    {
        $input = $this->locationInput($request);
        try {
            return $this->success($this->astrology->panchang(
                $input['date'], (float) $input['latitude'], (float) $input['longitude'],
                $input['timezone'], $input['place'], $request->user(),
            ));
        } catch (AstrologyProviderException $e) {
            return $this->providerError($e);
        }
    }

    public function muhurat(Request $request): JsonResponse
    {
        $input = $this->locationInput($request);
        try {
            return $this->success($this->astrology->muhurat(
                $input['date'], (float) $input['latitude'], (float) $input['longitude'],
                $input['timezone'], $input['place'], $request->user(),
            ));
        } catch (AstrologyProviderException $e) {
            return $this->providerError($e);
        }
    }

    public function horoscope(Request $request, string $period, string $sign): JsonResponse
    {
        abort_unless(in_array($period, HoroscopeContent::PERIODS, true), 404);
        abort_unless(in_array($sign, Vedic::SIGNS, true), 404);
        $locale = (string) $request->query('locale', app()->getLocale());
        $content = $this->astrology->provider()->getHoroscope($sign, $period, $locale);

        return $this->success([
            'period' => $period,
            'sign' => $sign,
            'locale' => $locale,
            'editorial' => true,
            'calculated' => false,
            'content' => $content,
        ]);
    }

    private function ownReport(Request $request, string $uuid, string $type): AstrologyReport
    {
        return AstrologyReport::query()
            ->where('uuid', $uuid)->where('user_id', $request->user()->id)
            ->where('type', $type)->firstOrFail();
    }

    private function providerError(AstrologyProviderException $e): JsonResponse
    {
        // Honest unavailable — never fabricated calculations.
        return $this->error(
            $e->notConfigured ? 'provider_not_configured' : 'provider_unavailable',
            __('app.astrology.provider_unavailable'),
            503,
        );
    }

    /** @return array<string, mixed> */
    private function locationInput(Request $request): array
    {
        $input = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'place' => ['nullable', 'string', 'max:120'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'timezone' => ['nullable', 'string', Rule::in(timezone_identifiers_list())],
        ]);

        return array_merge([
            'date' => now('Asia/Kathmandu')->toDateString(),
            'place' => 'Kathmandu',
            'latitude' => 27.7172,
            'longitude' => 85.3240,
            'timezone' => 'Asia/Kathmandu',
        ], array_filter($input, fn ($v) => $v !== null && $v !== ''));
    }

    private function syncPrimary(Request $request, BirthProfile $profile): void
    {
        if ($profile->is_primary) {
            $request->user()->birthProfiles()->whereKeyNot($profile->id)
                ->update(['is_primary' => false]);
        }
    }
}
