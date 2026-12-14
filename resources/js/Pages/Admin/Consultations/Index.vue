<script setup>
import { computed, reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Coins, Hourglass, MessageCircle, Scale, Sparkles, Wallet } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import ConsultationStateBadge from '@/Components/Consultations/ConsultationStateBadge.vue';
import { CONSULTATION_STATES, formatDuration, formatMoney } from '@/composables/consultations';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    consultations: { type: Array, default: () => [] },
    pagination: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    report: { type: Object, default: null },
    can: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();

const form = reactive({
    state: props.filters?.state ?? '',
    type: props.filters?.type ?? '',
    mode: props.filters?.mode ?? '',
    date_from: props.filters?.date_from ?? '',
    date_to: props.filters?.date_to ?? '',
    q: props.filters?.q ?? '',
});

function applyFilters() {
    const query = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== ''));
    router.get('/admin/consultations', query, { preserveState: true, preserveScroll: true });
}
function clearFilters() {
    Object.keys(form).forEach((k) => { form[k] = ''; });
    applyFilters();
}

const currency = computed(() => props.consultations[0]?.currency ?? 'NPR');
const columns = computed(() => [
    { key: 'session', label: t('app.consultation.session_uuid') },
    { key: 'customer', label: t('app.consultation.customer_label') },
    { key: 'astrologer', label: t('app.consultation.astrologer_label') },
    { key: 'type', label: t('app.consultation.filter_type') },
    { key: 'state', label: t('app.consultation.filter_state') },
    { key: 'created_at', label: t('app.consultation.created_at') },
    { key: 'gross', label: t('app.consultation.gross'), align: 'right' },
    { key: 'actions', label: t('app.common.actions'), align: 'right' },
]);
const byTypeColumns = computed(() => [
    { key: 'type', label: t('app.consultation.filter_type') },
    { key: 'sessions', label: t('app.consultation.sessions_count'), align: 'right' },
    { key: 'gross_paisa', label: t('app.consultation.report_gross'), align: 'right' },
    { key: 'commission_paisa', label: t('app.consultation.report_commission'), align: 'right' },
    { key: 'net_paisa', label: t('app.consultation.report_net'), align: 'right' },
]);
const byDayColumns = computed(() => [
    { key: 'day', label: t('app.consultation.day') },
    { key: 'sessions', label: t('app.consultation.sessions_count'), align: 'right' },
    { key: 'gross_paisa', label: t('app.consultation.report_gross'), align: 'right' },
    { key: 'commission_paisa', label: t('app.consultation.report_commission'), align: 'right' },
    { key: 'net_paisa', label: t('app.consultation.report_net'), align: 'right' },
]);
</script>

