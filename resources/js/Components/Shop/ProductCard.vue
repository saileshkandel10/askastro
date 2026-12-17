<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { Heart, ShoppingBag } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import { formatMoney } from '@/composables/consultations';

const props = defineProps({
    product: { type: Object, required: true },
    wishlisted: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const page = usePage();
const isAuthed = computed(() => !!page.props.auth?.user);
const firstVariant = computed(() => props.product.variants?.find((v) => v.is_active && v.available_quantity > 0) || props.product.variants?.[0]);

function addToCart() {
    if (!firstVariant.value) return;
    router.post('/shop/cart/items', { variant_id: firstVariant.value.id, quantity: 1 }, { preserveScroll: true });
}
function toggleWishlist() {
    router.post(`/shop/wishlist/${props.product.id}`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppCard class="flex flex-col">
        <Link :href="`/shop/${product.slug}`" class="block">
            <img v-if="product.images?.length" :src="product.images[0].url" :alt="product.images[0].alt || product.name"
                class="mb-4 aspect-[4/3] w-full rounded-control object-cover" loading="lazy" />
            <div v-else class="mb-4 flex aspect-[4/3] w-full items-center justify-center rounded-control bg-ivory-100">
                <ShoppingBag class="h-10 w-10 text-gold-600" aria-hidden="true" />
            </div>
            <div class="flex items-start justify-between gap-3">
                <h2 class="font-display text-lg font-semibold text-navy-900">{{ product.name }}</h2>
                <AppBadge v-if="product.category" tone="gold">{{ product.category.name }}</AppBadge>
            </div>
        </Link>
        <p v-if="product.vendor" class="mt-1 text-xs text-navy-500">{{ t('app.shop.sold_by', { vendor: product.vendor.shop_name }) }}</p>
        <p v-if="product.description" class="mt-2 line-clamp-2 text-sm text-navy-600">{{ product.description }}</p>
        <div class="mt-auto flex items-center justify-between pt-5">
            <span class="font-display text-lg font-semibold text-navy-900">
                {{ formatMoney(product.min_price_paisa ?? 0, 'NPR', locale) }}
                <span v-if="product.max_price_paisa > product.min_price_paisa" class="text-sm text-navy-500">– {{ formatMoney(product.max_price_paisa, 'NPR', locale) }}</span>
            </span>
            <AppBadge :tone="product.in_stock ? 'success' : 'danger'">{{ product.in_stock ? t('app.shop.in_stock') : t('app.shop.out_of_stock') }}</AppBadge>
        </div>
        <div class="mt-4 flex gap-2">
            <button type="button" :disabled="!product.in_stock" @click="addToCart"
                class="min-h-11 flex-1 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50 hover:bg-royal-800 disabled:opacity-50">
                {{ t('app.shop.add_to_cart') }}
            </button>
            <button v-if="isAuthed" type="button" @click="toggleWishlist" :aria-label="t('app.shop.wishlist')"
                class="inline-flex min-h-11 w-11 items-center justify-center rounded-control border border-navy-200 hover:border-gold-500">
                <Heart class="h-5 w-5" :class="wishlisted ? 'fill-gold-500 text-gold-600' : 'text-navy-600'" aria-hidden="true" />
            </button>
        </div>
    </AppCard>
</template>
