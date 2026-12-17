<?php

namespace App\Modules\Shop\Services;

use App\Modules\Shop\Models\Coupon;
use App\Modules\Shop\Models\ShopCategory;
use App\Modules\Shop\Models\ShopOrder;
use App\Modules\Shop\Models\ShopProduct;
use App\Modules\Shop\Models\ShopProductVariant;
use App\Modules\Shop\Models\ShopProvince;
use App\Modules\Shop\Models\ShopReturn;
use App\Modules\Shop\Models\ShopSubOrder;
use App\Modules\Shop\Models\ShopVendor;

/** Shared web/API shapes. Payout details are only ever masked. */
class ShopPresenter
{
    public static function province(ShopProvince $p): array
    {
        return ['id' => $p->id, 'slug' => $p->slug, 'name' => $p->localizedName(), 'sort_order' => $p->sort_order, 'is_active' => $p->is_active];
    }

    public static function category(ShopCategory $c, bool $admin = false): array
    {
        $base = [
            'id' => $c->id, 'slug' => $c->slug,
            'name' => $c->localizedName(), 'description' => $c->localizedDescription(),
            'icon' => $c->icon, 'sort_order' => $c->sort_order, 'is_active' => $c->is_active,
            'commission_percent_bps' => $c->commission_percent_bps,
        ];
        if ($admin) {
            $base += ['name_en' => $c->name_en, 'name_ne' => $c->name_ne, 'name_hi' => $c->name_hi,
                'description_en' => $c->description_en, 'description_ne' => $c->description_ne, 'description_hi' => $c->description_hi,
                'products_count' => $c->products_count ?? null];
        }

        return $base;
    }

    public static function vendor(ShopVendor $v, bool $admin = false): array
    {
        $base = [
            'id' => $v->id, 'user_id' => $v->user_id, 'status' => $v->status,
            'shop_name' => $v->shop_name, 'slug' => $v->slug, 'description' => $v->description,
            'contact_email' => $v->contact_email, 'contact_phone' => $v->contact_phone,
            'province' => $v->province, 'district' => $v->district, 'municipality' => $v->municipality,
            'ward' => $v->ward, 'street' => $v->street,
            'payout_method' => $v->payout_method,
            'payout_details_masked' => $v->maskedPayoutDetails(),
            'commission_percent_bps' => $v->commission_percent_bps,
            'terms_accepted_at' => $v->terms_accepted_at?->toIso8601String(),
            'terms_version' => $v->terms_version,
            'submitted_at' => $v->submitted_at?->toIso8601String(),
            'review_reason' => $v->review_reason,
            'reviewed_at' => $v->reviewed_at?->toIso8601String(),
            'documents' => $v->relationLoaded('documents') ? $v->documents->map(fn ($d) => [
                'id' => $d->id, 'type' => $d->type, 'original_name' => $d->original_name,
                'mime' => $d->mime, 'size_bytes' => $d->size_bytes, 'status' => $d->status,
                'created_at' => $d->created_at?->toIso8601String(),
            ])->all() : [],
        ];
        if ($admin && $v->relationLoaded('user') && $v->user) {
            $base['user'] = ['id' => $v->user->id, 'name' => $v->user->name, 'email' => $v->user->email];
        }

        return $base;
    }

    public static function variant(ShopProductVariant $v, bool $manage = false): array
    {
        $base = [
            'id' => $v->id, 'product_id' => $v->product_id, 'sku' => $v->sku,
            'name' => $v->localizedName() ?: null,
            'price_paisa' => $v->price_paisa, 'compare_price_paisa' => $v->compare_price_paisa,
            'available_quantity' => $v->availableQuantity(),
            'is_active' => $v->is_active, 'sort_order' => $v->sort_order,
            'weight_grams' => $v->weight_grams,
        ];
        if ($manage) {
            $base += [
                'name_en' => $v->name_en, 'name_ne' => $v->name_ne, 'name_hi' => $v->name_hi,
                'stock_quantity' => $v->stock_quantity, 'reserved_quantity' => $v->reserved_quantity,
                'low_stock_threshold' => $v->low_stock_threshold,
                'is_low_stock' => $v->availableQuantity() <= $v->low_stock_threshold,
            ];
        }

        return $base;
    }

