<?php

namespace App\Modules\Astrology\Support;

use Illuminate\Validation\Rule;

/** Shared birth-profile validation for web + API (parity). */
final class BirthProfileRules
{
    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
            'birth_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1800-01-01'],
            'birth_time' => ['nullable', 'date_format:H:i'],
            'time_unknown' => ['boolean'],
            'time_accuracy' => ['nullable', Rule::in(['exact', 'approximate', 'unknown'])],
            'birth_place' => ['required', 'string', 'max:160'],
            'country_id' => ['nullable', 'integer', 'exists:countries,id'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'timezone' => ['required', 'string', Rule::in(timezone_identifiers_list())],
            'is_primary' => ['boolean'],
        ];
    }

    /**
     * Normalize validated data: unknown time clears birth_time and forces
     * accuracy=unknown; a supplied time clears the unknown flag.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        $timeUnknown = (bool) ($data['time_unknown'] ?? false) || empty($data['birth_time']);
        $data['time_unknown'] = $timeUnknown;
        $data['birth_time'] = $timeUnknown ? null : $data['birth_time'];
        $data['time_accuracy'] = $timeUnknown ? 'unknown' : ($data['time_accuracy'] ?? 'exact');
        $data['gender'] = $data['gender'] ?? null;
        $data['country_code'] = isset($data['country_code']) && $data['country_code'] !== ''
            ? strtoupper((string) $data['country_code']) : null;
        $data['is_primary'] = (bool) ($data['is_primary'] ?? false);

        return $data;
    }
}
