<?php

namespace App\Modules\Live\Http\Requests;

use App\Modules\Live\Models\Gift;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $giftId = $this->route('gift');
        $giftId = is_object($giftId) ? $giftId->id : $giftId;

        return [
            'slug' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/',
                Rule::unique('gifts', 'slug')->ignore($giftId)],
            'name_en' => ['required', 'string', 'max:80'],
            'name_ne' => ['nullable', 'string', 'max:80'],
            'name_hi' => ['nullable', 'string', 'max:80'],
            'icon' => ['nullable', 'string', 'max:60'],
            'color' => ['nullable', 'string', 'max:32'],
            'price_paisa' => ['required', 'integer', 'min:1', 'max:100000000'],
            'animation' => ['nullable', Rule::in(Gift::ANIMATIONS)],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ];
    }
}
