<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Heart, ShoppingBag } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import { formatMoney } from '@/composables/consultations';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    product: { type: Object, required: true },
    wishlist_ids: { type: Array, default: () => [] },
    enabled: { type: Boolean, default: true },
});
const { t, locale } = useI18n();
const page = usePage();
const isAuthed = computed(() => !!page.props.auth?.user);
const variants = computed(() => props.product.variants.filter((v) => v.is_active));
const selectedId = ref(variants.value.find((v) => v.available_quantity > 0)?.id || variants.value[0]?.id);
const selected = computed(() => variants.value.find((v) => v.id === selectedId.value));
const quantity = ref(1);
const imageIndex = ref(0);

function addToCart() {
    router.post('/shop/cart/items', { variant_id: selectedId.value, quantity: quantity.value });
}
function toggleWishlist() {
    router.post(`/shop/wishlist/${props.product.id}`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <Head :title="product.seo_title || product.name">
            <meta v-if="product.seo_description" name="description" :content="product.seo_description" />
        </Head>
        <main class="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6">
            <div class="grid gap-10 lg:grid-cols-2">
                <div>
                    <img v-if="product.images?.length" :src="product.images[imageIndex].url" :alt="product.images[imageIndex].alt || product.name"
                        class="aspect-[4/3] w-full rounded-card object-cover" />
                    <div v-else class="flex aspect-[4/3] w-full items-center justify-center rounded-card bg-ivory-100">
                        <ShoppingBag class="h-16 w-16 text-gold-600" aria-hidden="true" />
                    </div>
                    <div v-if="product.images?.length > 1" class="mt-3 flex gap-2">
                        <button v-for="(image, i) in product.images" :key="image.id" type="button" @click="imageIndex = i"
                            class="overflow-hidden rounded-control ring-2" :class="i === imageIndex ? 'ring-gold-500' : 'ring-transparent'">
                            <img :src="image.url" :alt="image.alt || product.name" class="h-16 w-20 object-cover" loading="lazy" />
                        </button>
                    </div>
                </div>
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <h1 class="font-display text-3xl font-semibold text-navy-900">{{ product.name }}</h1>
                        <AppBadge v-if="product.category" tone="gold">{{ product.category.name }}</AppBadge>
                    </div>
                    <p v-if="product.vendor" class="mt-2 text-sm text-navy-500">{{ t('app.shop.sold_by', { vendor: product.vendor.shop_name }) }}</p>
                    <p v-if="product.description" class="mt-4 whitespace-pre-line text-navy-700">{{ product.description }}</p>

                    <div v-if="selected" class="mt-6">
                        <span class="font-display text-2xl font-semibold text-navy-900">{{ formatMoney(selected.price_paisa, 'NPR', locale) }}</span>
                        <span v-if="selected.compare_price_paisa > selected.price_paisa" class="ml-2 text-navy-400 line-through">
                            {{ formatMoney(selected.compare_price_paisa, 'NPR', locale) }}
                        </span>
                        <AppBadge class="ml-3" :tone="selected.available_quantity > 0 ? 'success' : 'danger'">
                            {{ selected.available_quantity > 0 ? t('app.shop.available', { count: selected.available_quantity }) : t('app.shop.out_of_stock') }}
                        </AppBadge>
                    </div>

                    <label v-if="variants.length > 1" class="mt-6 block text-sm font-medium text-navy-800">
                        {{ t('app.shop.select_variant') }}
                        <select v-model="selectedId" :class="[inputClass, 'mt-2']">
                            <option v-for="v in variants" :key="v.id" :value="v.id" :disabled="v.available_quantity === 0">
                                {{ v.name || v.sku }} — {{ formatMoney(v.price_paisa, 'NPR', locale) }}
                            </option>
                        </select>
                    </label>

                    <div class="mt-6 flex items-end gap-3">
                        <label class="text-sm font-medium text-navy-800">
                            {{ t('app.shop.quantity') }}
                            <input v-model.number="quantity" type="number" min="1" :max="selected?.available_quantity || 1" :class="[inputClass, 'mt-2 w-24']" />
                        </label>
                        <button type="button" :disabled="!enabled || !selected || selected.available_quantity === 0" @click="addToCart"
                            class="min-h-11 flex-1 rounded-control bg-navy-900 px-5 font-semibold text-ivory-50 hover:bg-royal-800 disabled:opacity-50">
                            {{ t('app.shop.add_to_cart') }}
                        </button>
                        <button v-if="isAuthed" type="button" @click="toggleWishlist" :aria-label="t('app.shop.wishlist')"
                            class="inline-flex min-h-11 w-11 items-center justify-center rounded-control border border-navy-200 hover:border-gold-500">
                            <Heart class="h-5 w-5" :class="wishlist_ids.includes(product.id) ? 'fill-gold-500 text-gold-600' : 'text-navy-600'" aria-hidden="true" />
                        </button>
                    </div>
                    <p v-if="!enabled" class="mt-4 rounded-control bg-warning-50 px-4 py-3 text-sm text-warning-800">{{ t('app.shop.disabled_notice') }}</p>

                    <div class="mt-8 rounded-card border border-navy-100 bg-ivory-50 p-4">
                        <h2 class="text-sm font-semibold text-navy-900">{{ t('app.shop.disclaimer') }}</h2>
                        <p class="mt-1 text-sm text-navy-600">{{ product.disclaimer || t('app.shop.disclaimer_default') }}</p>
                    </div>
                    <Link href="/shop" class="mt-6 inline-block text-sm font-medium text-royal-800 hover:text-gold-700">&larr; {{ t('app.shop.continue_shopping') }}</Link>
                </div>
            </div>
        </main>
    </AppLayout>
</template>
