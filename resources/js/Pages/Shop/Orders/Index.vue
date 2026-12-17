<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { Package } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatMoney } from '@/composables/consultations';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    orders: { type: Array, default: () => [] },
    pagination: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const statuses = ['pending_payment', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled', 'returned', 'refunded'];
function filterStatus(event) {
    router.get('/shop/orders', event.target.value ? { status: event.target.value } : {}, { preserveState: true, replace: true });
}
</script>

<template>
    <CustomerLayout active="shop-orders">
        <Head :title="t('app.shop.orders_title')" />
        <PageHeader :title="t('app.shop.orders_title')" />
        <select :value="filters.status || ''" :class="[inputClass, 'mt-5 max-w-xs']" @change="filterStatus">
            <option value="">{{ t('app.shop.sort_default') }}</option>
            <option v-for="s in statuses" :key="s" :value="s">{{ t(`app.shop.status.${s}`) }}</option>
        </select>
        <EmptyState v-if="orders.length === 0" class="mt-8" :icon="Package" :title="t('app.shop.orders_title')" :body="t('app.shop.orders_empty')" />
        <div v-else class="mt-6 space-y-3">
            <AppCard v-for="order in orders" :key="order.id">
                <Link :href="`/shop/orders/${order.uuid}`" class="flex flex-wrap items-center gap-3">
                    <span class="font-semibold text-navy-900">{{ order.reference }}</span>
                    <AppBadge tone="gold">{{ t(`app.shop.status.${order.status}`) }}</AppBadge>
                    <AppBadge>{{ t(`app.shop.payment_status.${order.payment_status}`) }}</AppBadge>
                    <span class="text-sm text-navy-500">{{ formatDateTime(order.created_at, locale) }}</span>
                    <span class="ml-auto font-display text-lg font-semibold text-navy-900">{{ formatMoney(order.total_paisa, order.currency, locale) }}</span>
                </Link>
                <p class="mt-2 text-sm text-navy-600">
                    {{ order.items.map((i) => `${i.product_name} × ${i.quantity}`).join(', ') }}
                </p>
            </AppCard>
        </div>
    </CustomerLayout>
</template>
