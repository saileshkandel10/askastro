<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { BarChart3, Package, ShoppingBag, Trash2, Users, Wallet } from 'lucide-vue-next';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import { formatMoney } from '@/composables/consultations';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    reports: { type: Object, default: () => ({}) },
    categories: { type: Array, default: () => [] },
    coupons: { type: Array, default: () => [] },
    settings: { type: Object, default: () => ({}) },
    inventory: { type: Array, default: () => [] },
});
const { t, locale } = useI18n();
const settingsForm = reactive({ ...props.settings, shipping_zone_rates: JSON.stringify(props.settings.shipping_zone_rates || {}) });
const categoryForm = reactive({ name_en: '', name_ne: '', name_hi: '', commission_percent_bps: '', sort_order: 0, is_active: true });
const couponForm = reactive({
    code: '', type: 'percent', percent_bps: 1000, value_paisa: '', min_spend_paisa: 0,
    max_discount_paisa: '', usage_limit: '', per_user_limit: '', expires_at: '', is_active: true,
});

function saveSettings() {
    let zones = {};
    try { zones = JSON.parse(settingsForm.shipping_zone_rates || '{}'); } catch { zones = {}; }
    router.put('/admin/shop/settings', { ...settingsForm, shipping_zone_rates: zones }, { preserveScroll: true });
}
function saveCategory() {
    router.post('/admin/shop/categories', {
        ...categoryForm,
        commission_percent_bps: categoryForm.commission_percent_bps === '' ? null : Number(categoryForm.commission_percent_bps),
    }, { preserveScroll: true, onSuccess: () => Object.assign(categoryForm, { name_en: '', name_ne: '', name_hi: '', commission_percent_bps: '' }) });
}
function updateCategory(category, field, value) {
    router.put(`/admin/shop/categories/${category.id}`, {
        name_en: category.name_en, name_ne: category.name_ne, name_hi: category.name_hi,
        description_en: category.description_en, description_ne: category.description_ne, description_hi: category.description_hi,
        icon: category.icon, sort_order: category.sort_order, is_active: category.is_active,
        commission_percent_bps: category.commission_percent_bps,
        [field]: value,
    }, { preserveScroll: true });
}
function deleteCategory(category) {
    router.delete(`/admin/shop/categories/${category.id}`, { preserveScroll: true });
}
function saveCoupon() {
    router.post('/admin/shop/coupons', {
        ...couponForm,
        value_paisa: couponForm.value_paisa === '' ? null : Number(couponForm.value_paisa),
        max_discount_paisa: couponForm.max_discount_paisa === '' ? null : Number(couponForm.max_discount_paisa),
        usage_limit: couponForm.usage_limit === '' ? null : Number(couponForm.usage_limit),
        per_user_limit: couponForm.per_user_limit === '' ? null : Number(couponForm.per_user_limit),
        expires_at: couponForm.expires_at || null,
    }, { preserveScroll: true });
}
function deleteCoupon(coupon) {
    router.delete(`/admin/shop/coupons/${coupon.id}`, { preserveScroll: true });
}
</script>