<template>
    <AdminLayout active="consultations">
        <Head :title="t('app.consultation.admin_title')" />
        <PageHeader :title="t('app.consultation.admin_title')" :subtitle="t('app.consultation.admin_subtitle')">
            <template #actions>
                <AppButton href="/admin/consultations/disputes" variant="secondary">
                    <Scale class="h-4 w-4" aria-hidden="true" />
                    {{ t('app.consultation.disputes_title') }}
                    <span v-if="report?.open_disputes">({{ report.open_disputes }})</span>
                </AppButton>
            </template>
        </PageHeader>

        <!-- Billing report (consultations.billing.view) -->
        <template v-if="report">
            <h2 class="mt-8 font-display text-2xl font-semibold text-navy-900">{{ t('app.consultation.report_title') }}</h2>
            <div class="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <StatCard :label="t('app.consultation.report_sessions')" :value="report.totals.sessions" :icon="MessageCircle" />
                <StatCard :label="t('app.consultation.report_billed')" :value="formatDuration(report.totals.billed_seconds)" :icon="Hourglass" />
                <StatCard :label="t('app.consultation.open_disputes')" :value="report.open_disputes" :icon="Scale" />
                <StatCard :label="t('app.consultation.report_gross')" :value="formatMoney(report.totals.gross_paisa, currency, locale)" :icon="Wallet" />
                <StatCard :label="t('app.consultation.report_commission')" :value="formatMoney(report.totals.commission_paisa, currency, locale)" :icon="Coins" />
                <StatCard :label="t('app.consultation.report_net')" :value="formatMoney(report.totals.net_paisa, currency, locale)" :icon="Sparkles" />
            </div>
            <div v-if="report.by_type.length || report.by_day.length" class="mt-5 grid gap-5 lg:grid-cols-2">
                <div v-if="report.by_type.length">
                    <h3 class="mb-2 font-display text-lg font-semibold text-navy-900">{{ t('app.consultation.by_type') }}</h3>
                    <DataTable :columns="byTypeColumns" :rows="report.by_type" row-key="type" :empty-text="t('app.consultation.no_consultations')">
                        <template #cell-type="{ row }">{{ t(`app.consultation.types.${row.type}`, row.type) }}</template>
                        <template #cell-gross_paisa="{ row }">{{ formatMoney(row.gross_paisa, currency, locale) }}</template>
                        <template #cell-commission_paisa="{ row }">{{ formatMoney(row.commission_paisa, currency, locale) }}</template>
                        <template #cell-net_paisa="{ row }">{{ formatMoney(row.net_paisa, currency, locale) }}</template>
                    </DataTable>
                </div>
                <div v-if="report.by_day.length">
                    <h3 class="mb-2 font-display text-lg font-semibold text-navy-900">{{ t('app.consultation.by_day') }}</h3>
                    <DataTable :columns="byDayColumns" :rows="report.by_day" row-key="day" :empty-text="t('app.consultation.no_consultations')">
                        <template #cell-gross_paisa="{ row }">{{ formatMoney(row.gross_paisa, currency, locale) }}</template>
                        <template #cell-commission_paisa="{ row }">{{ formatMoney(row.commission_paisa, currency, locale) }}</template>
                        <template #cell-net_paisa="{ row }">{{ formatMoney(row.net_paisa, currency, locale) }}</template>
                    </DataTable>
                </div>
            </div>
        </template>

        <!-- Filters -->
        <AppCard class="mt-8">
            <form class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="applyFilters">
                <div class="lg:col-span-3">
                    <label for="filter-q" class="block text-sm font-semibold text-navy-800">{{ t('app.common.filter') }}</label>
                    <input id="filter-q" v-model="form.q" type="search" :class="[inputClass, 'mt-1.5']" :placeholder="t('app.consultation.search_placeholder')" />
                </div>
                <div>
                    <label for="filter-state" class="block text-sm font-semibold text-navy-800">{{ t('app.consultation.filter_state') }}</label>
                    <select id="filter-state" v-model="form.state" :class="[inputClass, 'mt-1.5']">
                        <option value="">{{ t('app.consultation.all_states') }}</option>
                        <option v-for="s in CONSULTATION_STATES" :key="s" :value="s">{{ t(`app.consultation.states.${s}`, s) }}</option>
                    </select>
                </div>
                <div>
                    <label for="filter-type" class="block text-sm font-semibold text-navy-800">{{ t('app.consultation.filter_type') }}</label>
                    <select id="filter-type" v-model="form.type" :class="[inputClass, 'mt-1.5']">
                        <option value="">{{ t('app.consultation.all_types') }}</option>
                        <option v-for="ty in ['chat', 'audio', 'video']" :key="ty" :value="ty">{{ t(`app.consultation.types.${ty}`) }}</option>
                    </select>
                </div>
                <div>
                    <label for="filter-mode" class="block text-sm font-semibold text-navy-800">{{ t('app.consultation.filter_mode') }}</label>
                    <select id="filter-mode" v-model="form.mode" :class="[inputClass, 'mt-1.5']">
                        <option value="">{{ t('app.consultation.all_modes') }}</option>
                        <option v-for="m in ['instant', 'scheduled', 'free_intro']" :key="m" :value="m">{{ t(`app.consultation.modes.${m}`) }}</option>
                    </select>
                </div>
                <div>
                    <label for="filter-from" class="block text-sm font-semibold text-navy-800">{{ t('app.consultation.date_from') }}</label>
                    <input id="filter-from" v-model="form.date_from" type="date" :class="[inputClass, 'mt-1.5']" />
                </div>
                <div>
                    <label for="filter-to" class="block text-sm font-semibold text-navy-800">{{ t('app.consultation.date_to') }}</label>
                    <input id="filter-to" v-model="form.date_to" type="date" :class="[inputClass, 'mt-1.5']" />
                </div>
                <div class="flex items-end gap-2">
                    <AppButton type="submit">{{ t('app.common.apply') }}</AppButton>
                    <AppButton type="button" variant="ghost" @click="clearFilters">{{ t('app.common.clear_filters') }}</AppButton>
                </div>
            </form>
        </AppCard>

        <div class="mt-5">
            <DataTable :columns="columns" :rows="consultations" row-key="uuid" :empty-text="t('app.consultation.no_consultations')" :caption="t('app.consultation.admin_title')">
                <template #cell-session="{ row }">
                    <span class="font-mono text-xs">{{ row.uuid.slice(0, 8) }}</span>
                </template>
                <template #cell-customer="{ row }">{{ row.customer?.name }}</template>
                <template #cell-astrologer="{ row }">{{ row.astrologer?.name }}</template>
                <template #cell-type="{ row }">
                    {{ t(`app.consultation.types.${row.type}`, row.type) }}
                    <span class="text-navy-500">· {{ t(`app.consultation.modes.${row.mode}`, row.mode) }}</span>
                </template>
                <template #cell-state="{ row }"><ConsultationStateBadge :state="row.state" /></template>
                <template #cell-created_at="{ row }">{{ formatDateTime(row.created_at, locale) }}</template>
                <template #cell-gross="{ row }">{{ formatMoney(row.gross_paisa, row.currency, locale) }}</template>
                <template #cell-actions="{ row }">
                    <Link :href="`/admin/consultations/${row.uuid}`" class="font-semibold text-royal-800 underline">
                        {{ t('app.common.view') }}
                    </Link>
                </template>
            </DataTable>
        </div>

        <div class="mt-5">
            <Pagination
                :links="pagination.links"
                :previous-label="t('app.common.previous')"
                :next-label="t('app.common.next')"
                :nav-label="t('app.common.pagination')"
            />
        </div>
    </AdminLayout>
</template>
