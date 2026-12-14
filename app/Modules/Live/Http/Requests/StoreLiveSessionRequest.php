<?php

namespace App\Modules\Live\Http\Requests;

use App\Modules\Live\Models\LiveSession;
use App\Modules\Live\Support\LiveConfig;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLiveSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', 'string', 'max:60'],
            'language' => ['nullable', Rule::in(['en', 'ne', 'hi'])],
            'cover_image' => ['nullable', 'string', 'max:500'],
            'scheduled_at' => ['nullable', 'date'],
            'slow_mode_seconds' => ['nullable', 'integer', 'min:0', 'max:'.app(LiveConfig::class)->chatSlowModeMaxSeconds()],
            'replay_visibility' => ['nullable', Rule::in(LiveSession::REPLAY_VISIBILITIES)],
        ];
    }
}
