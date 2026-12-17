<script setup>
import { Head, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatMoney } from '@/composables/consultations';
import { formatDateTime, inputClass } from '@/composables/forms';
import { shopPost, submitInitiation } from '@/composables/shop';

const props = defineProps({
    order: { type: Object, required: true },
    wallet: { type: Object, default: () => ({}) },
    gateway_providers: { type: Array, default: () => [] },
});
const { t, locale } = useI18n();
const error = ref('');
const busy = ref(false);
const payMethod = ref('wallet');
const provider = ref(props.gateway_providers[0] || '');
const returnForm = reactive({ reason: '', quantities: {} });
const canCancel = computed(() => ['pending_payment', 'confirmed'].includes(props.order.status));
const canReturn = computed(() => props.order.status === 'delivered');

async function pay() {
    error.value = '';
    busy.value = true;
    try {
        const data = await shopPost(`/shop/orders/${props.order.uuid}/pay`, {
            method: payMethod.value,
            provider: payMethod.value === 'gateway' ? provider.value : null,
        });
        if (payMethod.value === 'gateway' && data.initiation) {
            submitInitiation(data.initiation, `/shop/orders/${props.order.uuid}`);
            return;
        }
        router.reload();
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
function cancel() {
    router.post(`/shop/orders/${props.order.uuid}/cancel`, {}, { preserveScroll: true });
}
function requestReturn() {
    const items = Object.entries(returnForm.quantities)
        .filter(([, q]) => Number(q) > 0)
        .map(([id, q]) => ({ order_item_id: Number(id), quantity: Number(q) }));
    router.post(`/shop/orders/${props.order.uuid}/return`, { reason: returnForm.reason, items }, { preserveScroll: true });
}
</script>

<template>
    <CustomerLayout active="shop-orders">
        <Head :title="order.reference" />
        <PageHeader :title="t('app.shop.order_reference', { reference: order.reference })" />
        <div class="mt-3 flex flex-wrap gap-2">
            <AppBadge tone="gold">{{ t(`app.shop.status.${order.status}`) }}</AppBadge>
            <AppBadge>{{ t(`app.shop.payment_status.${order.payment_status}`) }}</AppBadge>
            <span class="text-sm text-navy-500">{{ formatDateTime(order.created_at, locale) }}</span>
        </div>
        <p v-if="error" class="mt-4 rounded-control bg-danger-50 px-4 py-3 text-sm text-danger-700">{{ error }}</p>

        <div class="mt-6 grid gap-6 lg:grid-cols-5">
            <div class="space-y-6 lg:col-span-3">
                <AppCard v-for="sub in order.sub_orders" :key="sub.id">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="font-display text-lg font-semibold text-navy-900">{{ sub.vendor?.shop_name || sub.reference }}</h2>
                        <AppBadge>{{ t(`app.shop.status.${sub.status}`) }}</AppBadge>
                    </div>
                    <p v-if="sub.tracking_number" class="mt-2 text-sm text-navy-600">
                        {{ t('app.shop.tracking') }}: {{ sub.carrier }} {{ sub.tracking_number }}
                        <a v-if="sub.tracking_url" :href="sub.tracking_url" target="_blank" rel="noopener" class="text-royal-800 underline">{{ sub.tracking_url }}</a>
                    </p>
                    <ul class="mt-4 divide-y divide-navy-50 text-sm">
                        <li v-for="item in sub.items" :key="item.id" class="flex flex-wrap items-center gap-3 py-3">
                            <span class="flex-1">{{ item.product_name }}<span v-if="item.variant_name" class="text-navy-500"> · {{ item.variant_name }}</span> × {{ item.quantity }}</span>
                            <span v-if="item.refunded_quantity" class="text-success-700">{{ t('app.shop.refunded') }} × {{ item.refunded_quantity }}</span>
                            <span class="font-medium">{{ formatMoney(item.line_total_paisa - item.discount_paisa, 'NPR', locale) }}</span>
                            <input v-if="canReturn" v-model.number="returnForm.quantities[item.id]" type="number" min="0"
                                :max="item.quantity - item.refunded_quantity"
                                class="min-h-11 w-20 rounded-control border border-navy-200 px-2 text-center"
                                :aria-label="t('app.shop.quantity')" />
                        </li>
                    </ul>
                </AppCard>

                <AppCard v-if="canReturn">
                    <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.shop.request_return') }}</h2>
                    <textarea v-model="returnForm.reason" :class="[inputClass, 'mt-3']" rows="3" :placeholder="t('app.shop.return_reason')" />
                    <button type="button" @click="requestReturn"
                        class="mt-3 min-h-11 rounded-control border border-gold-500 px-5 font-semibold text-navy-900 hover:bg-gold-50">
                        {{ t('app.shop.request_return') }}
                    </button>
                    <ul v-if="order.returns?.length" class="mt-4 space-y-1 text-sm text-navy-600">
                        <li v-for="r in order.returns" :key="r.id">
                            {{ t(`app.shop.status.${r.status}`) }} — {{ r.reason }}
                            <span v-if="r.refund_paisa">· {{ formatMoney(r.refund_paisa, 'NPR', locale) }}</span>
                        </li>
                    </ul>
                </AppCard>
            </div>

            <div class="space-y-6 lg:col-span-2">
                <AppCard>
                    <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.shop.order_summary') }}</h2>
                    <dl class="mt-4 space-y-2 text-sm">
                        <div class="flex justify-between"><dt>{{ t('app.shop.subtotal') }}</dt><dd>{{ formatMoney(order.subtotal_paisa, 'NPR', locale) }}</dd></div>
                        <div v-if="order.discount_paisa" class="flex justify-between text-success-700"><dt>{{ t('app.shop.discount') }}</dt><dd>− {{ formatMoney(order.discount_paisa, 'NPR', locale) }}</dd></div>
                        <div class="flex justify-between"><dt>{{ t('app.shop.shipping') }}</dt><dd>{{ order.shipping_paisa === 0 ? t('app.shop.free') : formatMoney(order.shipping_paisa, 'NPR', locale) }}</dd></div>
                        <div class="flex justify-between border-t border-navy-100 pt-2 font-semibold"><dt>{{ t('app.shop.total') }}</dt><dd>{{ formatMoney(order.total_paisa, 'NPR', locale) }}</dd></div>
                        <div v-if="order.refunded_paisa" class="flex justify-between text-success-700"><dt>{{ t('app.shop.refunded') }}</dt><dd>{{ formatMoney(order.refunded_paisa, 'NPR', locale) }}</dd></div>
                    </dl>
                    <p class="mt-4 text-sm text-navy-600">
                        {{ order.recipient_name }} · {{ order.phone }}<br />
                        {{ order.street ? order.street + ', ' : '' }}{{ t('app.shop.ward') }} {{ order.ward }}, {{ order.municipality }}, {{ order.district }}, {{ order.province }}
                    </p>
                    <a v-if="order.invoice" :href="`/shop/orders/${order.uuid}/invoice`"
                        class="mt-4 inline-flex min-h-11 items-center rounded-control border border-navy-200 px-4 font-medium text-navy-900 hover:border-gold-500">
                        {{ t('app.shop.download_invoice') }} ({{ order.invoice.number }})
                    </a>
                </AppCard>

                <AppCard v-if="order.status === 'pending_payment'">
                    <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.shop.pay_now') }}</h2>
                    <div class="mt-3 space-y-2">
                        <label class="flex min-h-11 items-center gap-3 rounded-control border border-navy-200 px-4">
                            <input v-model="payMethod" type="radio" value="wallet" class="accent-gold-600" />
                            <span class="flex-1 text-sm font-medium">{{ t('app.shop.pay_wallet') }}</span>
                            <span class="text-sm text-navy-600">{{ formatMoney((wallet.available_paisa || 0) + (wallet.promo_paisa || 0), 'NPR', locale) }}</span>
                        </label>
                        <label v-if="gateway_providers.length" class="flex min-h-11 items-center gap-3 rounded-control border border-navy-200 px-4">
                            <input v-model="payMethod" type="radio" value="gateway" class="accent-gold-600" />
                            <span class="flex-1 text-sm font-medium">{{ t('app.shop.pay_gateway') }}</span>
                            <select v-if="payMethod === 'gateway'" v-model="provider" :class="[inputClass, 'w-36']">
                                <option v-for="p in gateway_providers" :key="p" :value="p">{{ p }}</option>
                            </select>
                        </label>
                    </div>
                    <button type="button" :disabled="busy" @click="pay"
                        class="mt-4 min-h-11 w-full rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800 disabled:opacity-50">
                        {{ t('app.shop.pay_now') }}
                    </button>
                </AppCard>

                <button v-if="canCancel" type="button" @click="cancel"
                    class="min-h-11 w-full rounded-control border border-danger-300 px-5 font-semibold text-danger-700 hover:bg-danger-50">
                    {{ t('app.shop.cancel_order') }}
                </button>

                <AppCard v-if="order.events?.length">
                    <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.shop.timeline') }}</h2>
                    <ol class="mt-3 space-y-2 text-sm text-navy-600">
                        <li v-for="(event, i) in order.events" :key="i">
                            <span class="font-medium text-navy-800">{{ t(`app.shop.status.${event.to_status}`, event.to_status) }}</span>
                            <span v-if="event.note"> · {{ event.note }}</span>
                            <span class="block text-xs text-navy-400">{{ formatDateTime(event.created_at, locale) }}</span>
                        </li>
                    </ol>
                </AppCard>
            </div>
        </div>
    </CustomerLayout>
</template>
