<?php

namespace App\Modules\Live\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Note: no price/amount field is accepted — the gift price is read
 * from the database in GiftService. A tampered client price is
 * simply ignored (never validated, never used).
 */
class SendGiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'gift_id' => ['required', 'integer', 'exists:gifts,id'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:128'],
        ];
    }
}
