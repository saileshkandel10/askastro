<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Requests\AdminNotificationTemplateRequest;
use App\Modules\Admin\Services\AdminManagementService;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationTemplateController extends AdminController
{
    public function __construct(
        private readonly AdminManagementService $admin,
        private readonly SettingsService $settings,
    ) {}

    public function index(Request $request): Response
    {
        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'locale' => (string) $request->query('locale', ''),
            'channel' => (string) $request->query('channel', ''),
        ];
        $templates = NotificationTemplate::query()
            ->when($filters['search'] !== '', fn ($q) => $q->where('key', 'like', $this->like($filters['search'])))
            ->when($filters['locale'] !== '', fn ($q) => $q->where('locale', $filters['locale']))
            ->when($filters['channel'] !== '', fn ($q) => $q->where('channel', $filters['channel']))
            ->orderBy('key')->orderBy('locale')->orderBy('channel')
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Admin/NotificationTemplates/Index', [
            'templates' => $this->paginated($templates, fn (NotificationTemplate $t) => $this->props($t)),
            'filters' => $filters,
            'locales' => config('askastro.locale_names', []),
            'channels' => NotificationTemplate::CHANNELS,
            'can' => $this->abilities($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Admin/NotificationTemplates/Form', [
            'template' => null,
            'locales' => config('askastro.locale_names', []),
            'channels' => NotificationTemplate::CHANNELS,
            'preview' => null,
        ]);
    }

    public function store(AdminNotificationTemplateRequest $request): RedirectResponse
    {
        $template = $this->admin->createTemplate(
            $request->user(), $request->templateData(), $request,
        );

        return redirect()->route('admin.notification-templates.edit', $template)
            ->with('success', __('app.admin.template_created'));
    }

    public function edit(Request $request, NotificationTemplate $notificationTemplate): Response
    {
        return Inertia::render('Admin/NotificationTemplates/Form', [
            'template' => $this->props($notificationTemplate),
            'locales' => config('askastro.locale_names', []),
            'channels' => NotificationTemplate::CHANNELS,
            'preview' => $this->preview($notificationTemplate),
        ]);
    }

    public function update(AdminNotificationTemplateRequest $request, NotificationTemplate $notificationTemplate): RedirectResponse
    {
        $this->admin->updateTemplate(
            $request->user(), $notificationTemplate, $request->templateData(), $request,
        );

        return back()->with('success', __('app.admin.template_updated'));
    }

    public function destroy(Request $request, NotificationTemplate $notificationTemplate): RedirectResponse
    {
        $this->admin->deleteTemplate($request->user(), $notificationTemplate, $request);

        return redirect()->route('admin.notification-templates.index')
            ->with('success', __('app.admin.template_deleted'));
    }

    /** Render with sample placeholder values so editors see the real output shape. */
    private function preview(NotificationTemplate $template): array
    {
        $samples = [];
        foreach ((array) $template->placeholders as $placeholder) {
            $samples[$placeholder] = match ($placeholder) {
                'app_name' => (string) $this->settings->get('platform.name', 'ASK ASTRO'),
                'name' => __('app.admin.sample_name'),
                'code' => '123456',
                'expiry_minutes' => '5',
                'verification_url', 'reset_url', 'url' => url('/'),
                default => '{{'.$placeholder.'}}',
            };
        }

        return $template->render($samples);
    }

    /** @return array<string, mixed> */
    private function props(NotificationTemplate $template): array
    {
        return [
            'id' => $template->id, 'key' => $template->key,
            'locale' => $template->locale, 'channel' => $template->channel,
            'subject' => $template->subject, 'body' => $template->body,
            'placeholders' => $template->placeholders ?? [],
            'updated_at' => $template->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, bool> */
    private function abilities(Request $request): array
    {
        $user = $request->user();

        return [
            'create' => $user->hasPermission('notification-templates.create'),
            'update' => $user->hasPermission('notification-templates.update'),
            'delete' => $user->hasPermission('notification-templates.delete'),
        ];
    }
}
