<script setup>
import { Head } from '@inertiajs/vue3';
import { Heart } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProductCard from '@/Components/Shop/ProductCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';

defineProps({
    products: { type: Array, default: () => [] },
    wishlist_ids: { type: Array, default: () => [] },
});
const { t } = useI18n();
</script>

<template>
    <AppLayout>
        <Head :title="t('app.shop.wishlist')" />
        <main class="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6">
            <PageHeader :title="t('app.shop.wishlist')" />
            <EmptyState v-if="products.length === 0" class="mt-8" :icon="Heart" :title="t('app.shop.wishlist')" :body="t('app.shop.empty_body')" />
            <div v-else class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <ProductCard v-for="product in products" :key="product.id" :product="product" :wishlisted="wishlist_ids.includes(product.id)" />
            </div>
        </main>
    </AppLayout>
</template>
