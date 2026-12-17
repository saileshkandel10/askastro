<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { Package, Plus, Trash2, Wallet } from 'lucide-vue-next';
import { reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import { formatMoney } from '@/composables/consultations';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    vendor: { type: Object, required: true },
    products: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
    sub_orders: { type: Array, default: () => [] },
    wallet: { type: Object, default: () => ({}) },
    earnings: { type: Array, default: () => [] },
    stats: { type: Object, default: () => ({}) },
    payout_methods: { type: Array, default: () => [] },
    withdrawals: { type: Array, default: () => [] },
    min_withdrawal_paisa: { type: Number, default: 50000 },
});
const { t, locale } = useI18n();
const tab = ref('products');
const editingId = ref(null);
const imageFiles = reactive({});

function blankVariant() {
    return { sku: '', name_en: '', price_paisa: 0, compare_price_paisa: '', stock_quantity: 0, low_stock_threshold: 5, is_active: true };
}
const productForm = reactive({
    category_id: props.categories[0]?.id || '', name_en: '', name_ne: '', name_hi: '',
    description_en: '', description_ne: '', description_hi: '',
    disclaimer_en: '', disclaimer_ne: '', disclaimer_hi: '',
    seo_title: '', seo_description: '', variants: [blankVariant()],
});
function editProduct(product) {
    editingId.value = product.id;
    Object.assign(productForm, {
        category_id: product.category_id, name_en: product.name_en || '', name_ne: product.name_ne || '',
        name_hi: product.name_hi || '', description_en: product.description_en || '',
        description_ne: product.description_ne || '', description_hi: product.description_hi || '',
        disclaimer_en: product.disclaimer_en || '', disclaimer_ne: product.disclaimer_ne || '',
        disclaimer_hi: product.disclaimer_hi || '', seo_title: product.seo_title || '',
        seo_description: product.seo_description || '',
        variants: product.variants.map((v) => ({
            id: v.id, sku: v.sku, name_en: v.name_en || '', price_paisa: v.price_paisa,
            compare_price_paisa: v.compare_price_paisa ?? '', stock_quantity: v.stock_quantity,
            low_stock_threshold: v.low_stock_threshold, is_active: v.is_active,
        })),
    });
    tab.value = 'product-form';
}
function newProduct() {
    editingId.value = null;
    Object.assign(productForm, {
        category_id: props.categories[0]?.id || '', name_en: '', name_ne: '', name_hi: '',
        description_en: '', description_ne: '', description_hi: '',
        disclaimer_en: '', disclaimer_ne: '', disclaimer_hi: '', seo_title: '', seo_description: '',
        variants: [blankVariant()],
    });
    tab.value = 'product-form';
}
function saveProduct() {
    const payload = { ...productForm };
    if (editingId.value) {
        router.put(`/shop/vendor/products/${editingId.value}`, payload, { preserveScroll: true, onSuccess: () => { tab.value = 'products'; } });
    } else {
        router.post('/shop/vendor/products', payload, { preserveScroll: true, onSuccess: () => { tab.value = 'products'; } });
    }
}
function transitionProduct(product, action) {
    router.post(`/shop/vendor/products/${product.id}/transition`, { action }, { preserveScroll: true });
}
function uploadImage(product) {
    const file = imageFiles[product.id];
    if (!file) return;
    router.post(`/shop/vendor/products/${product.id}/images`, { image: file }, { forceFormData: true, preserveScroll: true });
}
function deleteImage(product, image) {
    router.delete(`/shop/vendor/products/${product.id}/images/${image.id}`, { preserveScroll: true });
}
function adjustStock(variant, event) {
    router.put(`/shop/vendor/variants/${variant.id}/inventory`, { stock_quantity: Number(event.target.value) }, { preserveScroll: true });
}
const tracking = reactive({});
function transitionSubOrder(sub, action) {
    router.post(`/shop/vendor/sub-orders/${sub.uuid}/transition`, {
        action,
        carrier: tracking[sub.uuid]?.carrier || null,
        tracking_number: tracking[sub.uuid]?.tracking_number || null,
        tracking_url: tracking[sub.uuid]?.tracking_url || null,
    }, { preserveScroll: true });
}
const payoutForm = reactive({ type: 'bank', account_name: '', account_number: '', bank_name: '', is_default: true });
const withdrawAmount = ref('');
function savePayoutMethod() {
    router.post('/shop/vendor/payout-methods', { ...payoutForm }, { preserveScroll: true });
}
function withdraw() {
    router.post('/shop/vendor/withdraw', {
        amount_paisa: Math.round(Number(withdrawAmount.value) * 100),
        idempotency_key: `shop-withdraw-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
    }, { preserveScroll: true });
}
function collectCod(sub) {
    router.post(`/shop/vendor/sub-orders/${sub.uuid}/collect-cod`, {}, { preserveScroll: true });
}
</script>

<template>
    <CustomerLayout active="shop-vendor">
        <Head :title="t('app.shop.vendor.dashboard')" />
        <PageHeader :title="vendor.shop_name || t('app.shop.vendor.dashboard')" :subtitle="t('app.shop.vendor.dashboard')" />

        <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard :label="t('app.shop.vendor.products')" :value="stats.products" :icon="Package" />
            <StatCard :label="t('app.shop.status.published')" :value="stats.published" :icon="Package" />
            <StatCard :label="t('app.shop.vendor.orders')" :value="stats.pending_orders" :icon="Package" />
            <StatCard :label="t('app.shop.vendor.available_balance')" :value="formatMoney(wallet.available_paisa || 0, 'NPR', locale)" :icon="Wallet" />
        </div>

        <nav class="mt-6 flex flex-wrap gap-2">
            <button v-for="key in ['products', 'orders', 'earnings', 'inventory']" :key="key" type="button" @click="tab = key"
                class="min-h-11 rounded-control px-4 font-medium"
                :class="tab === key ? 'bg-navy-900 text-ivory-50' : 'border border-navy-200 text-navy-800 hover:border-gold-500'">
                {{ t(`app.shop.vendor.${key}`) }}
            </button>
            <button type="button" @click="newProduct"
                class="inline-flex min-h-11 items-center gap-1 rounded-control border border-gold-500 px-4 font-semibold text-navy-900 hover:bg-gold-50">
                <Plus class="h-4 w-4" aria-hidden="true" />{{ t('app.shop.vendor.add_product') }}
            </button>
        </nav>

        <!-- Products -->
        <div v-if="tab === 'products'" class="mt-6 space-y-3">
            <EmptyState v-if="products.length === 0" :icon="Package" :title="t('app.shop.vendor.products')" :body="t('app.shop.vendor.no_products')" />
            <AppCard v-for="product in products" :key="product.id">
                <div class="flex flex-wrap items-center gap-3">
                    <img v-if="product.images?.length" :src="product.images[0].url" :alt="product.name" class="h-14 w-16 rounded-control object-cover"  loading="lazy" decoding="async" />
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-navy-900">{{ product.name }}</p>
                        <p class="text-xs text-navy-500">{{ product.category?.name }} · {{ product.variants.map((v) => v.sku).join(', ') }}</p>
                        <p v-if="product.moderation_reason" class="text-xs text-danger-700">{{ product.moderation_reason }}</p>
                    </div>
                    <AppBadge tone="gold">{{ t(`app.shop.status.${product.status}`) }}</AppBadge>
                    <span class="font-medium">{{ formatMoney(product.min_price_paisa ?? 0, 'NPR', locale) }}</span>
                </div>
                <div class="mt-3 flex flex-wrap gap-2">
                    <button type="button" @click="editProduct(product)" class="min-h-11 rounded-control border border-navy-200 px-4 font-medium hover:border-gold-500">{{ t('app.shop.vendor.edit_product') }}</button>
                    <button v-if="['draft', 'rejected'].includes(product.status)" type="button" @click="transitionProduct(product, 'submit')"
                        class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50">{{ t('app.shop.vendor.submit_product') }}</button>
                    <button v-if="product.status === 'approved'" type="button" @click="transitionProduct(product, 'publish')"
                        class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50">{{ t('app.shop.vendor.publish_product') }}</button>
                    <button v-if="product.status !== 'archived'" type="button" @click="transitionProduct(product, 'archive')"
                        class="min-h-11 rounded-control border border-navy-200 px-4 font-medium">{{ t('app.shop.vendor.archive_product') }}</button>
                    <button v-else type="button" @click="transitionProduct(product, 'unarchive')"
                        class="min-h-11 rounded-control border border-navy-200 px-4 font-medium">{{ t('app.shop.vendor.unarchive_product') }}</button>
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <span v-for="image in product.images" :key="image.id" class="relative">
                        <img :src="image.url" :alt="image.alt || product.name" class="h-14 w-16 rounded-control object-cover"  loading="lazy" decoding="async" />
                        <button type="button" @click="deleteImage(product, image)" :aria-label="t('app.shop.remove')"
                            class="absolute -right-2 -top-2 rounded-full bg-white p-1 shadow ring-1 ring-navy-100">
                            <Trash2 class="h-3.5 w-3.5 text-danger-600" aria-hidden="true" />
                        </button>
                    </span>
                    <input type="file" accept=".jpg,.jpeg,.png,.webp" class="text-sm" @change="imageFiles[product.id] = $event.target.files[0]" />
                    <button type="button" @click="uploadImage(product)" class="min-h-11 rounded-control border border-gold-500 px-4 font-medium hover:bg-gold-50">
                        {{ t('app.shop.vendor.upload_image') }}
                    </button>
                </div>
            </AppCard>
        </div>

        <!-- Product form -->
        <AppCard v-if="tab === 'product-form'" class="mt-6">
            <h2 class="font-display text-lg font-semibold text-navy-900">{{ editingId ? t('app.shop.vendor.edit_product') : t('app.shop.vendor.add_product') }}</h2>
            <form class="mt-4 grid gap-3 sm:grid-cols-2" @submit.prevent="saveProduct">
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.vendor.category') }}
                    <select v-model="productForm.category_id" required :class="[inputClass, 'mt-1']">
                        <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select></label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.vendor.product_name') }} (EN)
                    <input v-model="productForm.name_en" required :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.vendor.product_name') }} (नेपाली)
                    <input v-model="productForm.name_ne" :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.vendor.product_name') }} (हिन्दी)
                    <input v-model="productForm.name_hi" :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800 sm:col-span-2">{{ t('app.shop.vendor.description') }} (EN)
                    <textarea v-model="productForm.description_en" rows="3" :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.vendor.description') }} (नेपाली)
                    <textarea v-model="productForm.description_ne" rows="2" :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.vendor.description') }} (हिन्दी)
                    <textarea v-model="productForm.description_hi" rows="2" :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800 sm:col-span-2">{{ t('app.shop.disclaimer') }} (EN)
                    <textarea v-model="productForm.disclaimer_en" rows="2" :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.disclaimer') }} (नेपाली)
                    <textarea v-model="productForm.disclaimer_ne" rows="2" :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800">{{ t('app.shop.disclaimer') }} (हिन्दी)
                    <textarea v-model="productForm.disclaimer_hi" rows="2" :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800">SEO title
                    <input v-model="productForm.seo_title" :class="[inputClass, 'mt-1']" /></label>
                <label class="text-sm font-medium text-navy-800">SEO description
                    <input v-model="productForm.seo_description" :class="[inputClass, 'mt-1']" /></label>

                <div class="sm:col-span-2">
                    <h3 class="text-sm font-semibold text-navy-900">{{ t('app.shop.vendor.variants') }}</h3>
                    <div v-for="(variant, i) in productForm.variants" :key="i" class="mt-3 grid gap-2 rounded-control border border-navy-100 p-3 sm:grid-cols-3">
                        <label class="text-xs font-medium text-navy-700">{{ t('app.shop.vendor.sku') }}
                            <input v-model="variant.sku" required :class="[inputClass, 'mt-1']" /></label>
                        <label class="text-xs font-medium text-navy-700">{{ t('app.shop.vendor.variant_name') }}
                            <input v-model="variant.name_en" :class="[inputClass, 'mt-1']" /></label>
                        <label class="text-xs font-medium text-navy-700">{{ t('app.shop.vendor.price_paisa') }}
                            <input v-model.number="variant.price_paisa" type="number" min="0" required :class="[inputClass, 'mt-1']" /></label>
                        <label class="text-xs font-medium text-navy-700">{{ t('app.shop.vendor.compare_price_paisa') }}
                            <input v-model="variant.compare_price_paisa" type="number" min="0" :class="[inputClass, 'mt-1']" /></label>
                        <label class="text-xs font-medium text-navy-700">{{ t('app.shop.vendor.stock') }}
                            <input v-model.number="variant.stock_quantity" type="number" min="0" :class="[inputClass, 'mt-1']" /></label>
                        <label class="flex items-center gap-2 text-xs font-medium text-navy-700">
                            <input v-model="variant.is_active" type="checkbox" class="h-4 w-4 accent-gold-600" />{{ t('app.shop.in_stock') }}
                        </label>
                    </div>
                    <button type="button" @click="productForm.variants.push(blankVariant())"
                        class="mt-3 inline-flex min-h-11 items-center gap-1 rounded-control border border-navy-200 px-4 font-medium hover:border-gold-500">
                        <Plus class="h-4 w-4" aria-hidden="true" />{{ t('app.shop.vendor.add_variant') }}
                    </button>
                </div>
                <div class="flex gap-3 sm:col-span-2">
                    <button type="submit" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">{{ t('app.shop.vendor.save_product') }}</button>
                    <button type="button" @click="tab = 'products'" class="min-h-11 rounded-control border border-navy-200 px-5 font-medium">{{ t('app.shop.remove') }}</button>
                </div>
            </form>
        </AppCard>

        <!-- Orders -->
        <div v-if="tab === 'orders'" class="mt-6 space-y-3">
            <EmptyState v-if="sub_orders.length === 0" :icon="Package" :title="t('app.shop.vendor.orders')" :body="t('app.shop.vendor.no_orders')" />
            <AppCard v-for="sub in sub_orders" :key="sub.id">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold text-navy-900">{{ sub.order_reference }}</span>
                    <AppBadge tone="gold">{{ t(`app.shop.status.${sub.status}`) }}</AppBadge>
                    <AppBadge>{{ t(`app.shop.payment_status.${sub.payment_status}`) }}</AppBadge>
                    <span class="ml-auto font-medium">{{ formatMoney(sub.vendor_net_paisa, 'NPR', locale) }}</span>
                </div>
                <p class="mt-1 text-sm text-navy-600">{{ sub.recipient_name }} · {{ sub.phone }} · {{ sub.address }}</p>
                <ul class="mt-2 text-sm text-navy-700">
                    <li v-for="item in sub.items" :key="item.id">{{ item.product_name }}<span v-if="item.variant_name"> · {{ item.variant_name }}</span> × {{ item.quantity }} ({{ item.sku }})</li>
                </ul>
                <div v-if="['confirmed', 'processing'].includes(sub.status)" class="mt-3 grid gap-2 sm:grid-cols-3">
                    <input v-model="(tracking[sub.uuid] = tracking[sub.uuid] || {}).carrier" :class="inputClass" :placeholder="t('app.shop.carrier')" />
                    <input v-model="tracking[sub.uuid].tracking_number" :class="inputClass" :placeholder="t('app.shop.tracking_number')" />
                    <input v-model="tracking[sub.uuid].tracking_url" :class="inputClass" :placeholder="t('app.shop.tracking_url')" />
                </div>
                <div class="mt-3 flex flex-wrap gap-2">
                    <button v-if="sub.status === 'confirmed'" type="button" @click="transitionSubOrder(sub, 'processing')"
                        class="min-h-11 rounded-control border border-navy-200 px-4 font-medium hover:border-gold-500">{{ t('app.shop.vendor.mark_processing') }}</button>
                    <button v-if="['confirmed', 'processing'].includes(sub.status)" type="button" @click="transitionSubOrder(sub, 'shipped')"
                        class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50">{{ t('app.shop.vendor.mark_shipped') }}</button>
                    <button v-if="sub.status === 'shipped'" type="button" @click="transitionSubOrder(sub, 'delivered')"
                        class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50">{{ t('app.shop.vendor.mark_delivered') }}</button>
                    <button v-if="sub.payment_method === 'cod' && sub.payment_status === 'cod_pending' && sub.status === 'delivered'" type="button" @click="collectCod(sub)"
                        class="min-h-11 rounded-control border border-gold-500 px-4 font-semibold hover:bg-gold-50">{{ t('app.shop.vendor.collect_cod') }}</button>
                    <button v-if="['confirmed', 'processing'].includes(sub.status)" type="button" @click="transitionSubOrder(sub, 'cancel')"
                        class="min-h-11 rounded-control border border-danger-300 px-4 font-medium text-danger-700">{{ t('app.shop.cancel_order') }}</button>
                </div>
            </AppCard>
        </div>

        <!-- Earnings -->
        <div v-if="tab === 'earnings'" class="mt-6 space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <StatCard :label="t('app.shop.vendor.pending_balance')" :value="formatMoney(wallet.pending_paisa || 0, 'NPR', locale)" :icon="Wallet" />
                <StatCard :label="t('app.shop.vendor.available_balance')" :value="formatMoney(wallet.available_paisa || 0, 'NPR', locale)" :icon="Wallet" />
            </div>
            <AppCard>
                <p class="text-sm text-navy-600">{{ t('app.shop.vendor.withdraw_note') }}</p>
                <ul v-if="payout_methods.length" class="mt-3 space-y-1 text-sm">
                    <li v-for="m in payout_methods" :key="m.id">{{ m.type }} · {{ m.account_name }} · {{ m.masked_account }}</li>
                </ul>
                <form class="mt-4 grid gap-2 sm:grid-cols-4" @submit.prevent="savePayoutMethod">
                    <select v-model="payoutForm.type" :class="inputClass">
                        <option value="bank">bank</option><option value="esewa">eSewa</option>
                        <option value="khalti">Khalti</option><option value="fonepay">FonePay</option>
                    </select>
                    <input v-model="payoutForm.account_name" required :class="inputClass" :placeholder="t('app.shop.vendor.shop_name')" />
                    <input v-model="payoutForm.account_number" required :class="inputClass" :placeholder="t('app.shop.vendor.payout_details')" />
                    <button type="submit" class="min-h-11 rounded-control border border-gold-500 px-4 font-semibold hover:bg-gold-50">{{ t('app.shop.admin.save') }}</button>
                </form>
                <form class="mt-4 flex gap-2" @submit.prevent="withdraw">
                    <input v-model="withdrawAmount" type="number" min="0" step="0.01" required :class="inputClass"
                        :placeholder="`${t('app.shop.total')} (NPR, min ${min_withdrawal_paisa / 100})`" />
                    <button type="submit" class="min-h-11 shrink-0 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50">{{ t('app.shop.vendor.earnings') }}</button>
                </form>
                <ul v-if="withdrawals.length" class="mt-4 space-y-1 text-sm text-navy-600">
                    <li v-for="w in withdrawals" :key="w.uuid">{{ formatMoney(w.amount_paisa, 'NPR', locale) }} · {{ w.status }} · {{ formatDateTime(w.created_at, locale) }}</li>
                </ul>
            </AppCard>
            <AppCard>
                <ul class="divide-y divide-navy-50 text-sm">
                    <li v-for="earning in earnings" :key="earning.id" class="flex flex-wrap items-center gap-3 py-3">
                        <span class="flex-1">{{ earning.reference || earning.id }}</span>
                        <span>{{ formatMoney(earning.gross_paisa, 'NPR', locale) }}</span>
                        <span class="text-navy-500">− {{ formatMoney(earning.commission_paisa, 'NPR', locale) }}</span>
                        <span class="font-semibold">{{ formatMoney(earning.net_paisa, 'NPR', locale) }}</span>
                        <AppBadge>{{ earning.status }}</AppBadge>
                        <span class="text-xs text-navy-400">{{ formatDateTime(earning.available_at, locale) }}</span>
                    </li>
                </ul>
            </AppCard>
        </div>

        <!-- Inventory -->
        <div v-if="tab === 'inventory'" class="mt-6 space-y-3">
            <AppCard v-for="product in products" :key="product.id">
                <p class="font-semibold text-navy-900">{{ product.name }}</p>
                <ul class="mt-3 space-y-2 text-sm">
                    <li v-for="variant in product.variants" :key="variant.id" class="flex flex-wrap items-center gap-3">
                        <span class="flex-1">{{ variant.sku }}<span v-if="variant.name"> · {{ variant.name }}</span></span>
                        <AppBadge v-if="variant.is_low_stock" tone="danger">{{ t('app.shop.low_stock') }}</AppBadge>
                        <span>{{ t('app.shop.vendor.reserved') }}: {{ variant.reserved_quantity }}</span>
                        <span>{{ t('app.shop.vendor.available_stock') }}: {{ variant.available_quantity }}</span>
                        <label class="flex items-center gap-2">{{ t('app.shop.vendor.stock') }}
                            <input type="number" min="0" :value="variant.stock_quantity"
                                class="min-h-11 w-24 rounded-control border border-navy-200 px-2 text-center"
                                @change="adjustStock(variant, $event)" />
                        </label>
                    </li>
                </ul>
            </AppCard>
        </div>
    </CustomerLayout>
</template>