    public static function product(ShopProduct $p, bool $manage = false): array
    {
        $variants = $p->relationLoaded('variants') ? $p->variants : collect();
        $activeVariants = $variants->where('is_active', true);
        $base = [
            'id' => $p->id, 'slug' => $p->slug, 'status' => $p->status,
            'vendor_id' => $p->vendor_id, 'category_id' => $p->category_id,
            'vendor' => $p->relationLoaded('vendor') && $p->vendor
                ? ['id' => $p->vendor->id, 'shop_name' => $p->vendor->shop_name, 'slug' => $p->vendor->slug] : null,
            'category' => $p->relationLoaded('category') && $p->category ? self::category($p->category, $manage) : null,
            'name' => $p->localizedName(), 'description' => $p->localizedDescription(),
            'disclaimer' => $p->localizedDisclaimer(),
            'seo_title' => $p->seo_title, 'seo_description' => $p->seo_description,
            'min_price_paisa' => $activeVariants->min('price_paisa'),
            'max_price_paisa' => $activeVariants->max('price_paisa'),
            'in_stock' => $activeVariants->contains(fn ($v) => $v->availableQuantity() > 0),
            'images' => $p->relationLoaded('images') ? $p->images->map(fn ($i) => [
                'id' => $i->id, 'url' => $i->url(), 'alt' => $i->alt, 'sort_order' => $i->sort_order,
            ])->all() : [],
            'variants' => $variants->map(fn ($v) => self::variant($v, $manage))->all(),
            'published_at' => $p->published_at?->toIso8601String(),
        ];
        if ($manage) {
            $base += [
                'name_en' => $p->name_en, 'name_ne' => $p->name_ne, 'name_hi' => $p->name_hi,
                'description_en' => $p->description_en, 'description_ne' => $p->description_ne, 'description_hi' => $p->description_hi,
                'disclaimer_en' => $p->disclaimer_en, 'disclaimer_ne' => $p->disclaimer_ne, 'disclaimer_hi' => $p->disclaimer_hi,
                'moderation_reason' => $p->moderation_reason,
                'reviewed_at' => $p->reviewed_at?->toIso8601String(),
            ];
        }

        return $base;
    }

    public static function order(ShopOrder $o, bool $admin = false): array
    {
        return [
            'id' => $o->id, 'uuid' => $o->uuid, 'reference' => $o->reference,
            'status' => $o->status, 'payment_method' => $o->payment_method,
            'payment_status' => $o->payment_status, 'currency' => $o->currency,
            'subtotal_paisa' => $o->subtotal_paisa, 'discount_paisa' => $o->discount_paisa,
            'shipping_paisa' => $o->shipping_paisa, 'total_paisa' => $o->total_paisa,
            'refunded_paisa' => $o->refunded_paisa,
            'coupon_code' => $o->coupon_code,
            'recipient_name' => $o->recipient_name, 'phone' => $o->phone,
            'province' => $o->province, 'district' => $o->district,
            'municipality' => $o->municipality, 'ward' => $o->ward, 'street' => $o->street,
            'delivery_note' => $o->delivery_note,
            'customer' => $admin && $o->relationLoaded('customer') && $o->customer
                ? ['id' => $o->customer->id, 'name' => $o->customer->name, 'email' => $o->customer->email] : null,
            'items' => $o->relationLoaded('items') ? $o->items->map(fn ($i) => [
                'id' => $i->id, 'sub_order_id' => $i->sub_order_id, 'vendor_id' => $i->vendor_id,
                'product_id' => $i->product_id, 'variant_id' => $i->variant_id,
                'product_name' => $i->product_name_snapshot, 'variant_name' => $i->variant_name_snapshot,
                'sku' => $i->sku_snapshot, 'unit_price_paisa' => $i->unit_price_paisa,
                'quantity' => $i->quantity, 'line_total_paisa' => $i->line_total_paisa,
                'discount_paisa' => $i->discount_paisa,
                'commission_percent_bps' => $admin ? $i->commission_percent_bps : null,
                'commission_scope' => $admin ? $i->commission_scope : null,
                'commission_paisa' => $admin ? $i->commission_paisa : null,
                'vendor_net_paisa' => $admin ? $i->vendor_net_paisa : null,
                'refunded_quantity' => $i->refunded_quantity, 'refunded_paisa' => $i->refunded_paisa,
            ])->all() : [],
            'sub_orders' => $o->relationLoaded('subOrders') ? $o->subOrders->map(fn ($s) => self::subOrder($s, $admin))->all() : [],
            'events' => $o->relationLoaded('events') ? $o->events->map(fn ($e) => [
                'from_status' => $e->from_status, 'to_status' => $e->to_status, 'note' => $e->note,
                'sub_order_id' => $e->sub_order_id, 'created_at' => $e->created_at?->toIso8601String(),
            ])->all() : [],
            'returns' => $o->relationLoaded('returns') ? $o->returns->map(fn ($r) => self::returnRequest($r))->all() : [],
            'invoice' => $o->relationLoaded('invoice') && $o->invoice
                ? ['id' => $o->invoice->id, 'number' => $o->invoice->number, 'status' => $o->invoice->status] : null,
            'reservation_expires_at' => $o->reservation_expires_at?->toIso8601String(),
            'paid_at' => $o->paid_at?->toIso8601String(),
            'delivered_at' => $o->delivered_at?->toIso8601String(),
            'cancelled_at' => $o->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $o->cancellation_reason,
            'created_at' => $o->created_at?->toIso8601String(),
        ];
    }

