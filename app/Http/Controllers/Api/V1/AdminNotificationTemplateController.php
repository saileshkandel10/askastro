<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\AdminNotificationTemplateRequest;
use App\Modules\Admin\Services\AdminManagementService;
use App\Modules\Notifications\Models\NotificationTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API v1 admin notification templates. Mirrors the web panel (same form
 * request, same audited service); key+locale+channel must be unique.
 */
class AdminNotificationTemplateController extends ApiController
{
    public function __construct(private readonly AdminManagementService $admin) {}

    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $templates = NotificationTemplate::query()
            ->when($search !== '', fn ($q) => $q->where('key', 'like', $this->like($search)))
            ->when($request->query('locale'), fn ($q) => $q->where('locale', $request->query('locale')))
            ->when($request->query('channel'), fn ($q) => $q->where('channel', $request->query('channel')))
            ->orderBy('key')->orderBy('locale')->orderBy('channel')
            ->paginate($this->perPage($request));

        return $this->success([
            'notification_templates' => collect($templates->items())
                ->map(fn (NotificationTemplate $t) => $this->props($t))->all(),
            'pagination' => $this->pagination($templates),
        ]);
    }

    public function store(AdminNotificationTemplateRequest $request): JsonResponse
    {
        $template = $this->admin->createTemplate($request->user(), $request->templateData(), $request);

        return $this->success(
            ['notification_template' => $this->props($template)],
            __('app.admin.template_created'), 201,
        );
    }

    public function show(Request $request, NotificationTemplate $notificationTemplate): JsonResponse
    {
        return $this->success(['notification_template' => $this->props($notificationTemplate)]);
    }

    public function update(AdminNotificationTemplateRequest $request, NotificationTemplate $notificationTemplate): JsonResponse
    {
        $template = $this->admin->updateTemplate(
            $request->user(), $notificationTemplate, $request->templateData(), $request,
        );

        return $this->success(
            ['notification_template' => $this->props($template)],
            __('app.admin.template_updated'),
        );
    }

    public function destroy(Request $request, NotificationTemplate $notificationTemplate): JsonResponse
    {
        $this->admin->deleteTemplate($request->user(), $notificationTemplate, $request);

        return $this->success(message: __('app.admin.template_deleted'));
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
}
