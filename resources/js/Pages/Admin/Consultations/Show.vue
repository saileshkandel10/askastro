<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { ArrowLeft, TriangleAlert } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import ConsultationStateBadge from '@/Components/Consultations/ConsultationStateBadge.vue';
import { disputeTone, formatDuration, formatMoney } from '@/composables/consultations';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    consultation: { type: Object, required: true },
    billing_logs: { type: Array, default: null },
    messages: { type: Array, default: null }, // newest-first
    messages_has_more: { type: Boolean, default: false },
    can: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const c = computed(() => props.consultation);
const orderedMessages = computed(() => [...(props.messages ?? [])].reverse());

const billingColumns = computed(() => [
    { key: 'period_index', label: t('app.consultation.billing_period') },
    { key: 'period_start', label: t('app.consultation.period_start') },
    { key: 'period_end', label: t('app.consultation.period_end') },
    { key: 'seconds', label: t('app.consultation.seconds'), align: 'right' },
    { key: 'amount_paisa', label: t('app.consultation.amount'), align: 'right' },
    { key: 'status', label: t('app.common.status') },
]);
const participantColumns = computed(() => [
    { key: 'role', label: t('app.consultation.participants') },
    { key: 'connection_status', label: t('app.consultation.connection') },
    { key: 'last_seen_at', label: t('app.consultation.last_seen') },
]);

// Manual adjustment (consultations.adjust): signed NPR in the form,
// integer paisa to the server; Inertia visit => redirect + flash.
const adjustAmount = ref('');
const adjustReason = ref('');
const adjusting = ref(false);
const adjustError = ref(null);

function submitAdjustment() {
    adjustError.value = null;
    adjusting.value = true;
    router.post(`/admin/consultations/${c.value.uuid}/adjust`, {
        amount_paisa: Math.round(Number(adjustAmount.value) * 100),
        reason: adjustReason.value,
    }, {
        preserveScroll: true,
        onSuccess: () => { adjustAmount.value = ''; adjustReason.value = ''; },
        onError: (errors) => {
            adjustError.value = Object.values(errors).flat().filter(Boolean).join(' ')
                || t('app.consultation.error_generic');
        },
        onFinish: () => { adjusting.value = false; },
    });
}
</script>

