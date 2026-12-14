<?php

namespace App\Http\Controllers\Web\Astrology;

use App\Http\Controllers\Controller;
use App\Modules\Astrology\Models\HoroscopeContent;
use App\Modules\Astrology\Services\AstrologyService;
use App\Modules\Astrology\Support\Vedic;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public editorial horoscope pages (SEO-friendly). Content is written by
 * admins in en/ne/hi and clearly labeled editorial — never calculated
 * or fabricated. Honest empty state when nothing is published.
 */
class HoroscopeController extends Controller
{
    public function __construct(private readonly AstrologyService $astrology) {}

    public function index(Request $request): Response
    {
        return $this->render($request, 'daily', null);
    }

    public function show(Request $request, string $period, string $sign): Response
    {
        abort_unless(in_array($period, HoroscopeContent::PERIODS, true), 404);
        abort_unless(in_array($sign, Vedic::SIGNS, true), 404);

        return $this->render($request, $period, $sign);
    }

    private function render(Request $request, string $period, ?string $sign): Response
    {
        $locale = app()->getLocale();
        $provider = $this->astrology->provider();
        $content = $sign ? $provider->getHoroscope($sign, $period, $locale) : null;

        $today = now()->toDateString();
        $contents = HoroscopeContent::query()
            ->where('period', $period)
            ->where('locale', $locale)
            ->where('is_published', true)
            ->whereDate('starts_on', '<=', $today)
            ->whereDate('ends_on', '>=', $today)
            ->orderBy('sign')
            ->get()
            ->map(fn (HoroscopeContent $c) => $c->toPublicArray())
            ->all();

        return Inertia::render('Astrology/Horoscope', [
            'period' => $period,
            'sign' => $sign,
            'signs' => collect(Vedic::SIGNS)->map(fn (string $s) => [
                'slug' => $s,
                'name_key' => "app.astrology.signs.{$s}",
            ])->all(),
            'content' => $content,
            'contents' => $contents,
            'locale' => $locale,
            'editorial' => true,
        ]);
    }
}
