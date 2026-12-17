<?php

namespace App\Modules\Puja\Services;

/** Shared web/API validation rules (parity by construction). */
class PujaValidation
{
    public static function category(): array
    {
        return [
            'slug' => ['nullable', 'string', 'max:80'],
            'name_en' => ['required', 'string', 'max:160'],
            'name_ne' => ['nullable', 'string', 'max:160'],
            'name_hi' => ['nullable', 'string', 'max:160'],
            'description_en' => ['nullable', 'string', 'max:2000'],
            'description_ne' => ['nullable', 'string', 'max:2000'],
            'description_hi' => ['nullable', 'string', 'max:2000'],
            'icon' => ['nullable', 'string', 'max:60'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public static function service(): array
    {
        return [
            'category_id' => ['required', 'integer', 'exists:puja_categories,id'],
            'slug' => ['nullable', 'string', 'max:120'],
            'name_en' => ['required', 'string', 'max:200'],
            'name_ne' => ['nullable', 'string', 'max:200'],
            'name_hi' => ['nullable', 'string', 'max:200'],
            'description_en' => ['nullable', 'string', 'max:5000'],
            'description_ne' => ['nullable', 'string', 'max:5000'],
            'description_hi' => ['nullable', 'string', 'max:5000'],
            'duration_minutes' => ['required', 'integer', 'min:15', 'max:10080'],
            'base_price_paisa' => ['required', 'integer', 'min:0', 'max:100000000'],
            'currency' => ['nullable', 'string', 'size:3'],
            'modes' => ['nullable', 'array'],
            'modes.*' => ['in:online,offline'],
            'materials_en' => ['nullable', 'string', 'max:5000'],
            'materials_ne' => ['nullable', 'string', 'max:5000'],
            'materials_hi' => ['nullable', 'string', 'max:5000'],
            'location_requirements' => ['nullable', 'string', 'max:2000'],
            'regions' => ['nullable', 'array'],
            'regions.*' => ['string', 'max:100'],
            'cancellation_policy' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ];
    }

    public static function package(): array
    {
        return [
            'slug' => ['nullable', 'string', 'max:80'],
            'name_en' => ['required', 'string', 'max:200'],
            'name_ne' => ['nullable', 'string', 'max:200'],
            'name_hi' => ['nullable', 'string', 'max:200'],
            'description_en' => ['nullable', 'string', 'max:5000'],
            'description_ne' => ['nullable', 'string', 'max:5000'],
            'description_hi' => ['nullable', 'string', 'max:5000'],
            'price_paisa' => ['required', 'integer', 'min:0', 'max:100000000'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:10080'],
            'materials_en' => ['nullable', 'string', 'max:5000'],
            'materials_ne' => ['nullable', 'string', 'max:5000'],
            'materials_hi' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ];
    }

    public static function addon(): array
    {
        return [
            'name_en' => ['required', 'string', 'max:200'],
            'name_ne' => ['nullable', 'string', 'max:200'],
            'name_hi' => ['nullable', 'string', 'max:200'],
            'description_en' => ['nullable', 'string', 'max:2000'],
            'description_ne' => ['nullable', 'string', 'max:2000'],
            'description_hi' => ['nullable', 'string', 'max:2000'],
            'price_paisa' => ['required', 'integer', 'min:0', 'max:100000000'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ];
    }

    public static function application(): array
    {
        return [
            'display_name' => ['nullable', 'string', 'max:160'],
            'bio' => ['nullable', 'string', 'max:3000'],
            'skills' => ['nullable', 'array'],
            'skills.*' => ['string', 'max:100'],
            'languages' => ['nullable', 'array'],
            'languages.*' => ['string', 'max:40'],
            'service_areas' => ['nullable', 'array'],
            'service_areas.*' => ['string', 'max:100'],
            'modes' => ['nullable', 'array'],
            'modes.*' => ['in:online,offline'],
            'weekly_availability' => ['nullable', 'array'],
            'unavailable_dates' => ['nullable', 'array'],
            'unavailable_dates.*' => ['date_format:Y-m-d'],
            'timezone' => ['nullable', 'timezone'],
            'payout_method' => ['nullable', 'string', 'max:40'],
            'payout_details' => ['nullable', 'string', 'max:500'],
            'terms_accepted' => ['nullable', 'boolean'],
            'service_ids' => ['nullable', 'array'],
            'service_ids.*' => ['integer', 'exists:puja_services,id'],
            'is_available' => ['nullable', 'boolean'],
        ];
    }

    public static function booking(): array
    {
        return [
            'service_slug' => ['nullable', 'string', 'max:120'],
            'service_id' => ['nullable', 'integer'],
            'package_id' => ['nullable', 'integer'],
            'addons' => ['nullable', 'array', 'max:20'],
            'addons.*.id' => ['nullable', 'integer'],
            'addons.*.quantity' => ['nullable', 'integer', 'min:1', 'max:10'],
            'mode' => ['required', 'in:online,offline'],
            'scheduled_at' => ['required', 'string', 'max:64'],
            'timezone' => ['nullable', 'timezone'],
            'location_address' => ['nullable', 'string', 'max:1000'],
            'location_city' => ['nullable', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'family_details' => ['nullable', 'array'],
            'sankalp_details' => ['nullable', 'array'],
            'instructions' => ['nullable', 'string', 'max:3000'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
            'coupon_code' => ['nullable', 'string', 'max:60'],
        ];
    }
}