<template>
    <AdminLayout active="shop">
        <Head :title="t('app.shop.admin.title')" />
        <PageHeader :title="t('app.shop.admin.title')" />
        <nav class="mt-4 flex flex-wrap gap-2">
            <Link href="/admin/shop/vendors" class="min-h-11 rounded-control border border-navy-200 px-4 py-2.5 font-medium hover:border-gold-500">{{ t('app.shop.admin.vendors') }}</Link>
            <Link href="/admin/shop/products" class="min-h-11 rounded-control border border-navy-200 px-4 py-2.5 font-medium hover:border-gold-500">{{ t('app.shop.admin.products') }}</Link>
            <Link href="/admin/shop/orders" class="min-h-11 rounded-control border border-navy-200 px-4 py-2.5 font-medium hover:border-gold-500">{{ t('app.shop.admin.orders') }}</Link>
        </nav>

        <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard :label="t('app.shop.admin.orders')" :value="reports.orders_total" :icon="ShoppingBag" />
            <StatCard :label="t('app.shop.admin.gross')" :value="formatMoney(reports.gross_paisa || 0, 'NPR', locale)" :icon="Wallet" />
            <StatCard :label="t('app.shop.admin.commission')" :value="formatMoney(reports.commission_paisa || 0, 'NPR', locale)" :icon="BarChart3" />
            <StatCard :label="t('app.shop.admin.vendors')" :value="`${reports.vendors_approved} / ${reports.vendors_pending}`" :icon="Users" />
            <StatCard :label="t('app.shop.admin.products')" :value="`${reports.products_published} / ${reports.products_pending}`" :icon="Package" />
            <StatCard :label="t('app.shop.status.pending_payment')" :value="reports.orders_pending_payment" :icon="ShoppingBag" />
            <StatCard :label="t('app.shop.admin.returns')" :value="reports.returns_requested" :icon="Package" />
            <StatCard :label="t('app.shop.low_stock')" :value="reports.low_stock_variants" :icon="Package" />
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <AppCard>
                <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.shop.admin.settings') }}</h2>
                <form class="mt-4 grid gap-3 sm:grid-cols-2" @submit.prevent="saveSettings">
                    <label class="flex items-center gap-2 text-sm"><input v-model="settingsForm.enabled" type="checkbox" class="h-4 w-4 accent-gold-600" />{{ t('app.shop.admin.shop_enabled') }}</label>
                    <label class="flex items-center gap-2 text-sm"><input v-model="settingsForm.cod_enabled" type="checkbox" class="h-4 w-4 accent-gold-600" />{{ t('app.shop.admin.cod_enabled') }}</label>
                    <label class="text-sm font-medium">{{ t('app.shop.admin.commission_percent') }}
                        <input v-model.number="settingsForm.commission_percent" type="number" step="0.01" min="0" max="100" :class="[inputClass, 'mt-1']" /></label>
                    <label class="text-sm font-medium">{{ t('app.shop.admin.shipping_flat') }}
                        <input v-model.number="settingsForm.shipping_flat_paisa" type="number" min="0" :class="[inputClass, 'mt-1']" /></label>
                    <label class="text-sm font-medium">{{ t('app.shop.admin.shipping_free_above') }}
                        <input v-model.number="settingsForm.shipping_free_above_paisa" type="number" min="0" :class="[inputClass, 'mt-1']" /></label>
                    <label class="text-sm font-medium">Zone rates JSON
                        <input v-model="settingsForm.shipping_zone_rates" :class="[inputClass, 'mt-1']" placeholder='{"bagmati":10000}' /></label>
                    <button type="submit" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 sm:col-span-2">{{ t('app.shop.admin.save') }}</button>
                </form>
            </AppCard>

            <AppCard>
                <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.shop.admin.categories') }}</h2>
                <ul class="mt-3 space-y-2 text-sm">
                    <li v-for="category in categories" :key="category.id" class="flex flex-wrap items-center gap-2">
                        <span class="flex-1 font-medium">{{ category.name }} <span class="text-navy-400">({{ category.slug }} · {{ category.products_count ?? 0 }})</span></span>
                        <input type="number" min="0" max="10000" :value="category.commission_percent_bps ?? ''"
                            class="min-h-11 w-28 rounded-control border border-navy-200 px-2" :placeholder="t('app.shop.admin.commission_bps')"
                            @change="updateCategory(category, 'commission_percent_bps', $event.target.value === '' ? null : Number($event.target.value))" />
                        <label class="flex items-center gap-1"><input type="checkbox" :checked="category.is_active" class="h-4 w-4 accent-gold-600"
                            @change="updateCategory(category, 'is_active', $event.target.checked)" />{{ t('app.shop.in_stock') }}</label>
                        <button type="button" @click="deleteCategory(category)" :aria-label="t('app.shop.remove')"
                            class="inline-flex min-h-11 w-11 items-center justify-center rounded-control border border-navy-200 hover:border-danger-500">
                            <Trash2 class="h-4 w-4 text-danger-600" aria-hidden="true" />
                        </button>
                    </li>
                </ul>
                <form class="mt-4 grid gap-2 sm:grid-cols-3" @submit.prevent="saveCategory">
                    <input v-model="categoryForm.name_en" required :class="inputClass" placeholder="Name (EN)" />
                    <input v-model="categoryForm.name_ne" :class="inputClass" placeholder="नाम (नेपाली)" />
                    <input v-model="categoryForm.name_hi" :class="inputClass" placeholder="नाम (हिन्दी)" />
                    <button type="submit" class="min-h-11 rounded-control border border-gold-500 px-4 font-semibold hover:bg-gold-50 sm:col-span-3">{{ t('app.shop.admin.add_category') }}</button>
                </form>
            </AppCard>

            <AppCard>
                <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.shop.admin.coupons') }}</h2>
                <ul class="mt-3 space-y-2 text-sm">
                    <li v-for="coupon in coupons" :key="coupon.id" class="flex flex-wrap items-center gap-2">
                        <span class="flex-1 font-medium">{{ coupon.code }}
                            <span class="text-navy-500">{{ coupon.type === 'percent' ? `${coupon.percent_bps / 100}%` : formatMoney(coupon.value_paisa, 'NPR', locale) }}
                            · {{ coupon.used_count }}{{ coupon.usage_limit ? `/${coupon.usage_limit}` : '' }}</span>
                        </span>
                        <AppBadge :tone="coupon.is_active ? 'success' : 'danger'">{{ coupon.is_active ? t('app.shop.in_stock') : t('app.shop.out_of_stock') }}</AppBadge>
                        <button type="button" @click="deleteCoupon(coupon)" :aria-label="t('app.shop.remove')"
                            class="inline-flex min-h-11 w-11 items-center justify-center rounded-control border border-navy-200 hover:border-danger-500">
                            <Trash2 class="h-4 w-4 text-danger-600" aria-hidden="true" />
                        </button>
                    </li>
                </ul>
                <form class="mt-4 grid gap-2 sm:grid-cols-3" @submit.prevent="saveCoupon">
                    <input v-model="couponForm.code" required :class="inputClass" :placeholder="t('app.shop.coupon_code')" />
                    <select v-model="couponForm.type" :class="inputClass">
                        <option value="percent">percent</option><option value="fixed">fixed</option>
                    </select>
                    <input v-if="couponForm.type === 'percent'" v-model.number="couponForm.percent_bps" type="number" min="1" max="10000" :class="inputClass" placeholder="bps (1000 = 10%)" />
                    <input v-else v-model="couponForm.value_paisa" type="number" min="1" :class="inputClass" placeholder="value paisa" />
                    <input v-model.number="couponForm.min_spend_paisa" type="number" min="0" :class="inputClass" placeholder="min spend paisa" />
                    <input v-model="couponForm.usage_limit" type="number" min="1" :class="inputClass" placeholder="usage limit" />
                    <input v-model="couponForm.expires_at" type="datetime-local" :class="inputClass" />
                    <button type="submit" class="min-h-11 rounded-control border border-gold-500 px-4 font-semibold hover:bg-gold-50 sm:col-span-3">{{ t('app.shop.admin.add_coupon') }}</button>
                </form>
            </AppCard>

            <AppCard>
                <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.shop.admin.inventory') }}</h2>
                <div class="mt-3 max-h-96 overflow-auto">
                    <table class="w-full text-left text-sm">
                        <thead><tr class="text-navy-500">
                            <th class="py-1 pr-2">SKU</th><th class="py-1 pr-2">{{ t('app.shop.vendor.stock') }}</th>
                            <th class="py-1 pr-2">{{ t('app.shop.vendor.reserved') }}</th><th class="py-1">{{ t('app.shop.vendor.available_stock') }}</th>
                        </tr></thead>
                        <tbody>
                            <tr v-for="row in inventory" :key="row.variant_id" class="border-t border-navy-50">
                                <td class="py-2 pr-2">{{ row.sku }}<span class="block text-xs text-navy-400">{{ row.product_name }} · {{ row.vendor_name }}</span></td>
                                <td class="py-2 pr-2">{{ row.stock_quantity }}</td>
                                <td class="py-2 pr-2">{{ row.reserved_quantity }}
                                    <AppBadge v-if="!row.reserved_matches" tone="danger">{{ row.active_reservations }}</AppBadge></td>
                                <td class="py-2">{{ row.available_quantity }}
                                    <AppBadge v-if="row.is_low_stock" tone="danger">{{ t('app.shop.low_stock') }}</AppBadge></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </AppCard>
        </div>
    </AdminLayout>
</template>
