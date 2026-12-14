<?php

namespace App\Http\Controllers\Web\Astrology;

use App\Http\Controllers\Controller;
use App\Modules\Astrology\Exceptions\AstrologyProviderException;
use App\Modules\Astrology\Services\AstrologyService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Public panchang + muhurat (calculated results, location-specific). */
class PanchangController extends Controller
{
    public function __construct(private readonly AstrologyService $astrology) {}

    public function index(Request $request): Response
    {
        $input = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'place' => ['nullable', 'string', 'max:120'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'timezone' => ['nullable', 'string', Rule::in(timezone_identifiers_list())],
        ]);
        // Default: Kathmandu, Nepal.
        $input = array_merge([
            'date' => now('Asia/Kathmandu')->toDateString(),
            'place' => 'Kathmandu',
            'latitude' => 27.7172,
            'longitude' => 85.3240,
            'timezone' => 'Asia/Kathmandu',
        ], array_filter($input, fn ($v) => $v !== null && $v !== ''));

        $panchang = null;
        $muhurat = null;
        $error = null;
        try {
            $panchang = $this->astrology->panchang(
                $input['date'], (float) $input['latitude'], (float) $input['longitude'],
                $input['timezone'], $input['place'], $request->user(),
            );
            $muhurat = $this->astrology->muhurat(
                $input['date'], (float) $input['latitude'], (float) $input['longitude'],
                $input['timezone'], $input['place'], $request->user(),
            );
        } catch (AstrologyProviderException) {
            $error = __('app.astrology.provider_unavailable');
        }

        return Inertia::render('Astrology/Panchang', [
            'panchang' => $panchang,
            'muhurat' => $muhurat,
            'input' => $input,
            'error' => $error,
            'timezones' => array_values(array_unique(['Asia/Kathmandu', 'Asia/Kolkata', 'UTC', ...timezone_identifiers_list()])),
        ]);
    }
}
