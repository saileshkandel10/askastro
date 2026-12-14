<?php

namespace App\Http\Requests;

use App\Modules\Notifications\Models\NotificationTemplate;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Admin create/update notification template (web + API). The
 * key+locale+channel combination must be unique (also enforced by a
 * database unique index; checked here for a localized error message).
 */
class AdminNotificationTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = $this->route('notificationTemplate')
            ? 'notification-templates.update'
            : 'notification-templates.create';

        return $this->user()?->hasPermission($permission) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'key' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/'],
            'locale' => ['required', Rule::in(config('askastro.locales', ['en']))],
            'channel' => ['required', Rule::in(NotificationTemplate::CHANNELS)],
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
            'placeholders' => ['nullable', 'array'],
            'placeholders.*' => ['string', 'max:64', 'regex:/^[a-zA-Z][a-zA-Z0-9_.-]*$/'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $template = $this->route('notificationTemplate');
            $duplicate = NotificationTemplate::query()
                ->where('key', $this->input('key'))
                ->where('locale', $this->input('locale'))
                ->where('channel', $this->input('channel'))
                ->when($template, fn ($q) => $q->whereKeyNot($template->id))
                ->exists();

            if ($duplicate) {
                $validator->errors()->add('key', __('app.admin.template_duplicate'));
            }
        });
    }

    /** @return array<string, mixed> validated data with normalized placeholders */
    public function templateData(): array
    {
        $data = $this->validated();
        $data['placeholders'] = array_values(array_unique($data['placeholders'] ?? []));

        return $data;
    }
}
