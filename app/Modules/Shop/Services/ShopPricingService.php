<?php

namespace App\Modules\Shop\Services;

use App\Modules\Settings\Services\SettingsService;
use App\Modules\Shop\Models\ShopCategory;
use App\Modules\Shop\Models\ShopVendor;

/**
 * Server-side AstroShop pricing rules from Settings (admin-editable in
 * the Configuration Center / admin shop settings):
 * - commission: vendor override > category override > global percent;
 *   the resolved percent is snapshotted per order line at checkout.
 * - shipping: free above a threshold (0 = disabled), else the zone
 *   rate for the delivery province when configured, else the flat rate.
 */
class ShopPricingService
{
    public function __construct(private readonly SettingsService $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('shop.enabled', true);
    }

    public function codEnabled(): bool
    {
        return (bool) $this->settings->get('shop.cod_enabled', true);
    }

    /** @return array{percent_bps:int, scope:string} */
    public function commissionFor(ShopVendor $vendor, ?ShopCategory $category): array
    {
        if ($vendor->commission_percent_bps !== null) {
            return ['percent_bps' => (int) $vendor->commission_percent_bps, 'scope' => 'vendor'];
        }
        if ($category && $category->commission_percent_bps !== null) {
            return ['percent_bps' => (int) $category->commission_percent_bps, 'scope' => 'category'];
        }
        $percent = (float) $this->settings->get('shop.commission_percent', 10);

        return ['percent_bps' => (int) round($percent * 100), 'scope' => 'global'];
    }

    /** Shipping for an order, based on the after-discount subtotal. */
    public function shippingFor(string $provinceSlug, int $afterDiscountSubtotalPaisa): int
    {
        $freeAbove = (int) $this->settings->get('shop.shipping_free_above_paisa', 0);
        if ($freeAbove > 0 && $afterDiscountSubtotalPaisa >= $freeAbove) {
            return 0;
        }
        $zones = $this->settings->get('shop.shipping_zone_rates', []);
        if (is_string($zones)) {
            $zones = json_decode($zones, true) ?: [];
        }
        if (is_array($zones) && isset($zones[$provinceSlug]) && is_numeric($zones[$provinceSlug])) {
            return max(0, (int) $zones[$provinceSlug]);
        }

        return max(0, (int) $this->settings->get('shop.shipping_flat_paisa', 15000));
    }

    public function reservationMinutes(): int
    {
        return max(1, (int) $this->settings->get('shop.reservation_minutes', 60));
    }

    public function returnWindowDays(): int
    {
        return max(0, (int) $this->settings->get('shop.return_window_days', 7));
    }

    public function earningSettlementDays(): int
    {
        return max(0, (int) $this->settings->get('shop.earning_settlement_days', 7));
    }
}
