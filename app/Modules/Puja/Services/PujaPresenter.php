<?php

namespace App\Modules\Puja\Services;

use App\Modules\Puja\Models\PujaAddon;
use App\Modules\Puja\Models\PujaBooking;
use App\Modules\Puja\Models\PujaCategory;
use App\Modules\Puja\Models\PujaPackage;
use App\Modules\Puja\Models\PujaProvider;
use App\Modules\Puja\Models\PujaService;

/** Shared web/API shapes. Payout details are only ever masked. */
class PujaPresenter
{
    public static function category(PujaCategory $c, bool $admin = false): array
    {
        $base = [
            'id' => $c->id, 'slug' => $c->slug,
            'name' => $c->localizedName(), 'description' => $c->localizedDescription(),
            'icon' => $c->icon, 'sort_order' => $c->sort_order, 'is_active' => $c->is_active,
        ];
        if ($admin) {
            $base += ['name_en' => $c->name_en, 'name_ne' => $c->name_ne, 'name_hi' => $c->name_hi,
                'description_en' => $c->description_en, 'description_ne' => $c->description_ne, 'description_hi' => $c->description_hi];
        }

        return $base;
    }

    public static function service(PujaService $s, bool $admin = false): array
    {
        $base = [
            'id' => $s->id, 'slug' => $s->slug, 'category_id' => $s->category_id,
            'category' => $s->relationLoaded('category') && $s->category ? self::category($s->category, $admin) : null,
            'name' => $s->localizedName(), 'description' => $s->localizedDescription(),
            'duration_minutes' => $s->duration_minutes, 'base_price_paisa' => $s->base_price_paisa,
            'currency' => $s->currency, 'modes' => $s->modes ?: ['online', 'offline'],
            'materials' => $s->localizedMaterials(), 'location_requirements' => $s->location_requirements,
            'regions' => $s->regions, 'cancellation_policy' => $s->cancellation_policy,
            'image_path' => $s->image_path, 'is_active' => $s->is_active, 'sort_order' => $s->sort_order,
            'packages' => $s->relationLoaded('packages') ? $s->packages->map(fn ($p) => self::package($p, $admin))->all() : [],
            'addons' => $s->relationLoaded('addons') ? $s->addons->map(fn ($a) => self::addon($a, $admin))->all() : [],
        ];
        if ($admin) {
            $base += ['name_en' => $s->name_en, 'name_ne' => $s->name_ne, 'name_hi' => $s->name_hi,
                'description_en' => $s->description_en, 'description_ne' => $s->description_ne, 'description_hi' => $s->description_hi,
                'materials_en' => $s->materials_en, 'materials_ne' => $s->materials_ne, 'materials_hi' => $s->materials_hi];
        }

        return $base;
    }

    public static function package(PujaPackage $p, bool $admin = false): array
    {
        $base = [
            'id' => $p->id, 'service_id' => $p->service_id, 'slug' => $p->slug,
            'name' => $p->localizedName(), 'description' => $p->localizedDescription(),
            'price_paisa' => $p->price_paisa, 'duration_minutes' => $p->duration_minutes,
            'materials' => $p->localizedMaterials(), 'is_active' => $p->is_active, 'sort_order' => $p->sort_order,
        ];
        if ($admin) {
            $base += ['name_en' => $p->name_en, 'name_ne' => $p->name_ne, 'name_hi' => $p->name_hi,
                'description_en' => $p->description_en, 'description_ne' => $p->description_ne, 'description_hi' => $p->description_hi,
                'materials_en' => $p->materials_en, 'materials_ne' => $p->materials_ne, 'materials_hi' => $p->materials_hi];
        }

        return $base;
    }

    public static function addon(PujaAddon $a, bool $admin = false): array
    {
        $base = [
            'id' => $a->id, 'service_id' => $a->service_id, 'name' => $a->localizedName(),
            'description' => $a->localizedDescription(), 'price_paisa' => $a->price_paisa,
            'is_active' => $a->is_active, 'sort_order' => $a->sort_order,
        ];
        if ($admin) {
            $base += ['name_en' => $a->name_en, 'name_ne' => $a->name_ne, 'name_hi' => $a->name_hi,
                'description_en' => $a->description_en, 'description_ne' => $a->description_ne, 'description_hi' => $a->description_hi];
        }

        return $base;
    }

