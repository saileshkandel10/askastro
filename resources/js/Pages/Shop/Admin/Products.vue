<script setup>
import { Head, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatMoney } from '@/composables/consultations';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    products: { type: Array, default: () => [] },
    pagination: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const reasons = reactive({});
const statuses = ['draft', 'pending', 'approved', 'rejected', 'published', 'archived'];
function moderate(product, action) {
    router.post(`/admin/shop/products/${product.id}/moderate`, { action, reason: reasons[product.id] || null }, { preserveScroll: true });
}
function filterStatus(event) {
    router.get('/admin/shop/products', event.target.value ? { status: event.target.value } : {}, { preserveState: true, replace: true });
}
</script>

<template>
    <AdminLayout active="shop-products">
        <Head :title="t('app.shop.admin.products')" />
        <PageHeader :title="t('app.shop.admin.products')" />
        <select :value="filters.status || ''" :class="[inputClass, 'mt-5 max-w-xs']" @change="filterStatus">
            <option value="">{{ t('app.shop.sort_default') }}</option>
            <option v-for="s in statuses" :key="s" :value="s">{{ t(`app.shop.status.${s}`) }}</option>
        </select>
        <div class="mt-6 space-y-3">
            <AppCard v-for="product in products" :key="product.id">
                <div class="flex flex-wrap items-center gap-3">
                    <img v-if="product.images?.length" :src="product.images[0].url" :alt="product.name" class="h-14 w-16 rounded-control object-cover"  loading="lazy" decoding="async" />
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-navy-900">{{ product.name }}</p>
                        <p class="text-xs text-navy-500">{{ product.vendor?.shop_name }} · {{ product.category?.name }} · {{ product.variants.map((v) => `${v.sku} (${v.available_quantity})`).join(', ') }}</p>
                        <p v-if="product.description" class="mt-1 line-clamp-2 text-sm text-navy-600">{{ product.description }}</p>
                        <p v-if="product.disclaimer" class="mt-1 text-xs text-navy-500">{{ t('app.shop.disclaimer') }}: {{ product.disclaimer }}</p>
                        <p v-if="product.moderation_reason" class="text-xs text-danger-700">{{ product.moderation_reason }}</p>
                    </div>
                    <AppBadge tone="gold">{{ t(`app.shop.status.${product.status}`) }}</AppBadge>
                    <span class="font-medium">{{ formatMoney(product.min_price_paisa ?? 0, 'NPR', locale) }}</span>
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <input v-model="reasons[product.id]" :class="[inputClass, 'max-w-sm']" :placeholder="t('app.shop.admin.reason')" />
                    <button v-if="product.status === 'pending'" type="button" @click="moderate(product, 'approve')" class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50">{{ t('app.shop.admin.approve') }}</button>
                    <button v-if="product.status === 'pending'" type="button" @click="moderate(product, 'reject')" class="min-h-11 rounded-control border border-danger-300 px-4 font-medium text-danger-700">{{ t('app.shop.admin.reject') }}</button>
                    <button v-if="['pending', 'approved', 'published'].includes(product.status)" type="button" @click="moderate(product, 'archive')" class="min-h-11 rounded-control border border-navy-200 px-4 font-medium">{{ t('app.shop.admin.archive') }}</button>
                </div>
            </AppCard>
        </div>
    </AdminLayout>
</template>
