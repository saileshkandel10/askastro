<?php

namespace App\Http\Controllers\Web\Astrology;

use App\Http\Controllers\Controller;
use App\Modules\Astrology\Models\BirthProfile;
use App\Modules\Astrology\Support\BirthProfileRules;
use App\Modules\Platform\Models\Country;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Customer birth profiles (multiple, for family members). Own only. */
class BirthProfileController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Astrology/BirthProfiles', [
            'profiles' => $request->user()->birthProfiles()
                ->orderByDesc('is_primary')->latest()->get()
                ->map(fn (BirthProfile $p) => $p->toPublicArray())->all(),
            'countries' => Country::query()->active()->orderBy('name')
                ->get(['id', 'name', 'iso2'])->all(),
            'timezones' => $this->timezoneOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = BirthProfileRules::normalize($request->validate(BirthProfileRules::rules()));
        $profile = $request->user()->birthProfiles()->create($data);
        $this->syncPrimary($request, $profile);

        return back()->with('success', __('app.astrology.profiles.saved'));
    }

    public function update(Request $request, BirthProfile $birthProfile): RedirectResponse
    {
        abort_unless($birthProfile->user_id === $request->user()->id, 403);
        $data = BirthProfileRules::normalize($request->validate(BirthProfileRules::rules()));
        $birthProfile->update($data);
        $this->syncPrimary($request, $birthProfile);

        return back()->with('success', __('app.astrology.profiles.saved'));
    }

    public function destroy(Request $request, BirthProfile $birthProfile): RedirectResponse
    {
        abort_unless($birthProfile->user_id === $request->user()->id, 403);
        $birthProfile->delete();

        return back()->with('success', __('app.astrology.profiles.deleted'));
    }

    private function syncPrimary(Request $request, BirthProfile $profile): void
    {
        if ($profile->is_primary) {
            $request->user()->birthProfiles()->whereKeyNot($profile->id)
                ->update(['is_primary' => false]);
        }
    }

    /** @return list<string> common timezones first, then the full list */
    private function timezoneOptions(): array
    {
        $common = ['Asia/Kathmandu', 'Asia/Kolkata', 'Asia/Dhaka', 'Asia/Dubai', 'UTC'];

        return array_values(array_unique([...$common, ...timezone_identifiers_list()]));
    }
}