    public static function provider(PujaProvider $p, bool $admin = false): array
    {
        $base = [
            'id' => $p->id, 'user_id' => $p->user_id, 'status' => $p->status,
            'display_name' => $p->display_name, 'bio' => $p->bio,
            'skills' => $p->skills ?: [], 'languages' => $p->languages ?: [],
            'service_areas' => $p->service_areas ?: [], 'modes' => $p->modes ?: [],
            'weekly_availability' => $p->weekly_availability ?: (object) [],
            'unavailable_dates' => $p->unavailable_dates ?: [],
            'timezone' => $p->timezone, 'is_available' => $p->is_available,
            'payout_method' => $p->payout_method,
            'payout_details_masked' => $p->maskedPayoutDetails(),
            'terms_accepted_at' => $p->terms_accepted_at?->toIso8601String(),
            'terms_version' => $p->terms_version,
            'submitted_at' => $p->submitted_at?->toIso8601String(),
            'review_reason' => $p->review_reason,
            'reviewed_at' => $p->reviewed_at?->toIso8601String(),
            'service_ids' => $p->relationLoaded('services') ? $p->services->pluck('id')->all() : [],
            'documents' => $p->relationLoaded('documents') ? $p->documents->map(fn ($d) => [
                'id' => $d->id, 'type' => $d->type, 'original_name' => $d->original_name,
                'mime' => $d->mime, 'size_bytes' => $d->size_bytes, 'status' => $d->status,
                'created_at' => $d->created_at?->toIso8601String(),
            ])->all() : [],
        ];
        if ($admin && $p->relationLoaded('user') && $p->user) {
            $base['user'] = ['id' => $p->user->id, 'name' => $p->user->name, 'email' => $p->user->email];
        }

        return $base;
    }

    public static function booking(PujaBooking $b, bool $admin = false): array
    {
        return [
            'id' => $b->id, 'uuid' => $b->uuid, 'reference' => $b->reference,
            'status' => $b->status, 'mode' => $b->mode,
            'customer_id' => $b->customer_id,
            'customer' => $admin && $b->relationLoaded('customer') && $b->customer
                ? ['id' => $b->customer->id, 'name' => $b->customer->name, 'email' => $b->customer->email] : null,
            'provider_id' => $b->provider_id,
            'provider' => $b->provider_snapshot ?: ($b->relationLoaded('provider') && $b->provider
                ? ['provider_id' => $b->provider->id, 'display_name' => $b->provider->display_name] : null),
            'service_id' => $b->service_id, 'package_id' => $b->package_id,
            'service_snapshot' => $b->service_snapshot,
            'policy_snapshot' => $b->policy_snapshot,
            'commission_snapshot' => $admin ? $b->commission_snapshot : null,
            'scheduled_start_at' => $b->scheduled_start_at->toIso8601String(),
            'scheduled_end_at' => $b->scheduled_end_at->toIso8601String(),
            'timezone' => $b->timezone,
            'location_address' => $b->location_address, 'location_city' => $b->location_city,
            'region' => $b->region, 'contact_phone' => $b->contact_phone,
            'family_details' => $b->family_details, 'sankalp_details' => $b->sankalp_details,
            'instructions' => $b->instructions,
            'currency' => $b->currency,
            'base_price_paisa' => $b->base_price_paisa, 'package_price_paisa' => $b->package_price_paisa,
            'addons_total_paisa' => $b->addons_total_paisa, 'total_paisa' => $b->total_paisa, 'gross_total_paisa' => $b->gross_total_paisa ?? $b->total_paisa, 'discount_paisa' => $b->discount_paisa ?? 0, 'coupon_code' => $b->coupon_code ?? null,
            'addons' => $b->relationLoaded('addons') ? $b->addons->map(fn ($a) => [
                'id' => $a->id, 'addon_id' => $a->addon_id, 'name' => $a->name_snapshot,
                'price_paisa' => $a->price_paisa, 'quantity' => $a->quantity,
            ])->all() : [],
            'payment_status' => $b->payment_status,
            'paid_at' => $b->paid_at?->toIso8601String(),
            'assigned_at' => $b->assigned_at?->toIso8601String(),
            'started_at' => $b->started_at?->toIso8601String(),
            'completed_at' => $b->completed_at?->toIso8601String(),
            'customer_confirmed_at' => $b->customer_confirmed_at?->toIso8601String(),
            'cancelled_at' => $b->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $b->cancellation_reason,
            'refund_paisa' => $b->refund_paisa, 'cancellation_fee_paisa' => $b->cancellation_fee_paisa,
            'refunded_at' => $b->refunded_at?->toIso8601String(),
            'dispute_reason' => $b->dispute_reason, 'disputed_at' => $b->disputed_at?->toIso8601String(),
            'dispute_resolution' => $b->dispute_resolution,
            'evidence' => $b->relationLoaded('evidence') ? $b->evidence->map(fn ($e) => [
                'id' => $e->id, 'type' => $e->type, 'url' => $e->url, 'note' => $e->note,
                'has_file' => (bool) $e->path, 'created_at' => $e->created_at?->toIso8601String(),
            ])->all() : [],
            'events' => $b->relationLoaded('events') ? $b->events->map(fn ($e) => [
                'from_status' => $e->from_status, 'to_status' => $e->to_status,
                'note' => $e->note, 'created_at' => $e->created_at?->toIso8601String(),
            ])->all() : [],
            'created_at' => $b->created_at?->toIso8601String(),
        ];
    }
}
