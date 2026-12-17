<?php

namespace App\Modules\Shop\Services;

use Illuminate\Validation\Rule;

/** Shared web/API validation rules for AstroShop. */
class ShopValidation
{
    public static function vendorApplication(): array
    {
        return [
            'shop_name' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:3000'],
            'contact_email' => ['nullable', 'email', 'max:160'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'province' => ['nullable', 'string', 'max:60'],
            'district' => ['nullable', 'string', 'max:120'],
            'municipality' => ['nullable', 'string', 'max:120'],
            'ward' => ['nullable', 'string', 'max:20'],
            'street' => ['nullable', 'string', 'max:255'],
            'payout_method' => ['nullable', 'string', 'max:40'],
            'payout_details' => ['nullable', 'string', 'max:1000'],
            'terms_accepted' => ['nullable', 'boolean'],
        ];
    }

    public static function document(): array
    {
        return [
            'type' => ['required', Rule::in(['identity', 'pan', 'business_registration', 'other'])],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ];
    }

    public static function product(?int $ignoreProductId = null): array
    {
        return [
            'category_id' => ['required', 'integer', 'exists:shop_categories,id'],
            'name_en' => ['required', 'string', 'max:200'],
            'name_ne' => ['nullable', 'string', 'max:200'],
            'name_hi' => ['nullable', 'string', 'max:200'],
            'description_en' => ['nullable', 'string', 'max:10000'],
            'description_ne' => ['nullable', 'string', 'max:10000'],
            'description_hi' => ['nullable', 'string', 'max:10000'],
            'disclaimer_en' => ['nullable', 'string', 'max:3000'],
            'disclaimer_ne' => ['nullable', 'string', 'max:3000'],
            'disclaimer_hi' => ['nullable', 'string', 'max:3000'],
            'seo_title' => ['nullable', 'string', 'max:200'],
            'seo_description' => ['nullable', 'string', 'max:500'],
            'variants' => ['required', 'array', 'min:1', 'max:50'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.sku' => ['required', 'string', 'max:80'],
            'variants.*.name_en' => ['nullable', 'string', 'max:120'],
            'variants.*.name_ne' => ['nullable', 'string', 'max:120'],
            'variants.*.name_hi' => ['nullable', 'string', 'max:120'],
            'variants.*.price_paisa' => ['required', 'integer', 'min:0', 'max:100000000'],
            'variants.*.compare_price_paisa' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'variants.*.stock_quantity' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'variants.*.low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'variants.*.weight_grams' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'variants.*.is_active' => ['nullable', 'boolean'],
        ];
    }

    /** SKU must be unique across variants (excluding the product's own on update). */
    public static function skuConflicts(array $variants, ?int $ignoreProductId = null): array
    {
        $skus = collect($variants)->pluck('sku')->map(fn ($s) => trim((string) $s))->all();
        $duplicates = collect($skus)->duplicates()->unique()->values()->all();
        $existing = \App\Modules\Shop\Models\ShopProductVariant::query()
            ->whereIn('sku', $skus)
            ->when($ignoreProductId, fn ($q) => $q->where('product_id', '!=', $ignoreProductId))
            ->pluck('sku')->all();

        return array_values(array_unique(array_merge($duplicates, $existing)));
    }

    public static function category(): array
    {
        return [
            'name_en' => ['required', 'string', 'max:160'],
            'name_ne' => ['nullable', 'string', 'max:160'],
            'name_hi' => ['nullable', 'string', 'max:160'],
            'description_en' => ['nullable', 'string', 'max:3000'],
            'description_ne' => ['nullable', 'string', 'max:3000'],
            'description_hi' => ['nullable', 'string', 'max:3000'],
            'slug' => ['nullable', 'string', 'max:80'],
            'icon' => ['nullable', 'string', 'max:60'],
            'commission_percent_bps' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public static function coupon(?int $ignoreId = null): array
    {
        return [
            'code' => ['required', 'string', 'max:60', Rule::unique('coupons', 'code')->ignore($ignoreId)],
            'type' => ['required', Rule::in(['fixed', 'percent'])],
            'value_paisa' => ['nullable', 'integer', 'min:1', 'required_if:type,fixed'],
            'percent_bps' => ['nullable', 'integer', 'min:1', 'max:10000', 'required_if:type,percent'],
            'min_spend_paisa' => ['nullable', 'integer', 'min:0'],
            'max_discount_paisa' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_user_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    public static function checkout(): array
    {
        return [
            'payment_method' => ['required', Rule::in(['wallet', 'gateway', 'cod'])],
            'provider' => ['nullable', 'string', 'max:40', 'required_if:payment_method,gateway'],
            'recipient_name' => ['required', 'string', 'max:160'],
            'phone' => ['required', 'string', 'max:32'],
            'province' => ['required', 'string', 'max:60'],
            'district' => ['required', 'string', 'max:120'],
            'municipality' => ['required', 'string', 'max:120'],
            'ward' => ['required', 'string', 'max:20'],
            'street' => ['nullable', 'string', 'max:255'],
            'delivery_note' => ['nullable', 'string', 'max:1000'],
            'coupon_code' => ['nullable', 'string', 'max:60'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
            'items' => ['nullable', 'array', 'max:100'],
            'items.*.variant_id' => ['required_with:items', 'integer'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1', 'max:99'],
        ];
    }

    public static function cartItem(): array
    {
        return [
            'variant_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:0', 'max:99'],
        ];
    }

    public static function returnRequest(): array
    {
        return [
            'reason' => ['required', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.order_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ];
    }

    public static function refund(): array
    {
        return [
            'amount_paisa' => ['nullable', 'integer', 'min:1'],
            'items' => ['nullable', 'array'],
            'items.*.order_item_id' => ['required_with:items', 'integer'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'restock' => ['nullable', 'boolean'],
            'include_shipping' => ['nullable', 'boolean'],
            'idempotency_key' => ['nullable', 'string', 'max:140'],
        ];
    }

    public static function image(): array
    {
        return [
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'alt' => ['nullable', 'string', 'max:200'],
        ];
    }
}
