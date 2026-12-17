<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatMoney } from '@/composables/consultations';
import { inputClass } from '@/composables/forms';
import { shopPost, submitInitiation } from '@/composables/shop';

const props = defineProps({
    cart: { type: Object, required: true },
    provinces: { type: Array, default: () => [] },
    wallet: { type: Object, default: () => ({}) },
    cod_enabled: { type: Boolean, default: true },
    gateway_providers: { type: Array, default: () => [] },
    enabled: { type: Boolean, default: true },
});
const { t, locale } = useI18n();
const error = ref('');
const busy = ref(false);
const form = reactive({
    recipient_name: '', phone: '', province: '', district: '', municipality: '',
    ward: '', street: '', delivery_note: '', payment_method: 'wallet',
    provider: props.gateway_providers[0] || '', coupon_code: props.cart.coupon_code || '',
    idempotency_key: `checkout-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`,
});
const walletTotal = computed(() => (props.wallet.available_paisa || 0) + (props.wallet.promo_paisa || 0));

async function placeOrder() {
    error.value = '';
    busy.value = true;
    try {
        const data = await shopPost('/shop/checkout', { ...form, provider: form.payment_method === 'gateway' ? form.provider : null });
        if (form.payment_method === 'gateway' && data.initiation) {
            submitInitiation(data.initiation, `/shop/orders/${data.order.uuid}`);
            return;
        }
        window.location.href = `/shop/orders/${data.order.uuid}`;
    } catch (e) {
        error.value = e.message;
        busy.value = false;
    }
}
</script>

<template>
    <AppLayout>
        <Head :title="t('app.shop.checkout')" />
        <main class="mx-auto w-full max-w-5xl px-4 py-10 sm:px-6">
            <PageHeader :title="t('app.shop.checkout')" />
            <p v-if="!enabled" class="mt-4 rounded-control bg-warning-50 px-4 py-3 text-sm text-warning-800">{{ t('app.shop.disabled_notice') }}</p>
            <p v-if="cart.lines.length === 0" class="mt-6 text-navy-700">
                {{ t('app.shop.cart_empty') }}
                <Link href="/shop" class="font-medium text-royal-800">{{ t('app.shop.continue_shopping') }}</Link>
            </p>
            <form v-else class="mt-6 grid gap-6 lg:grid-cols-5" @submit.prevent="placeOrder">
                <AppCard class="lg:col-span-3">
                    <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.shop.delivery_address') }}</h2>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        <label class="text-sm font-medium text-navy-800">{{ t('app.shop.recipient_name') }}
                            <input v-model="form.recipient_name" required :class="[inputClass, 'mt-1']" /></label>
                        <label class="text-sm font-medium text-navy-800">{{ t('app.shop.phone') }}
                            <input v-model="form.phone" required :class="[inputClass, 'mt-1']" /></label>
                        <label class="text-sm font-medium text-navy-800">{{ t('app.shop.province') }}
                            <select v-model="form.province" required :class="[inputClass, 'mt-1']">
                                <option value="" disabled>{{ t('app.shop.province') }}</option>
                                <option v-for="p in provinces" :key="p.id" :value="p.slug">{{ p.name }}</option>
                            </select></label>
                        <label class="text-sm font-medium text-navy-800">{{ t('app.shop.district') }}
                            <input v-model="form.district" required :class="[inputClass, 'mt-1']" /></label>
                        <label class="text-sm font-medium text-navy-800">{{ t('app.shop.municipality') }}
                            <input v-model="form.municipality" required :class="[inputClass, 'mt-1']" /></label>
                        <label class="text-sm font-medium text-navy-800">{{ t('app.shop.ward') }}
                            <input v-model="form.ward" required :class="[inputClass, 'mt-1']" /></label>
                        <label class="text-sm font-medium text-navy-800 sm:col-span-2">{{ t('app.shop.street') }}
                            <input v-model="form.street" :class="[inputClass, 'mt-1']" /></label>
                        <label class="text-sm font-medium text-navy-800 sm:col-span-2">{{ t('app.shop.delivery_note') }}
                            <input v-model="form.delivery_note" :class="[inputClass, 'mt-1']" /></label>
                    </div>

                    <h2 class="mt-8 font-display text-lg font-semibold text-navy-900">{{ t('app.shop.payment_method') }}</h2>
                    <div class="mt-3 space-y-2">
                        <label class="flex min-h-11 items-center gap-3 rounded-control border border-navy-200 px-4">
                            <input v-model="form.payment_method" type="radio" value="wallet" class="accent-gold-600" />
                            <span class="flex-1 text-sm font-medium">{{ t('app.shop.pay_wallet') }}</span>
                            <span class="text-sm text-navy-600">{{ t('app.shop.wallet_balance') }}: {{ formatMoney(walletTotal, 'NPR', locale) }}</span>
                        </label>
                        <label v-if="gateway_providers.length" class="flex min-h-11 items-center gap-3 rounded-control border border-navy-200 px-4">
                            <input v-model="form.payment_method" type="radio" value="gateway" class="accent-gold-600" />
                            <span class="flex-1 text-sm font-medium">{{ t('app.shop.pay_gateway') }}</span>
                            <select v-if="form.payment_method === 'gateway'" v-model="form.provider" :class="[inputClass, 'w-40']">
                                <option v-for="p in gateway_providers" :key="p" :value="p">{{ p }}</option>
                            </select>
                        </label>
                        <label v-if="cod_enabled" class="flex min-h-11 items-center gap-3 rounded-control border border-navy-200 px-4">
                            <input v-model="form.payment_method" type="radio" value="cod" class="accent-gold-600" />
                            <span class="text-sm font-medium">{{ t('app.shop.pay_cod') }}</span>
                        </label>
                    </div>
                    <p v-if="error" class="mt-4 rounded-control bg-danger-50 px-4 py-3 text-sm text-danger-700">{{ error }}</p>
                </AppCard>

                <AppCard class="h-fit lg:col-span-2">
                    <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.shop.order_summary') }}</h2>
                    <ul class="mt-4 space-y-2 text-sm">
                        <li v-for="line in cart.lines" :key="line.variant_id" class="flex justify-between gap-3">
                            <span>{{ line.product_name }} × {{ line.quantity }}</span>
                            <span>{{ formatMoney(line.line_total_paisa, 'NPR', locale) }}</span>
                        </li>
                    </ul>
                    <dl class="mt-4 space-y-2 border-t border-navy-100 pt-3 text-sm">
                        <div class="flex justify-between"><dt>{{ t('app.shop.subtotal') }}</dt><dd>{{ formatMoney(cart.subtotal_paisa, 'NPR', locale) }}</dd></div>
                        <div v-if="cart.discount_paisa" class="flex justify-between text-success-700"><dt>{{ t('app.shop.discount') }}</dt><dd>− {{ formatMoney(cart.discount_paisa, 'NPR', locale) }}</dd></div>
                        <div class="flex justify-between"><dt>{{ t('app.shop.total') }}</dt><dd class="font-semibold">{{ formatMoney(cart.subtotal_paisa - cart.discount_paisa, 'NPR', locale) }} + {{ t('app.shop.shipping') }}</dd></div>
                    </dl>
                    <button type="submit" :disabled="busy || !enabled"
                        class="mt-5 min-h-11 w-full rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800 disabled:opacity-50">
                        {{ t('app.shop.place_order') }}
                    </button>
                </AppCard>
            </form>
        </main>
    </AppLayout>
</template>
