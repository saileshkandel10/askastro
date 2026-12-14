<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSettingsRequest;
use App\Modules\Identity\Models\Role;
use App\Modules\Platform\Models\Currency;
use App\Modules\Platform\Models\Locale;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Services\SettingsService;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Configuration center backend. Props for Stage 3 UI:
 * settings (flat, non-encrypted), groupedSettings (group => items with
 * key/value/type/label/description/is_public/is_encrypted/sort_order;
 * encrypted values masked null), settingGroups (group metadata),
 * editableKeys (legacy Phase 1 keys for the current simple form).
 */
class SettingsController extends Controller
{
    public function __construct(private readonly SettingsService $settings) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('viewAny', Setting::class), 403, __('auth.unauthorized'));

        return Inertia::render('Admin/Settings', [
            'settings' => $this->settings->all(),
            'groupedSettings' => collect($this->settings->grouped())->map(fn (array $items) => collect($items)
                ->map(fn (array $item) => [
                    ...$item,
                    'value_url' => $item['type'] === 'image' && is_string($item['value']) && $item['value'] !== ''
                        ? Storage::disk('public')->url($item['value']) : null,
                ])->all())->all(),
            'settingGroups' => $this->settings->groupMeta(),
            'editableKeys' => UpdateSettingsRequest::ALLOWED, // legacy prop kept for compatibility
            'options' => [
                'locales' => Locale::active()->get(['code', 'name', 'native_name'])
                    ->map(fn (Locale $l) => ['value' => $l->code, 'label' => $l->native_name.' ('.$l->code.')'])->all()
                    ?: collect(config('askastro.locale_names', []))
                        ->map(fn ($name, $code) => ['value' => $code, 'label' => $name.' ('.$code.')'])->values()->all(),
                'currencies' => Currency::active()->get(['code', 'name'])
                    ->map(fn (Currency $c) => ['value' => $c->code, 'label' => $c->code.' — '.$c->name])->all(),
                'timezones' => DateTimeZone::listIdentifiers(),
                'roles' => Role::query()->orderBy('id')->get(['slug', 'name'])
                    ->map(fn (Role $r) => ['value' => $r->slug, 'label' => $r->name])->all(),
                'dateFormats' => ['Y-m-d', 'd/m/Y', 'm/d/Y', 'd M Y', 'F j, Y'],
                'timeFormats' => ['H:i', 'h:i A', 'H:i:s'],
                'mailers' => ['log', 'smtp', 'sendmail', 'array'],
                'smtpEncryption' => ['', 'tls', 'ssl'],
            ],
            'canUpdate' => $request->user()->hasPermission('settings.update'),
        ]);
    }

    public function update(UpdateSettingsRequest $request): RedirectResponse
    {
        $this->settings->updateMany(
            $request->normalizedSettings(),
            actor: $request->user(),
            request: $request,
        );

        return back()->with('success', __('app.admin.saved'));
    }
}
