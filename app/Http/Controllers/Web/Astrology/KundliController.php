<?php

namespace App\Http\Controllers\Web\Astrology;

use App\Http\Controllers\Controller;
use App\Modules\Astrology\Exceptions\AstrologyProviderException;
use App\Modules\Astrology\Models\AstrologyReport;
use App\Modules\Astrology\Models\BirthProfile;
use App\Modules\Astrology\Services\AstrologyService;
use App\Modules\Astrology\Services\AstrologySettings;
use App\Modules\Astrology\Services\ReportPdfService;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Finance\Services\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class KundliController extends Controller
{
    public function __construct(
        private readonly AstrologyService $astrology,
        private readonly AstrologySettings $settings,
        private readonly WalletService $wallets,
        private readonly ReportPdfService $pdf,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Astrology/Kundli', $this->props($request, null));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'profile_id' => ['required', 'integer'],
            'chart_style' => ['nullable', Rule::in(['north', 'south'])],
        ]);
        $profile = $request->user()->birthProfiles()->findOrFail($data['profile_id']);

        try {
            $report = $this->astrology->generateKundliReport($request->user(), $profile, $data['chart_style'] ?? null);
        } catch (InsufficientFundsException) {
            return back()->withErrors(['profile_id' => __('app.astrology.insufficient_balance')]);
        } catch (AstrologyProviderException $e) {
            return back()->withErrors(['profile_id' => __('app.astrology.provider_unavailable')]);
        }

        return redirect()->route('kundli.show', $report->uuid);
    }

    public function show(Request $request, string $uuid): Response
    {
        $report = AstrologyReport::query()
            ->where('uuid', $uuid)->where('user_id', $request->user()->id)
            ->where('type', 'kundli')->firstOrFail();

        return Inertia::render('Astrology/Kundli', $this->props($request, $report));
    }

    public function pdf(Request $request, string $uuid): HttpResponse
    {
        $report = AstrologyReport::query()
            ->where('uuid', $uuid)->where('user_id', $request->user()->id)
            ->where('type', 'kundli')->firstOrFail();
        $locale = (string) $request->query('locale', app()->getLocale());

        return response($this->pdf->kundliPdf($report, $locale), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="askastro-kundli-'.$report->uuid.'.pdf"',
        ]);
    }

    /** @return array<string, mixed> */
    private function props(Request $request, ?AstrologyReport $report): array
    {
        $wallet = $this->wallets->customerWallet($request->user());

        return [
            'profiles' => $request->user()->birthProfiles()
                ->orderByDesc('is_primary')->latest()->get()
                ->map(fn (BirthProfile $p) => $p->toPublicArray())->all(),
            'report' => $report?->toPublicArray(),
            'chartStyle' => $report?->chart_style ?? $this->settings->chartStyle(),
            'pricePaisa' => $this->settings->kundliPricePaisa(),
            'walletBalancePaisa' => $wallet->available_paisa + $wallet->promo_paisa,
        ];
    }
}