    public static function subOrder(ShopSubOrder $s, bool $manage = false): array
    {
        $base = [
            'id' => $s->id, 'uuid' => $s->uuid, 'reference' => $s->reference,
            'order_id' => $s->order_id, 'vendor_id' => $s->vendor_id, 'status' => $s->status,
            'vendor' => $s->relationLoaded('vendor') && $s->vendor
                ? ['id' => $s->vendor->id, 'shop_name' => $s->vendor->shop_name, 'slug' => $s->vendor->slug] : null,
            'subtotal_paisa' => $s->subtotal_paisa, 'shipping_share_paisa' => $s->shipping_share_paisa,
            'refunded_paisa' => $s->refunded_paisa,
            'carrier' => $s->carrier, 'tracking_number' => $s->tracking_number, 'tracking_url' => $s->tracking_url,
            'shipped_at' => $s->shipped_at?->toIso8601String(),
            'delivered_at' => $s->delivered_at?->toIso8601String(),
            'items' => $s->relationLoaded('items') ? $s->items->map(fn ($i) => [
                'id' => $i->id, 'product_name' => $i->product_name_snapshot,
                'variant_name' => $i->variant_name_snapshot, 'sku' => $i->sku_snapshot,
                'unit_price_paisa' => $i->unit_price_paisa, 'quantity' => $i->quantity,
                'line_total_paisa' => $i->line_total_paisa, 'discount_paisa' => $i->discount_paisa,
                'refunded_quantity' => $i->refunded_quantity, 'refunded_paisa' => $i->refunded_paisa,
            ])->all() : [],
            'created_at' => $s->created_at?->toIso8601String(),
        ];
        if ($manage) {
            $base += ['commission_paisa' => $s->commission_paisa, 'vendor_net_paisa' => $s->vendor_net_paisa];
        }

        return $base;
    }

    public static function returnRequest(ShopReturn $r): array
    {
        return [
            'id' => $r->id, 'uuid' => $r->uuid, 'order_id' => $r->order_id,
            'status' => $r->status, 'reason' => $r->reason, 'items' => $r->items,
            'refund_paisa' => $r->refund_paisa, 'resolution_note' => $r->resolution_note,
            'received_at' => $r->received_at?->toIso8601String(),
            'created_at' => $r->created_at?->toIso8601String(),
        ];
    }

    public static function coupon(Coupon $c): array
    {
        return [
            'id' => $c->id, 'code' => $c->code, 'type' => $c->type,
            'value_paisa' => $c->value_paisa, 'percent_bps' => $c->percent_bps,
            'min_spend_paisa' => $c->min_spend_paisa, 'max_discount_paisa' => $c->max_discount_paisa,
            'starts_at' => $c->starts_at?->toIso8601String(), 'expires_at' => $c->expires_at?->toIso8601String(),
            'usage_limit' => $c->usage_limit, 'per_user_limit' => $c->per_user_limit,
            'used_count' => $c->used_count, 'is_active' => $c->is_active, 'description' => $c->description,
        ];
    }
}