<template>
    <AdminLayout active="consultations">
        <Head :title="t('app.consultation.detail_title')" />
        <PageHeader :title="t('app.consultation.detail_title')" :subtitle="c.uuid">
            <template #actions>
                <AppButton href="/admin/consultations" variant="outline">
                    <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                    {{ t('app.consultation.back_to_consultations') }}
                </AppButton>
            </template>
        </PageHeader>

        <AppCard class="mt-6">
            <div class="flex flex-wrap items-center gap-2">
                <ConsultationStateBadge :state="c.state" />
                <AppBadge tone="royal">{{ t(`app.consultation.types.${c.type}`, c.type) }}</AppBadge>
                <AppBadge tone="gold">{{ t(`app.consultation.modes.${c.mode}`, c.mode) }}</AppBadge>
                <AppBadge v-if="c.dispute" :tone="disputeTone(c.dispute.status)">
                    {{ t('app.consultation.dispute_status_label') }}:
                    {{ t(`app.consultation.dispute_statuses.${c.dispute.status}`, c.dispute.status) }}
                </AppBadge>
            </div>
            <dl class="mt-5 grid grid-cols-2 gap-4 text-sm lg:grid-cols-4">
                <div>
                    <dt class="font-semibold text-navy-500">{{ t('app.consultation.customer_label') }}</dt>
                    <dd class="mt-0.5 font-semibold text-navy-900">{{ c.customer?.name }}</dd>
                </div>
                <div>
                    <dt class="font-semibold text-navy-500">{{ t('app.consultation.astrologer_label') }}</dt>
                    <dd class="mt-0.5 font-semibold text-navy-900">{{ c.astrologer?.name }}</dd>
                </div>
                <div>
                    <dt class="font-semibold text-navy-500">{{ t('app.consultation.created_at') }}</dt>
                    <dd class="mt-0.5 text-navy-900">{{ formatDateTime(c.created_at, locale) }}</dd>
                </div>
                <div v-if="c.scheduled_at">
                    <dt class="font-semibold text-navy-500">{{ t('app.consultation.scheduled_at') }}</dt>
                    <dd class="mt-0.5 text-navy-900">{{ formatDateTime(c.scheduled_at, locale) }}</dd>
                </div>
                <div v-if="c.ended_at">
                    <dt class="font-semibold text-navy-500">{{ t('app.consultation.ended_at') }}</dt>
                    <dd class="mt-0.5 text-navy-900">{{ formatDateTime(c.ended_at, locale) }}</dd>
                </div>
                <div>
                    <dt class="font-semibold text-navy-500">{{ t('app.consultation.rate_label') }}</dt>
                    <dd class="mt-0.5 text-navy-900">
                        {{ formatMoney(c.rate_paisa_per_minute, c.currency, locale) }}{{ t('app.astrologer.per_minute') }}
                    </dd>
                </div>
                <div>
                    <dt class="font-semibold text-navy-500">{{ t('app.consultation.duration') }}</dt>
                    <dd class="mt-0.5 text-navy-900">{{ formatDuration(c.summary?.duration_seconds ?? c.billed_seconds) }}</dd>
                </div>
                <div>
                    <dt class="font-semibold text-navy-500">{{ t('app.consultation.gross') }}</dt>
                    <dd class="mt-0.5 font-semibold text-navy-900">{{ formatMoney(c.gross_paisa, c.currency, locale) }}</dd>
                </div>
                <div>
                    <dt class="font-semibold text-navy-500">{{ t('app.consultation.commission') }}</dt>
                    <dd class="mt-0.5 text-navy-900">{{ formatMoney(c.commission_paisa, c.currency, locale) }}</dd>
                </div>
                <div>
                    <dt class="font-semibold text-navy-500">{{ t('app.consultation.report_net') }}</dt>
                    <dd class="mt-0.5 text-navy-900">{{ formatMoney(c.net_paisa, c.currency, locale) }}</dd>
                </div>
                <div v-if="c.held_paisa !== null && c.held_paisa !== undefined">
                    <dt class="font-semibold text-navy-500">{{ t('app.consultation.held_amount') }}</dt>
                    <dd class="mt-0.5 text-navy-900">{{ formatMoney(c.held_paisa, c.currency, locale) }}</dd>
                </div>
                <div v-if="c.summary?.invoice_number">
                    <dt class="font-semibold text-navy-500">{{ t('app.consultation.invoice_number') }}</dt>
                    <dd class="mt-0.5 text-navy-900">{{ c.summary.invoice_number }}</dd>
                </div>
            </dl>
            <p v-if="c.request_message" class="mt-4 rounded-control bg-ivory-100 p-3 text-sm text-navy-700">
                <span class="font-semibold">{{ t('app.consultation.request_message') }}:</span> {{ c.request_message }}
            </p>
        </AppCard>

        <h2 class="mt-8 font-display text-2xl font-semibold text-navy-900">{{ t('app.consultation.participants') }}</h2>
        <div class="mt-3">
            <DataTable :columns="participantColumns" :rows="c.participants ?? []" row-key="user_id" :empty-text="t('app.common.none')">
                <template #cell-role="{ row }">
                    {{ row.role === 'customer' ? c.customer?.name : c.astrologer?.name }}
                    <span class="text-navy-500">({{ t(`app.consultation.${row.role}_label`) }})</span>
                </template>
                <template #cell-connection_status="{ row }">
                    {{ t(`app.consultation.connection_statuses.${row.connection_status}`, row.connection_status) }}
                </template>
                <template #cell-last_seen_at="{ row }">
                    {{ row.last_seen_at ? formatDateTime(row.last_seen_at, locale) : '—' }}
                </template>
            </DataTable>
        </div>

        <h2 class="mt-8 font-display text-2xl font-semibold text-navy-900">{{ t('app.consultation.billing_logs') }}</h2>
        <p v-if="billing_logs === null" class="mt-3 rounded-control bg-ivory-100 px-4 py-3 text-sm text-navy-600">
            {{ t('app.consultation.billing_not_permitted') }}
        </p>
        <div v-else class="mt-3">
            <DataTable :columns="billingColumns" :rows="billing_logs" row-key="id" :empty-text="t('app.consultation.no_billing_logs')">
                <template #cell-period_start="{ row }">{{ formatDateTime(row.period_start, locale) }}</template>
                <template #cell-period_end="{ row }">{{ formatDateTime(row.period_end, locale) }}</template>
                <template #cell-amount_paisa="{ row }">{{ formatMoney(row.amount_paisa, c.currency, locale) }}</template>
                <template #cell-status="{ row }">{{ t(`app.consultation.billing_statuses.${row.status}`, row.status) }}</template>
            </DataTable>
        </div>

        <h2 class="mt-8 font-display text-2xl font-semibold text-navy-900">{{ t('app.consultation.messages_title') }}</h2>
        <p v-if="messages === null" class="mt-3 rounded-control bg-ivory-100 px-4 py-3 text-sm text-navy-600">
            {{ t('app.consultation.messages_not_permitted') }}
        </p>
        <AppCard v-else :padded="false" class="mt-3 overflow-hidden">
            <p class="flex items-center gap-2 border-b border-navy-100 bg-warning-50 px-5 py-3 text-sm font-medium text-warning-700" role="note">
                <TriangleAlert class="h-4 w-4 shrink-0" aria-hidden="true" />
                {{ t('app.consultation.messages_audit_note') }}
            </p>
            <div v-if="orderedMessages.length" class="max-h-[32rem] space-y-3 overflow-y-auto px-5 py-4">
                <div v-for="m in orderedMessages" :key="m.id" :class="['flex', m.sender_role === 'customer' ? 'justify-end' : 'justify-start']">
                    <div
                        :class="[
                            'max-w-[85%] rounded-card px-3.5 py-2.5 text-sm',
                            m.sender_role === 'customer' ? 'bg-royal-800 text-white' : 'bg-ivory-50 text-navy-900 ring-1 ring-ivory-200',
                        ]"
                    >
                        <p class="text-[11px] font-semibold uppercase tracking-wider opacity-70">
                            {{ m.sender_role === 'customer' ? c.customer?.name : m.sender_role === 'astrologer' ? c.astrologer?.name : m.sender_role }}
                            · {{ formatDateTime(m.created_at, locale) }}
                        </p>
                        <p v-if="m.body" class="mt-1 whitespace-pre-line break-words">{{ m.body }}</p>
                        <p v-for="a in m.attachments" :key="a.id" class="mt-1">
                            <a :href="a.download_url" class="font-semibold underline">{{ a.original_name }}</a>
                        </p>
                    </div>
                </div>
            </div>
            <p v-else class="px-5 py-8 text-center text-sm text-navy-500">{{ t('app.consultation.no_messages_admin') }}</p>
        </AppCard>

        <AppCard v-if="can.adjust" class="mt-8">
            <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.consultation.adjustment_title') }}</h2>
            <p class="mt-1 text-sm text-navy-600">{{ t('app.consultation.adjustment_hint') }}</p>
            <p v-if="adjustError" class="mt-3 rounded-control bg-danger-50 px-3 py-2 text-sm text-danger-700" role="alert">{{ adjustError }}</p>
            <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="submitAdjustment">
                <FormField id="adjust-amount" :label="t('app.consultation.adjustment_amount')">
                    <input id="adjust-amount" v-model="adjustAmount" type="number" step="0.01" required :class="inputClass" placeholder="100.00" />
                </FormField>
                <FormField id="adjust-reason" :label="t('app.consultation.adjustment_reason')">
                    <input id="adjust-reason" v-model="adjustReason" type="text" required maxlength="500" :class="inputClass" />
                </FormField>
                <div>
                    <AppButton type="submit" :loading="adjusting">{{ t('app.consultation.adjustment_submit') }}</AppButton>
                </div>
            </form>
        </AppCard>
    </AdminLayout>
</template>
