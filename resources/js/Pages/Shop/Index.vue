<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { Search, ShoppingBag, ShoppingCart } from 'lucide-vue-next';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProductCard from '@/Components/Shop/ProductCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    products: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
    vendors: { type: Array, default: () => [] },
    pagination: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
    wishlist_ids: { type: Array, default: () => [] },
    enabled: { type: Boolean, default: true },
});
const { t } = useI18n();
const form = reactive({
    search: props.filters.search || '', category: props.filters.category || '',
    vendor: props.filters.vendor || '', sort: props.filters.sort || '',
    min_price_paisa: props.filters.min_price_paisa ? props.filters.min_price_paisa / 100 : '',
    max_price_paisa: props.filters.max_price_paisa ? props.filters.max_price_paisa / 100 : '',
    in_stock: !!props.filters.in_stock,
});
function applyFilters() {
    const query = { ...form };
    query.min_price_paisa = form.min_price_paisa === '' ? '' : Math.round(Number(form.min_price_paisa) * 100);
    query.max_price_paisa = form.max_price_paisa === '' ? '' : Math.round(Number(form.max_price_paisa) * 100);
    query.in_stock = form.in_stock ? 1 : '';
    router.get('/shop', Object.fromEntries(Object.entries(query).filter(([, v]) => v !== '' && v !== false)), { preserveState: true, replace: true });
}
</script>

<template>
    <AppLayout>
        <Head :title="t('app.shop.title')" />
        <main class="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6">
            <PageHeader :title="t('app.shop.title')" :subtitle="t('app.shop.subtitle')" />
            <p v-if="!enabled" class="mt-4 rounded-control bg-warning-50 px-4 py-3 text-sm text-warning-800">{{ t('app.shop.disabled_notice') }}</p>

            <form class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="applyFilters">
                <label class="relative lg:col-span-2">
                    <Search class="pointer-events-none absolute left-3 top-3.5 h-4 w-4 text-navy-400" aria-hidden="true" />
                    <input v-model="form.search" :class="[inputClass, 'pl-9']" :placeholder="t('app.shop.search_placeholder')" />
                </label>
                <select v-model="form.category" :class="inputClass" :aria-label="t('app.shop.vendor.category')">
                    <option value="">{{ t('app.shop.all_categories') }}</option>
                    <option v-for="c in categories" :key="c.id" :value="c.slug">{{ c.name }}</option>
                </select>
                <select v-model="form.vendor" :class="inputClass" :aria-label="t('app.shop.all_vendors')">
                    <option value="">{{ t('app.shop.all_vendors') }}</option>
                    <option v-for="v in vendors" :key="v.id" :value="v.slug">{{ v.shop_name }}</option>
                </select>
                <input v-model="form.min_price_paisa" type="number" min="0" :class="inputClass" :placeholder="t('app.shop.min_price')" />
                <input v-model="form.max_price_paisa" type="number" min="0" :class="inputClass" :placeholder="t('app.shop.max_price')" />
                <select v-model="form.sort" :class="inputClass" :aria-label="t('app.shop.sort_label')">
                    <option value="">{{ t('app.shop.sort_default') }}</option>
                    <option value="price_asc">{{ t('app.shop.sort_price_asc') }}</option>
                    <option value="price_desc">{{ t('app.shop.sort_price_desc') }}</option>
                    <option value="name">{{ t('app.shop.sort_name') }}</option>
                </select>
                <label class="flex min-h-11 items-center gap-2 text-sm text-navy-700">
                    <input v-model="form.in_stock" type="checkbox" class="h-4 w-4 accent-gold-600" />
                    {{ t('app.shop.in_stock_only') }}
                </label>
                <button type="submit" class="min-h-11 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800">{{ t('app.common.filter') }}</button>
                <Link href="/shop/cart" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-gold-500 px-5 font-semibold text-navy-900 hover:bg-gold-50">
                    <ShoppingCart class="h-4 w-4" aria-hidden="true" />{{ t('app.shop.cart') }}
                </Link>
                <Link href="/shop/vendor/apply" class="inline-flex min-h-11 items-center justify-center rounded-control border border-navy-200 px-5 font-semibold text-navy-900 hover:bg-ivory-100">
                    {{ t('app.shop.become_vendor') }}
                </Link>
            </form>

            <EmptyState v-if="products.length === 0" class="mt-8" :icon="ShoppingBag" :title="t('app.shop.empty_title')" :body="t('app.shop.empty_body')" />
            <div v-else class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <ProductCard v-for="product in products" :key="product.id" :product="product" :wishlisted="wishlist_ids.includes(product.id)" />
            </div>
            <nav v-if="pagination.last_page > 1" class="mt-8 flex gap-2">
                <Link v-if="pagination.current_page > 1" :href="`/shop?page=${pagination.current_page - 1}`" class="rounded-control border border-navy-200 px-4 py-2 text-sm font-medium">&larr;</Link>
                <span class="px-2 py-2 text-sm text-navy-600">{{ pagination.current_page }} / {{ pagination.last_page }}</span>
                <Link v-if="pagination.current_page < pagination.last_page" :href="`/shop?page=${pagination.current_page + 1}`" class="rounded-control border border-navy-200 px-4 py-2 text-sm font-medium">&rarr;</Link>
            </nav>
        </main>
    </AppLayout>
</template>
