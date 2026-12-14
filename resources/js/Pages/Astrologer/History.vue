<script setup>
import { Head, router } from '@inertiajs/vue3';
import { CalendarClock } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AstrologerLayout from '@/Layouts/AstrologerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Pagination from '@/Components/ui/Pagination.vue';

defineProps({
    reservations: { type: Array, required: true },
    pagination: { type: Object, required: true },
});
const { t } = useI18n();
function cancel(id) {
    router.post(`/astrologer/history/${id}/cancel`, {}, { preserveScroll: true });
}
</script>

<template>
    <AstrologerLayout active="history">
        <Head :title="t('app.astrologer.consultation_history')" />
        <PageHeader :title="t('app.astrologer.consultation_history')" />
        <AppCard v-if="reservations.length" class="mt-6">
            <ul class="divide-y divide-navy-100">
                <li v-for="r in reservations" :key="r.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div>
                        <p class="font-semibold text-navy-900">
                            {{ t(`app.astrologer.${r.service}`) }} · {{ r.customer_name }}
                        </p>
                        <p class="text-sm text-navy-500">{{ r.starts_at }} – {{ r.ends_at.slice(11) }} ({{ r.timezone }})</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <AppBadge :tone="r.status === 'confirmed' ? 'success' : 'neutral'">
                            {{ t(`app.astrologer.reservation_${r.status}`) }}
                        </AppBadge>
                        <AppButton v-if="r.status === 'confirmed'" type="button" size="sm" variant="danger" @click="cancel(r.id)">
                            {{ t('app.astrologer.cancel_reservation') }}
                        </AppButton>
                    </div>
                </li>
            </ul>
        </AppCard>
        <EmptyState v-else class="mt-8" :icon="CalendarClock" :title="t('app.astrologer.no_reservations')" />
        <div class="mt-6">
            <Pagination :links="pagination.links" :previous-label="t('app.common.previous')" :next-label="t('app.common.next')" :nav-label="t('app.common.pagination')" />
        </div>
    </AstrologerLayout>
</template>
