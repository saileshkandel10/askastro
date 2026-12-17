<script setup>
import { Head, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatMoney } from '@/composables/consultations';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    orders: { type: Array, default: () => [] },
    returns: { type: Array, default: () => [] },
    pagination: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const refundAmounts = reactive({});
const tracking = reactive({});
const statuses = ['pending_payment', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled', 'returned', 'refunded'];

function filterStatus(event) {
    router.get('/admin/shop/orders', event.target.value ? { status: event.target.value } : {}, { preserveState: true, replace: true });
}
function transitionSub(sub, action) {
    router.post(`/admin/shop/sub-orders/${sub.uuid}/transition`, {
        action,
        carrier: tracking[sub.uuid]?.carrier || null,
        tracking_number: tracking[sub.uuid]?.tracking_number || null,
        tracking_url: tracking[sub.uuid]?.tracking_url || null,
    }, { preserveScroll: true });
}
function cancelOrder(order) {
    router.post(`/admin/shop/orders/${order.uuid}/cancel`, {}, { preserveScroll: true });
}
function refundOrder(order) {
    router.post(`/admin/shop/orders/${order.uuid}/refund`, {
        amount_paisa: Number(refundAmounts[order.uuid] || 0),
        include_shipping: true,
        idempotency_key: `admin-ui-${order.uuid}-${Date.now()}`,
    }, { preserveScroll: true });
}
function collectCod(order) {
    router.post(`/admin/shop/orders/${order.uuid}/collect-cod`, {}, { preserveScroll: true });
}
function reviewReturn(ret, action) {
    router.post(`/admin/shop/returns/${ret.id}/review`, { action }, { preserveScroll: true });
}
</script>

<template>
    <AdminLayout active="shop-orders">
        <Head :title="t('app.shop.admin.orders')" />
        <PageHeader :title="t('app.shop.admin.orders')" />
        <select :value="filters.status || ''" :class="[inputClass, 'mt-5 max-w-xs']" @change="filterStatus">
            <option value="">{{ t('app.shop.sort_default') }}</option>
            <option v-for="s in statuses" :key="s" :value="s">{{ t(`app.shop.status.${s}`) }}</option>
        </select>

        <AppCard v-if="returns.length" class="mt-6">
            <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.shop.admin.returns') }}</h2>
            <ul class="mt-3 space-y-3 text-sm">
                <li v-for="ret in returns" :key="ret.id" class="flex flex-wrap items-center gap-2">
                    <span class="flex-1">{{ ret.order_reference }} — {{ ret.reason }}</span>
                    <AppBadge>{{ t(`app.shop.status.${ret.status}`) }}</AppBadge>
                    <button v-if="ret.status === 'requested'" type="button" @click="reviewReturn(ret, 'approve')" class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50">{{ t('app.shop.admin.approve') }}</button>
                    <button v-if="ret.status === 'requested'" type="button" @click="reviewReturn(ret, 'reject')" class="min-h-11 rounded-control border border-danger-300 px-4 font-medium text-danger-700">{{ t('app.shop.admin.reject') }}</button>
                    <button v-if="ret.status === 'approved'" type="button" @click="reviewReturn(ret, 'received')" class="min-h-11 rounded-control border border-gold-500 px-4 font-semibold">{{ t('app.shop.status.received') }}</button>
                </li>
            </ul>
        </AppCard>

        <div class="mt-6 space-y-3">
            <AppCard v-for="order in orders" :key="order.id">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold text-navy-900">{{ order.reference }}</span>
                    <AppBadge tone="gold">{{ t(`app.shop.status.${order.status}`) }}</AppBadge>
                    <AppBadge>{{ t(`app.shop.payment_status.${order.payment_status}`) }}</AppBadge>
                    <span class="text-sm text-navy-500">{{ order.customer?.name }} · {{ order.phone }} · {{ formatDateTime(order.created_at, locale) }}</span>
                    <span class="ml-auto font-display text-lg font-semibold">{{ formatMoney(order.total_paisa, 'NPR', locale) }}</span>
                </div>
                <p class="mt-1 text-sm text-navy-600">
                    {{ order.recipient_name }}, {{ t('app.shop.ward') }} {{ order.ward }}, {{ order.municipality }}, {{ order.district }}, {{ order.province }}
                    <span v-if="order.refunded_paisa">· {{ t('app.shop.refunded') }} {{ formatMoney(order.refunded_paisa, 'NPR', locale) }}</span>
                </p>
                <div v-for="sub in order.sub_orders" :key="sub.id" class="mt-3 rounded-control border border-navy-50 p-3">
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <span class="font-medium">{{ sub.vendor?.shop_name }}</span>
                        <AppBadge>{{ t(`app.shop.status.${sub.status}`) }}</AppBadge>
                        <span>{{ sub.items.map((i) => `${i.product_name} × ${i.quantity}`).join(', ') }}</span>
                        <span class="ml-auto">{{ formatMoney(sub.vendor_net_paisa ?? 0, 'NPR', locale) }}</span>
                    </div>
                    <div v-if="['confirmed', 'processing'].includes(sub.status)" class="mt-2 grid gap-2 sm:grid-cols-3">
                        <input v-model="(tracking[sub.uuid] = tracking[sub.uuid] || {}).carrier" :class="inputClass" :placeholder="t('app.shop.carrier')" />
                        <input v-model="tracking[sub.uuid].tracking_number" :class="inputClass" :placeholder="t('app.shop.tracking_number')" />
                        <input v-model="tracking[sub.uuid].tracking_url" :class="inputClass" :placeholder="t('app.shop.tracking_url')" />
                    </div>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button v-if="sub.status === 'confirmed'" type="button" @click="transitionSub(sub, 'processing')" class="min-h-11 rounded-control border border-navy-200 px-4 font-medium">{{ t('app.shop.vendor.mark_processing') }}</button>
                        <button v-if="['confirmed', 'processing'].includes(sub.status)" type="button" @click="transitionSub(sub, 'shipped')" class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50">{{ t('app.shop.vendor.mark_shipped') }}</button>
                        <button v-if="sub.status === 'shipped'" type="button" @click="transitionSub(sub, 'delivered')" class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50">{{ t('app.shop.vendor.mark_delivered') }}</button>
                        <button v-if="['confirmed', 'processing'].includes(sub.status)" type="button" @click="transitionSub(sub, 'cancel')" class="min-h-11 rounded-control border border-danger-300 px-4 font-medium text-danger-700">{{ t('app.shop.cancel_order') }}</button>
                    </div>
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <button v-if="['pending_payment', 'confirmed', 'processing'].includes(order.status)" type="button" @click="cancelOrder(order)"
                        class="min-h-11 rounded-control border border-danger-300 px-4 font-medium text-danger-700">{{ t('app.shop.cancel_order') }}</button>
                    <button v-if="order.payment_method === 'cod' && order.payment_status === 'cod_pending'" type="button" @click="collectCod(order)"
                        class="min-h-11 rounded-control border border-gold-500 px-4 font-semibold">{{ t('app.shop.vendor.collect_cod') }}</button>
                    <template v-if="['paid', 'cod_collected', 'partially_refunded'].includes(order.payment_status)">
                        <input v-model="refundAmounts[order.uuid]" type="number" min="1" :class="[inputClass, 'w-44']" :placeholder="t('app.shop.admin.refund_amount')" />
                        <button type="button" @click="refundOrder(order)" class="min-h-11 rounded-control border border-danger-300 px-4 font-medium text-danger-700">{{ t('app.shop.admin.refund') }}</button>
                    </template>
                </div>
            </AppCard>
        </div>
    </AdminLayout>
</template>
