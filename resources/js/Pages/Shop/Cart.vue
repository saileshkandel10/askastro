<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ShoppingCart, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatMoney } from '@/composables/consultations';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    cart: { type: Object, required: true },
    provinces: { type: Array, default: () => [] },
    enabled: { type: Boolean, default: true },
});
const { t, locale } = useI18n();
const page = usePage();
const isAuthed = computed(() => !!page.props.auth?.user);
const coupon = ref(props.cart.coupon_code || '');
const province = ref('');

function updateQuantity(line, quantity) {
    router.put('/shop/cart/items', { variant_id: line.variant_id, quantity }, { preserveScroll: true });
}
function removeLine(line) {
    router.delete(`/shop/cart/items/${line.variant_id}`, { preserveScroll: true });
}
function applyCoupon() {
    router.post('/shop/cart/coupon', { coupon_code: coupon.value }, { preserveScroll: true });
}
function quoteShipping() {
    router.get('/shop/cart', province.value ? { province: province.value } : {}, { preserveState: true, replace: true });
}
</script>

<template>
    <AppLayout>
        <Head :title="t('app.shop.cart')" />
        <main class="mx-auto w-full max-w-4xl px-4 py-10 sm:px-6">
            <PageHeader :title="t('app.shop.cart')" />
            <EmptyState v-if="cart.lines.length === 0" class="mt-8" :icon="ShoppingCart" :title="t('app.shop.cart_empty')" :body="t('app.shop.empty_body')" />
            <template v-else>
                <div class="mt-6 space-y-3">
                    <AppCard v-for="line in cart.lines" :key="line.variant_id" class="flex flex-wrap items-center gap-4">
                        <div class="min-w-0 flex-1">
                            <Link v-if="line.product_slug" :href="`/shop/${line.product_slug}`" class="font-semibold text-navy-900 hover:text-royal-800">{{ line.product_name }}</Link>
                            <span v-else class="font-semibold text-navy-900">{{ line.product_name }}</span>
                            <p class="text-xs text-navy-500">{{ line.variant_name || line.sku }}<span v-if="line.vendor_name"> · {{ line.vendor_name }}</span></p>
                            <AppBadge v-if="!line.is_available" tone="danger">{{ t('app.shop.out_of_stock') }}</AppBadge>
                        </div>
                        <span class="text-sm text-navy-600">{{ formatMoney(line.unit_price_paisa, 'NPR', locale) }}</span>
                        <input type="number" min="0" :max="line.available_quantity" :value="line.quantity"
                            class="min-h-11 w-20 rounded-control border border-navy-200 px-2 text-center"
                            :aria-label="t('app.shop.quantity')"
                            @change="updateQuantity(line, Number($event.target.value))" />
                        <span class="w-28 text-right font-semibold text-navy-900">{{ formatMoney(line.line_total_paisa, 'NPR', locale) }}</span>
                        <button type="button" @click="removeLine(line)" :aria-label="t('app.shop.remove')"
                            class="inline-flex min-h-11 w-11 items-center justify-center rounded-control border border-navy-200 hover:border-danger-500">
                            <Trash2 class="h-4 w-4 text-danger-600" aria-hidden="true" />
                        </button>
                    </AppCard>
                </div>

                <AppCard class="mt-6">
                    <form class="flex gap-2" @submit.prevent="applyCoupon">
                        <input v-model="coupon" :class="inputClass" :placeholder="t('app.shop.coupon_code')" />
                        <button type="submit" class="min-h-11 shrink-0 rounded-control border border-gold-500 px-4 font-semibold text-navy-900 hover:bg-gold-50">{{ t('app.shop.apply_coupon') }}</button>
                    </form>
                    <label class="mt-4 block text-sm font-medium text-navy-800">
                        {{ t('app.shop.province') }}
                        <select v-model="province" :class="[inputClass, 'mt-2']" @change="quoteShipping">
                            <option value="">{{ t('app.shop.province') }}</option>
                            <option v-for="p in provinces" :key="p.id" :value="p.slug">{{ p.name }}</option>
                        </select>
                    </label>
                    <dl class="mt-5 space-y-2 text-sm">
                        <div class="flex justify-between"><dt>{{ t('app.shop.subtotal') }}</dt><dd>{{ formatMoney(cart.subtotal_paisa, 'NPR', locale) }}</dd></div>
                        <div v-if="cart.discount_paisa" class="flex justify-between text-success-700"><dt>{{ t('app.shop.discount') }}</dt><dd>− {{ formatMoney(cart.discount_paisa, 'NPR', locale) }}</dd></div>
                        <div class="flex justify-between"><dt>{{ t('app.shop.shipping') }}</dt>
                            <dd>{{ cart.shipping_paisa === null ? '—' : cart.shipping_paisa === 0 ? t('app.shop.free') : formatMoney(cart.shipping_paisa, 'NPR', locale) }}</dd></div>
                        <div class="flex justify-between border-t border-navy-100 pt-2 text-base font-semibold text-navy-900">
                            <dt>{{ t('app.shop.total') }}</dt><dd>{{ formatMoney(cart.total_paisa, 'NPR', locale) }}</dd>
                        </div>
                    </dl>
                    <Link v-if="isAuthed && enabled" href="/shop/checkout"
                        class="mt-5 flex min-h-11 items-center justify-center rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">
                        {{ t('app.shop.proceed_checkout') }}
                    </Link>
                    <Link v-else-if="!isAuthed" href="/login"
                        class="mt-5 flex min-h-11 items-center justify-center rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">
                        {{ t('app.shop.login_to_checkout') }}
                    </Link>
                    <Link href="/shop" class="mt-3 block text-center text-sm font-medium text-royal-800">{{ t('app.shop.continue_shopping') }}</Link>
                </AppCard>
            </template>
        </main>
    </AppLayout>
</template>
