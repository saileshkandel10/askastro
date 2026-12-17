<script setup>
import { reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { BarChart3, CalendarClock, Flame, Scale, Users, Wallet } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import { formatMoney } from '@/composables/consultations';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    bookings: { type: Array, default: () => [] },
    providers: { type: Array, default: () => [] },
    reports: { type: Object, default: () => ({}) },
    pagination: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const assignProvider = reactive({});
const refundAmount = reactive({});
const disputeRefund = reactive({});
const statuses = ['PENDING_PAYMENT', 'CONFIRMED', 'AWAITING_ASSIGNMENT', 'ASSIGNED', 'SCHEDULED', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED', 'REFUNDED', 'DISPUTED'];
function post(uuid, action, data = {}) { router.post(`/admin/puja/bookings/${uuid}/${action}`, data, { preserveScroll: true }); }
function filter(status) { router.get('/admin/puja', status ? { status } : {}, { preserveState: true }); }
</script>

<template>
    <AdminLayout active="puja">
        <Head :title="t('app.puja.admin.title')" />
        <PageHeader :title="t('app.puja.admin.title')" :subtitle="t('app.puja.admin.subtitle')">
            <template #actions>
                <div class="flex gap-2">
                    <Link href="/admin/puja/catalog" class="inline-flex min-h-11 items-center rounded-control border border-navy-200 px-4 font-semibold text-navy-900">{{ t('app.puja.admin.catalog') }}</Link>
                    <Link href="/admin/puja/providers" class="inline-flex min-h-11 items-center rounded-control border border-navy-200 px-4 font-semibold text-navy-900">{{ t('app.puja.admin.providers') }}</Link>
                </div>
            </template>
        </PageHeader>

        <section class="mt-6 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard :label="t('app.puja.admin.stat_bookings')" :value="reports.bookings_total ?? 0" :icon="Flame" />
            <StatCard :label="t('app.puja.admin.stat_gross')" :value="formatMoney(reports.gross_paisa ?? 0, 'NPR', locale)" :icon="Wallet" />
            <StatCard :label="t('app.puja.admin.stat_refunded')" :value="formatMoney(reports.refunded_paisa ?? 0, 'NPR', locale)" :icon="Wallet" />
            <StatCard :label="t('app.puja.admin.stat_providers')" :value="reports.providers_approved ?? 0" :icon="Users" />
            <StatCard :label="t('app.puja.admin.stat_pending_providers')" :value="reports.providers_pending ?? 0" :icon="Users" />
            <StatCard :label="t('app.puja.admin.stat_disputes')" :value="reports.disputes_open ?? 0" :icon="Scale" />
            <StatCard :label="t('app.puja.admin.stat_awaiting')" :value="reports.awaiting_assignment ?? 0" :icon="CalendarClock" />
            <StatCard :label="t('app.puja.admin.services')" :value="reports.services_active ?? 0" :icon="BarChart3" />
        </section>

        <div class="mt-6 flex flex-wrap gap-2">
            <button type="button" class="rounded-control border border-navy-200 px-3 py-2 text-sm font-medium" @click="filter('')">{{ t('app.common.all') }}</button>
            <button v-for="status in statuses" :key="status" type="button" class="rounded-control border border-navy-200 px-3 py-2 text-sm font-medium" @click="filter(status)">{{ t(`app.puja.status.${status}`) }}</button>
        </div>

        <EmptyState v-if="bookings.length === 0" class="mt-6" :icon="Flame" :title="t('app.puja.admin.no_bookings')" />
        <div v-else class="mt-6 space-y-4">
            <AppCard v-for="booking in bookings" :key="booking.id">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="font-display text-lg font-semibold text-navy-900">{{ booking.service_snapshot?.name_en }}</p>
                        <p class="mt-1 text-sm text-navy-600">
                            {{ booking.reference }} · {{ booking.customer?.name }} · {{ formatDateTime(booking.scheduled_start_at, locale) }} · {{ t(`app.puja.${booking.mode}`) }}
                        </p>
                        <p class="text-sm text-navy-600">{{ t('app.puja.provider_label') }}: {{ booking.provider?.display_name || '—' }}</p>
                        <p v-if="booking.dispute_reason" class="mt-1 text-sm text-danger-700">{{ booking.dispute_reason }}</p>
                    </div>
                    <div class="text-right">
                        <AppBadge tone="royal">{{ t(`app.puja.status.${booking.status}`) }}</AppBadge>
                        <p class="mt-2 font-semibold text-navy-900">{{ formatMoney(booking.total_paisa, booking.currency, locale) }}</p>
                        <p v-if="booking.refund_paisa" class="text-sm text-navy-600">{{ t('app.puja.refund_label') }}: {{ formatMoney(booking.refund_paisa, booking.currency, locale) }}</p>
                    </div>
                </div>
                <div class="mt-4 flex flex-wrap items-end gap-2 border-t border-navy-100 pt-4">
                    <select v-model="assignProvider[booking.uuid]" :class="[inputClass, 'max-w-56']" :aria-label="t('app.puja.admin.assign')">
                        <option :value="undefined">{{ t('app.puja.admin.assign') }}</option>
                        <option v-for="provider in providers" :key="provider.id" :value="provider.id">{{ provider.display_name }}</option>
                    </select>
                    <button type="button" class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50" @click="post(booking.uuid, 'assign', { provider_id: assignProvider[booking.uuid] })">{{ t('app.puja.admin.assign') }}</button>
                    <button type="button" class="min-h-11 rounded-control border border-navy-200 px-4 font-semibold text-navy-900" @click="post(booking.uuid, 'auto-assign')">{{ t('app.puja.admin.auto_assign') }}</button>
                    <button v-if="booking.status === 'SCHEDULED'" type="button" class="min-h-11 rounded-control border border-navy-200 px-4 font-semibold text-navy-900" @click="post(booking.uuid, 'start')">{{ t('app.puja.provider.start') }}</button>
                    <button v-if="['PENDING_PAYMENT', 'CONFIRMED', 'AWAITING_ASSIGNMENT', 'ASSIGNED', 'SCHEDULED'].includes(booking.status)" type="button" class="min-h-11 rounded-control border border-danger-300 px-4 font-semibold text-danger-700" @click="post(booking.uuid, 'cancel')">{{ t('app.puja.cancel_booking') }}</button>
                    <input v-model.number="refundAmount[booking.uuid]" type="number" min="1" :placeholder="t('app.puja.admin.refund_amount_paisa')" :class="[inputClass, 'max-w-48']" />
                    <button type="button" class="min-h-11 rounded-control border border-navy-200 px-4 font-semibold text-navy-900" @click="post(booking.uuid, 'refund', { amount_paisa: refundAmount[booking.uuid] })">{{ t('app.puja.admin.refund') }}</button>
                </div>
                <div v-if="booking.status === 'DISPUTED'" class="mt-3 flex flex-wrap items-end gap-2">
                    <button type="button" class="min-h-11 rounded-control bg-success-600 px-4 font-semibold text-white" @click="post(booking.uuid, 'resolve-dispute', { resolution: 'release_to_provider' })">{{ t('app.puja.admin.resolution_release') }}</button>
                    <button type="button" class="min-h-11 rounded-control bg-danger-600 px-4 font-semibold text-white" @click="post(booking.uuid, 'resolve-dispute', { resolution: 'refund_full' })">{{ t('app.puja.admin.resolution_refund_full') }}</button>
                    <input v-model.number="disputeRefund[booking.uuid]" type="number" min="0" :placeholder="t('app.puja.admin.refund_amount_paisa')" :class="[inputClass, 'max-w-48']" />
                    <button type="button" class="min-h-11 rounded-control border border-navy-200 px-4 font-semibold text-navy-900" @click="post(booking.uuid, 'resolve-dispute', { resolution: 'refund_partial', refund_paisa: disputeRefund[booking.uuid] })">{{ t('app.puja.admin.resolution_refund_partial') }}</button>
                </div>
            </AppCard>
        </div>
        <nav v-if="pagination.last_page > 1" class="mt-6 flex items-center justify-between text-sm">
            <Link v-if="pagination.current_page > 1" :href="`/admin/puja?page=${pagination.current_page - 1}`" class="font-semibold text-royal-700">{{ t('app.common.previous') }}</Link><span v-else />
            <span class="text-navy-500">{{ pagination.current_page }} / {{ pagination.last_page }}</span>
            <Link v-if="pagination.current_page < pagination.last_page" :href="`/admin/puja?page=${pagination.current_page + 1}`" class="font-semibold text-royal-700">{{ t('app.common.next') }}</Link><span v-else />
        </nav>
    </AdminLayout>
</template>
