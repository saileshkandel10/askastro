<script setup>
import { Head } from '@inertiajs/vue3';
import { Star } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AstrologerLayout from '@/Layouts/AstrologerLayout.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Pagination from '@/Components/ui/Pagination.vue';

defineProps({
    astrologer: { type: Object, required: true },
    reviews: { type: Array, required: true },
    pagination: { type: Object, required: true },
});
const { t } = useI18n();
</script>

<template>
    <AstrologerLayout active="reviews">
        <Head :title="t('app.astrologer.reviews')" />
        <PageHeader :title="t('app.astrologer.reviews')"
            :subtitle="`${astrologer.rating_average.toFixed(1)} / 5 · ${astrologer.rating_count}`" />
        <AppCard v-if="reviews.length" class="mt-6">
            <article v-for="r in reviews" :key="r.id" class="border-b border-navy-100 py-4 last:border-0">
                <p class="flex items-center gap-2 font-semibold text-navy-900">
                    <Star class="h-4 w-4 fill-gold-500 text-gold-500" aria-hidden="true" />{{ r.rating }}/5
                    <span v-if="r.title">{{ r.title }}</span>
                </p>
                <p v-if="r.body" class="mt-1 text-navy-700">{{ r.body }}</p>
                <p class="mt-1 text-sm text-navy-500">{{ r.customer_name }} · {{ r.created_at }}</p>
            </article>
        </AppCard>
        <EmptyState v-else class="mt-8" :icon="Star" :title="t('app.astrologer.no_reviews')" />
        <div class="mt-6">
            <Pagination :links="pagination.links" :previous-label="t('app.common.previous')" :next-label="t('app.common.next')" :nav-label="t('app.common.pagination')" />
        </div>
    </AstrologerLayout>
</template>
