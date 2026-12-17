<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { Flame } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatMoney } from '@/composables/consultations';
import { formatDateTime } from '@/composables/forms';

defineProps({
    bookings: { type: Array, default: () => [] },
    pagination: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const tone = (s) => ({ COMPLETED: 'success', CANCELLED: 'danger', REFUNDED: 'warning', DISPUTED: 'danger', PENDING_PAYMENT: 'warning' }[s] || 'royal');
</script>

<template>
    <CustomerLayout active="puja-bookings">
        <Head :title="t('app.puja.my_bookings')" />
        <PageHeader :title="t('app.puja.my_bookings')" />
        <EmptyState v-if="bookings.length === 0" class="mt-6" :icon="Flame" :title="t('app.puja.no_bookings')">
            <Link href="/e-puja" class="mt-4 inline-flex min-h-11 items-center rounded-control bg-gold-500 px-5 font-semibold text-navy-950">{{ t('app.puja.browse_services') }}</Link>
        </EmptyState>
        <div v-else class="mt-6 space-y-4">
            <AppCard v-for="booking in bookings" :key="booking.id">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <Link :href="`/e-puja/bookings/${booking.uuid}`" class="font-display text-lg font-semibold text-navy-900 hover:text-royal-700">
                            {{ booking.service_snapshot?.name_en }}
                        </Link>
                        <p class="mt-1 text-sm text-navy-600">
                            {{ booking.reference }} · {{ formatDateTime(booking.scheduled_start_at, locale) }} ({{ booking.timezone }}) · {{ t(`app.puja.${booking.mode}`) }}
                        </p>
                    </div>
                    <div class="text-right">
                        <AppBadge :tone="tone(booking.status)">{{ t(`app.puja.status.${booking.status}`) }}</AppBadge>
                        <p class="mt-2 font-semibold text-navy-900">{{ formatMoney(booking.total_paisa, booking.currency, locale) }}</p>
                    </div>
                </div>
            </AppCard>
        </div>
        <nav v-if="pagination.last_page > 1" class="mt-6 flex items-center justify-between text-sm">
            <Link v-if="pagination.current_page > 1" :href="`/e-puja/bookings?page=${pagination.current_page - 1}`" class="font-semibold text-royal-700">{{ t('app.common.previous') }}</Link><span v-else />
            <span class="text-navy-500">{{ pagination.current_page }} / {{ pagination.last_page }}</span>
            <Link v-if="pagination.current_page < pagination.last_page" :href="`/e-puja/bookings?page=${pagination.current_page + 1}`" class="font-semibold text-royal-700">{{ t('app.common.next') }}</Link><span v-else />
        </nav>
    </CustomerLayout>
</template>
