<?php

namespace App\Http\Controllers\Api\V1;

use App\Modules\Localization\Services\TranslationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin DB-translation overrides (translations.view / translations.update).
 * PUT upserts one locale/group/key; DELETE removes the override so the
 * lang file value applies again. Writes are audit-logged by the service.
 */
class AdminTranslationController extends ApiController
{
    public function __construct(private readonly TranslationService $translations) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'locale' => ['sometimes', Rule::in(config('askastro.locales', ['en']))],
            'group' => ['sometimes', 'string', 'max:64'],
        ]);

        return $this->success([
            'translations' => $this->translations->list(
                $data['locale'] ?? null,
                $data['group'] ?? null,
            ),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'locale' => ['required', Rule::in(config('askastro.locales', ['en']))],
            'group' => ['required', 'string', 'max:64'],
            'key' => ['required', 'string', 'max:255'],
            'value' => ['required', 'string', 'max:5000'],
        ]);

        $translation = $this->translations->set(
            $data['locale'], $data['group'], $data['key'], $data['value'],
            actor: $request->user(), request: $request,
        );

        return $this->success(['translation' => [
            'locale' => $translation->locale,
            'group' => $translation->group,
            'key' => $translation->key,
            'value' => $translation->value,
        ]], message: __('app.admin.saved'));
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'locale' => ['required', Rule::in(config('askastro.locales', ['en']))],
            'group' => ['required', 'string', 'max:64'],
            'key' => ['required', 'string', 'max:255'],
        ]);

        $deleted = $this->translations->delete(
            $data['locale'], $data['group'], $data['key'],
            actor: $request->user(), request: $request,
        );

        if (! $deleted) {
            return $this->error('not_found', __('auth.unauthorized'), 404);
        }

        return $this->success(message: __('app.admin.saved'));
    }
}
