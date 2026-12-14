<?php

namespace App\Http\Controllers\Web\Astrologer;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\MarketplaceController;
use App\Modules\Astrologers\Models\AstrologerDocument;
use App\Modules\Astrologers\Models\Specialization;
use App\Modules\Astrologers\Services\AstrologerPresenter;
use App\Modules\Astrologers\Services\AstrologerProfileService;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Platform\Models\Country;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Onboarding wizard + own application status + document management. */
class ApplicationController extends Controller
{
    public function __construct(
        private readonly AstrologerProfileService $profiles,
        private readonly AstrologerPresenter $presenter,
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function show(Request $request): Response
    {
        $profile = $this->profiles->draftFor($request->user());
        $this->profiles->refreshCompletion($profile);

        return Inertia::render('Astrologer/Apply', [
            'profile' => $this->presenter->own($profile),
            'specializations' => Specialization::query()->where('is_active', true)
                ->orderBy('sort_order')->get()
                ->map(fn ($s) => ['slug' => $s->slug, 'name' => $s->localizedName()])->all(),
            'countries' => Country::query()->active()->get(['id', 'name', 'iso2'])->all(),
            'languages' => MarketplaceController::languageOptions(),
            'timezones' => $this->timezones(),
            'agreement' => [
                'version' => (string) $this->settings->get('astrologer.agreement_version', '1.0'),
                'text' => $this->profiles->agreementText(),
            ],
            'editable' => in_array($profile->status, ['draft', 'corrections_requested', 'rejected', 'approved'], true),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $profile = $this->profiles->draftFor($request->user());
        abort_unless(in_array($profile->status, ['draft', 'corrections_requested', 'rejected', 'approved'], true), 403);
        $data = $request->validate(AstrologerProfileService::profileRules());
        $this->profiles->updateProfile($profile, $data, $request->ip(), $request->userAgent());

        return back()->with('success', __('app.astrologer.saved'));
    }

    public function submit(Request $request): RedirectResponse
    {
        $profile = $this->profiles->draftFor($request->user());
        if ($request->hasAny(array_keys(AstrologerProfileService::profileRules()))) {
            $data = $request->validate(AstrologerProfileService::profileRules());
            $this->profiles->updateProfile($profile, $data, $request->ip(), $request->userAgent());
        }
        $this->profiles->submit($profile->refresh(), $request->user());

        return back()->with('success', __('app.astrologer.saved'));
    }

    public function storeDocument(Request $request): RedirectResponse
    {
        $profile = $this->profiles->draftFor($request->user());
        abort_unless(in_array($profile->status, ['draft', 'corrections_requested', 'rejected', 'approved'], true), 403);
        $data = $request->validate([
            'type' => ['required', 'in:certificate,identity,payout_proof,other'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $file = $request->file('file');
        $path = $file->store('astrologer-documents/'.$profile->id, 'local');
        $document = $profile->documents()->create([
            'type' => $data['type'],
            'original_name' => $file->getClientOriginalName(),
            'path' => $path,
            'mime_type' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
            'verification_status' => 'pending',
        ]);
        $this->audit->log('astrologer.document_uploaded', $document, null, ['type' => $data['type']], $request->user());
        $this->profiles->refreshCompletion($profile);

        return back()->with('success', __('app.astrologer.saved'));
    }

    public function destroyDocument(Request $request, AstrologerDocument $document): RedirectResponse
    {
        $profile = $this->profiles->draftFor($request->user());
        abort_unless($document->astrologer_profile_id === $profile->id, 403);
        Storage::disk('local')->delete($document->path);
        $this->audit->log('astrologer.document_deleted', $document, null, null, $request->user());
        $document->delete();
        $this->profiles->refreshCompletion($profile);

        return back()->with('success', __('app.astrologer.saved'));
    }

    /** Own document download (owner only; admins use the admin viewer). */
    public function downloadDocument(Request $request, AstrologerDocument $document): StreamedResponse
    {
        $profile = $this->profiles->draftFor($request->user());
        abort_unless($document->astrologer_profile_id === $profile->id, 403);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->download($document->path, $document->original_name);
    }

    /** @return list<string> */
    public static function timezones(): array
    {
        return [
            'Asia/Kathmandu', 'Asia/Kolkata', 'Asia/Dhaka', 'Asia/Dubai',
            'Asia/Singapore', 'Asia/Tokyo', 'Australia/Sydney', 'Europe/London',
            'Europe/Berlin', 'America/New_York', 'America/Chicago',
            'America/Denver', 'America/Los_Angeles', 'UTC',
        ];
    }
}
