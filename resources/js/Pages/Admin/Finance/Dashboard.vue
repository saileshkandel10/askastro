<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Download, Scale, Search, Wallet } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    report: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    transactions: { type: Object, default: () => ({ data: [], links: [] }) },
    withdrawals: { type: Array, default: () => [] },
    payments: { type: Array, default: () => [] },
    commissionRules: { type: Array, default: () => [] },
    packages: { type: Array, default: () => [] },
    rates: { type: Array, default: () => [] },
});

const { t, locale } = useI18n();
const currency = computed(() => props.report.currency || props.filters.currency || 'NPR');

function money(paisa, code) {
    return `${code || currency.value} ${((Number(paisa) || 0) / 100).toLocaleString(locale.value, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
const toPaisa = (npr) => (npr === '' || npr === null || npr === undefined ? null : Math.round(Number(npr) * 100));
function statusTone(status) {
    return { completed: 'success', verified: 'success', paid: 'success', approved: 'success', pending: 'warning', processing: 'warning', initiated: 'warning', awaiting_verification: 'warning', failed: 'danger', cancelled: 'danger', expired: 'danger', rejected: 'danger', refunded: 'royal', partially_refunded: 'royal' }[status] || 'neutral';
}
const statusLabel = (s) => t(`app.finance.statuses.${s}`, s || '');
const providerLabel = (p) => t(`app.finance.providers.${p}`, p || '');

// ---- filters / search / export ----
const filterForm = reactive({
    from: props.filters.from || '',
    to: props.filters.to || '',
    currency: props.filters.currency || currency.value,
    search: props.filters.search || '',
});
function applyFilters() {
    const params = Object.fromEntries(Object.entries(filterForm).filter(([, v]) => v !== ''));
    router.get('/admin/finance', params, { preserveState: true, preserveScroll: true });
}
const exportQuery = computed(() => {
    const params = new URLSearchParams(Object.entries(filterForm).filter(([, v]) => v !== ''));
    const qs = params.toString();
    return qs ? `?${qs}` : '';
});

// ---- confirm dialog ----
const confirm = ref({ open: false, title: '', danger: false, action: null });
function askConfirm(title, action, danger = false) {
    confirm.value = { open: true, title, danger, action };
}
function runConfirm() {
    const action = confirm.value.action;
    confirm.value.open = false;
    if (action) action();
}
const post = (url, data = {}) => router.post(url, data, { preserveScroll: true });

// ---- withdrawals ----
const rejectReasons = reactive({});
const paidReferences = reactive({});
const approveWithdrawal = (w) => askConfirm(t('app.finance.confirm_approve_withdrawal'),
    () => post(`/admin/finance/withdrawals/${w.uuid}/approve`));
const rejectWithdrawal = (w) => post(`/admin/finance/withdrawals/${w.uuid}/reject`, { reason: rejectReasons[w.uuid] || '' });
const markPaid = (w) => askConfirm(t('app.finance.confirm_mark_paid'),
    () => post(`/admin/finance/withdrawals/${w.uuid}/mark-paid`, { reference: paidReferences[w.uuid] || '' }));

// ---- payments: refund + manual verification ----
const refundInputs = reactive({});
const manualReasons = reactive({});
function refundInput(uuid) {
    if (!refundInputs[uuid]) refundInputs[uuid] = { amount_npr: '', reason: '', manual_reference: '' };
    return refundInputs[uuid];
}
function refundPayment(p) {
    const input = refundInput(p.uuid);
    askConfirm(t('app.finance.confirm_refund'), () => post(`/admin/finance/payments/${p.uuid}/refund`, {
        amount_paisa: toPaisa(input.amount_npr),
        reason: input.reason,
        manual_reference: input.manual_reference || null,
    }), true);
}
const manualPayments = computed(() => props.payments.filter(
    (p) => p.status === 'awaiting_verification' || (p.provider === 'manual' && p.status === 'pending'),
));
const verifyManual = (p) => askConfirm(t('app.finance.confirm_verify_manual'),
    () => post(`/admin/finance/payments/${p.uuid}/verify-manual`, { approve: true, reason: manualReasons[p.uuid] || null }));
const rejectManual = (p) => askConfirm(t('app.finance.confirm_reject_manual'),
    () => post(`/admin/finance/payments/${p.uuid}/verify-manual`, { approve: false, reason: manualReasons[p.uuid] || '' }), true);

// ---- commission rules ----
const ruleForm = useForm({
    name: '', scope: 'global', service: '', percent: '', fixed_npr: '', min_npr: '', max_npr: '',
    priority: 0, is_active: true,
});
function submitRule() {
    ruleForm.transform((data) => ({
        name: data.name,
        scope: data.scope,
        service: data.service || null,
        percent_bps: Math.round(Number(data.percent) * 100),
        fixed_paisa: toPaisa(data.fixed_npr),
        min_paisa: toPaisa(data.min_npr),
        max_paisa: toPaisa(data.max_npr),
        priority: Number(data.priority) || 0,
        is_active: data.is_active,
    })).post('/admin/finance/commission-rules', { preserveScroll: true, onSuccess: () => ruleForm.reset() });
}
const deleteRule = (rule) => askConfirm(t('app.finance.confirm_delete_rule'),
    () => router.delete(`/admin/finance/commission-rules/${rule.id}`, { preserveScroll: true }), true);

// ---- coin packages ----
const packageForm = useForm({ slug: '', name_en: '', price_npr: '', currency: 'NPR', coins: '', bonus_coins: 0, is_active: true });
function submitPackage() {
    packageForm.transform((data) => ({
        slug: data.slug,
        name_en: data.name_en,
        price_paisa: toPaisa(data.price_npr),
        currency: data.currency,
        coins: Number(data.coins),
        bonus_coins: Number(data.bonus_coins) || 0,
        is_active: data.is_active,
    })).post('/admin/finance/packages', { preserveScroll: true, onSuccess: () => packageForm.reset() });
}
const deletePackage = (pkg) => askConfirm(t('app.finance.confirm_delete_package'),
    () => router.delete(`/admin/finance/packages/${pkg.id}`, { preserveScroll: true }), true);

// ---- FX rates ----
const rateForm = useForm({ base_currency: 'USD', quote_currency: 'NPR', rate: '', source: '' });
function submitRate() {
    rateForm.transform((data) => ({ ...data, rate: Number(data.rate) }))
        .post('/admin/finance/rates', { preserveScroll: true, onSuccess: () => rateForm.reset('rate', 'source') });
}

// ---- wallet adjustment ----
const adjustForm = useForm({ user_id: '', amount_npr: '', reason: '' });
function submitAdjust() {
    askConfirm(t('app.finance.confirm_adjust'), () => {
        adjustForm.transform((data) => ({
            user_id: Number(data.user_id),
            amount_paisa: Math.round(Number(data.amount_npr) * 100),
            reason: data.reason,
        })).post('/admin/finance/adjust', { preserveScroll: true, onSuccess: () => adjustForm.reset() });
    }, true);
}

const providerRows = computed(() => (props.report.payments_by_provider || []).map((r) => ({
    id: `${r.provider}-${r.status}`, ...r,
})));
const reconciliation = computed(() => props.report.reconciliation || {});
const headingClass = 'mb-4 font-display text-2xl font-semibold text-navy-900';
</script>

<template>
    <AdminLayout active="finance">
        <Head :title="t('app.finance.admin_finance')" />
        <PageHeader :title="t('app.finance.admin_finance')" :subtitle="t('app.finance.admin_finance_subtitle')">
            <template #actions>
                <a :href="`/admin/finance/export/transactions${exportQuery}`"
                    class="inline-flex min-h-11 items-center gap-2 rounded-control border border-navy-200 bg-white px-4 py-2.5 text-sm font-semibold text-navy-900 hover:border-gold-500">
                    <Download class="h-4 w-4" aria-hidden="true" />{{ t('app.finance.export_transactions') }}
                </a>
                <a :href="`/admin/finance/export/withdrawals${exportQuery}`"
                    class="inline-flex min-h-11 items-center gap-2 rounded-control border border-navy-200 bg-white px-4 py-2.5 text-sm font-semibold text-navy-900 hover:border-gold-500">
                    <Download class="h-4 w-4" aria-hidden="true" />{{ t('app.finance.export_withdrawals') }}
                </a>
            </template>
        </PageHeader>

        <form class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5" role="search" @submit.prevent="applyFilters">
            <FormField id="filter-from" :label="t('app.finance.from')">
                <input id="filter-from" v-model="filterForm.from" type="date" :class="inputClass" />
            </FormField>
            <FormField id="filter-to" :label="t('app.finance.to')">
                <input id="filter-to" v-model="filterForm.to" type="date" :class="inputClass" />
            </FormField>
            <FormField id="filter-currency" :label="t('app.finance.currency')">
                <input id="filter-currency" v-model="filterForm.currency" type="text" maxlength="3" :class="inputClass" />
            </FormField>
            <FormField id="filter-search" :label="t('app.finance.search')">
                <input id="filter-search" v-model="filterForm.search" type="search"
                    :placeholder="t('app.finance.search_placeholder')" :class="inputClass" />
            </FormField>
            <div class="flex items-end">
                <AppButton type="submit" variant="secondary">
                    <Search class="h-4 w-4" aria-hidden="true" />{{ t('app.common.filter') }}
                </AppButton>
            </div>
        </form>

        <section class="mt-8 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard :label="t('app.finance.total_recharge')" :value="money(report.total_recharge_paisa)"
                :hint="`${t('app.finance.recharge_count')}: ${report.recharge_count ?? 0}`" :icon="Wallet" />
            <StatCard :label="t('app.finance.consultation_revenue')" :value="money(report.consultation_revenue_paisa)" />
            <StatCard :label="t('app.finance.platform_commission')" :value="money(report.platform_commission_paisa)" />
            <StatCard :label="t('app.finance.astrologer_payable')" :value="money(report.astrologer_payable_paisa)" />
            <StatCard :label="t('app.finance.customer_wallet_liability')" :value="money(report.customer_wallet_liability_paisa)" />
            <StatCard :label="t('app.finance.pending_withdrawals')" :value="money(report.pending_withdrawals_paisa)"
                :hint="`${t('app.finance.count')}: ${report.pending_withdrawals_count ?? 0}`" />
            <StatCard :label="t('app.finance.refunds')" :value="money(report.refunds_paisa)" />
            <StatCard :label="t('app.finance.payment_failures')" :value="report.payment_failures ?? 0" />
        </section>

        <div class="mt-8 grid gap-6 xl:grid-cols-2">
            <AppCard>
                <div class="flex items-center gap-2">
                    <Scale class="h-5 w-5 text-gold-600" aria-hidden="true" />
                    <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.finance.reconciliation') }}</h2>
                </div>
                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="font-semibold text-navy-500">{{ t('app.finance.wallets_checked') }}</dt><dd class="text-navy-900">{{ reconciliation.wallets_checked ?? 0 }}</dd></div>
                    <div>
                        <dt class="font-semibold text-navy-500">{{ t('app.finance.wallets_drifted') }}</dt>
                        <dd><AppBadge :tone="(reconciliation.wallets_drifted ?? 0) > 0 ? 'danger' : 'success'">{{ reconciliation.wallets_drifted ?? 0 }}</AppBadge></dd>
                    </div>
                    <div>
                        <dt class="font-semibold text-navy-500">{{ t('app.finance.trial_balance') }}</dt>
                        <dd><AppBadge :tone="reconciliation.trial_balance_ok ? 'success' : 'danger'">
                            {{ reconciliation.trial_balance_ok ? t('app.finance.trial_balance_ok') : t('app.finance.trial_balance_failed') }}
                        </AppBadge></dd>
                    </div>
                    <div><dt class="font-semibold text-navy-500">{{ t('app.finance.total_debits') }}</dt><dd class="text-navy-900">{{ money(reconciliation.trial_balance_debits_paisa) }}</dd></div>
                    <div><dt class="font-semibold text-navy-500">{{ t('app.finance.total_credits') }}</dt><dd class="text-navy-900">{{ money(reconciliation.trial_balance_credits_paisa) }}</dd></div>
                </dl>
            </AppCard>

            <section aria-labelledby="provider-breakdown-heading">
                <h2 id="provider-breakdown-heading" :class="headingClass">{{ t('app.finance.provider_breakdown') }}</h2>
                <DataTable :columns="[
                        { key: 'provider', label: t('app.finance.provider') },
                        { key: 'status', label: t('app.common.status') },
                        { key: 'total', label: t('app.finance.count'), align: 'right' },
                        { key: 'amount_paisa', label: t('app.finance.amount'), align: 'right' },
                    ]" :rows="providerRows" :empty-text="t('app.finance.no_payments')">
                    <template #cell-provider="{ row }">{{ providerLabel(row.provider) }}</template>
                    <template #cell-status="{ row }"><AppBadge :tone="statusTone(row.status)">{{ statusLabel(row.status) }}</AppBadge></template>
                    <template #cell-amount_paisa="{ row }">{{ money(row.amount_paisa) }}</template>
                </DataTable>
            </section>
        </div>

        <section class="mt-8" aria-labelledby="manual-heading">
            <h2 id="manual-heading" :class="headingClass">{{ t('app.finance.manual_verification') }}</h2>
            <DataTable :columns="[
                    { key: 'created_at', label: t('app.finance.date') },
                    { key: 'user_name', label: t('app.finance.user') },
                    { key: 'amount_paisa', label: t('app.finance.amount'), align: 'right' },
                    { key: 'status', label: t('app.common.status') },
                    { key: 'actions', label: t('app.common.actions') },
                ]" :rows="manualPayments" row-key="uuid" :empty-text="t('app.finance.no_manual_payments')">
                <template #cell-created_at="{ row }">{{ formatDateTime(row.created_at, locale) }}</template>
                <template #cell-amount_paisa="{ row }">{{ money(row.amount_paisa, row.currency) }}</template>
                <template #cell-status="{ row }"><AppBadge :tone="statusTone(row.status)">{{ statusLabel(row.status) }}</AppBadge></template>
                <template #cell-actions="{ row }">
                    <div class="flex flex-wrap items-center gap-2">
                        <input v-model="manualReasons[row.uuid]" type="text" :placeholder="t('app.finance.reason')"
                            :aria-label="t('app.finance.reason')" :class="[inputClass, 'w-44']" />
                        <AppButton size="sm" @click="verifyManual(row)">{{ t('app.finance.verify') }}</AppButton>
                        <AppButton size="sm" variant="danger" @click="rejectManual(row)">{{ t('app.finance.reject_manual') }}</AppButton>
                    </div>
                </template>
            </DataTable>
        </section>

        <section class="mt-8" aria-labelledby="withdrawals-heading">
            <h2 id="withdrawals-heading" :class="headingClass">{{ t('app.finance.all_withdrawals') }}</h2>
            <DataTable :columns="[
                    { key: 'created_at', label: t('app.finance.date') },
                    { key: 'user_name', label: t('app.finance.user') },
                    { key: 'amount_paisa', label: t('app.finance.amount'), align: 'right' },
                    { key: 'payout_method_type', label: t('app.finance.payout_method') },
                    { key: 'status', label: t('app.common.status') },
                    { key: 'actions', label: t('app.common.actions') },
                ]" :rows="withdrawals" row-key="uuid" :empty-text="t('app.finance.no_withdrawals')">
                <template #cell-created_at="{ row }">{{ formatDateTime(row.created_at, locale) }}</template>
                <template #cell-amount_paisa="{ row }">{{ money(row.amount_paisa, row.currency) }}</template>
                <template #cell-payout_method_type="{ row }">
                    {{ t(`app.finance.payout_types.${row.payout_method_type}`, row.payout_method_type || '') }}
                    <span v-if="row.masked_account" class="text-navy-500">· {{ row.masked_account }}</span>
                </template>
                <template #cell-status="{ row }"><AppBadge :tone="statusTone(row.status)">{{ statusLabel(row.status) }}</AppBadge></template>
                <template #cell-actions="{ row }">
                    <div v-if="row.status === 'pending'" class="flex flex-wrap items-center gap-2">
                        <AppButton size="sm" @click="approveWithdrawal(row)">{{ t('app.finance.approve') }}</AppButton>
                        <input v-model="rejectReasons[row.uuid]" type="text" :placeholder="t('app.finance.reason')"
                            :aria-label="t('app.finance.reason')" :class="[inputClass, 'w-40']" />
                        <AppButton size="sm" variant="danger" @click="rejectWithdrawal(row)">{{ t('app.finance.reject') }}</AppButton>
                    </div>
                    <div v-else-if="row.status === 'approved'" class="flex flex-wrap items-center gap-2">
                        <input v-model="paidReferences[row.uuid]" type="text" :placeholder="t('app.finance.payout_reference')"
                            :aria-label="t('app.finance.payout_reference')" :class="[inputClass, 'w-44']" />
                        <AppButton size="sm" @click="markPaid(row)">{{ t('app.finance.mark_paid') }}</AppButton>
                    </div>
                    <span v-else class="text-navy-400">—</span>
                </template>
            </DataTable>
        </section>

        <section class="mt-8" aria-labelledby="payments-heading">
            <h2 id="payments-heading" :class="headingClass">{{ t('app.finance.all_payments') }}</h2>
            <DataTable :columns="[
                    { key: 'created_at', label: t('app.finance.date') },
                    { key: 'user_name', label: t('app.finance.user') },
                    { key: 'provider', label: t('app.finance.provider') },
                    { key: 'purpose', label: t('app.finance.purpose') },
                    { key: 'amount_paisa', label: t('app.finance.amount'), align: 'right' },
                    { key: 'status', label: t('app.common.status') },
                    { key: 'actions', label: t('app.common.actions') },
                ]" :rows="payments" row-key="uuid" :empty-text="t('app.finance.no_payments')">
                <template #cell-created_at="{ row }">{{ formatDateTime(row.created_at, locale) }}</template>
                <template #cell-provider="{ row }">{{ providerLabel(row.provider) }}</template>
                <template #cell-purpose="{ row }">{{ t(`app.finance.purposes.${row.purpose}`, row.purpose || '') }}</template>
                <template #cell-amount_paisa="{ row }">{{ money(row.amount_paisa, row.currency) }}</template>
                <template #cell-status="{ row }"><AppBadge :tone="statusTone(row.status)">{{ statusLabel(row.status) }}</AppBadge></template>
                <template #cell-actions="{ row }">
                    <div v-if="row.status === 'completed'" class="flex flex-wrap items-center gap-2">
                        <input v-model="refundInput(row.uuid).amount_npr" type="number" min="0" step="0.01"
                            :placeholder="t('app.finance.refund_amount')" :aria-label="t('app.finance.refund_amount')"
                            :class="[inputClass, 'w-36']" />
                        <input v-model="refundInput(row.uuid).reason" type="text" :placeholder="t('app.finance.reason')"
                            :aria-label="t('app.finance.reason')" :class="[inputClass, 'w-36']" />
                        <input v-model="refundInput(row.uuid).manual_reference" type="text"
                            :placeholder="t('app.finance.manual_reference')" :aria-label="t('app.finance.manual_reference')"
                            :class="[inputClass, 'w-36']" />
                        <AppButton size="sm" variant="danger" @click="refundPayment(row)">{{ t('app.finance.refund') }}</AppButton>
                    </div>
                    <span v-else class="text-navy-400">—</span>
                </template>
            </DataTable>
        </section>

        <section class="mt-8" aria-labelledby="transactions-heading">
            <h2 id="transactions-heading" :class="headingClass">{{ t('app.finance.transaction_history') }}</h2>
            <DataTable :columns="[
                    { key: 'created_at', label: t('app.finance.date') },
                    { key: 'user_name', label: t('app.finance.user') },
                    { key: 'type', label: t('app.finance.type') },
                    { key: 'bucket', label: t('app.finance.bucket') },
                    { key: 'description', label: t('app.finance.description') },
                    { key: 'amount_paisa', label: t('app.finance.amount'), align: 'right' },
                    { key: 'balance_after_paisa', label: t('app.finance.balance_after'), align: 'right' },
                ]" :rows="transactions.data || []" :empty-text="t('app.finance.no_transactions')">
                <template #cell-created_at="{ row }">{{ formatDateTime(row.created_at, locale) }}</template>
                <template #cell-type="{ row }">{{ t(`app.finance.types.${row.type}`, row.type || '') }}</template>
                <template #cell-bucket="{ row }"><AppBadge tone="neutral">{{ t(`app.finance.buckets.${row.bucket}`, row.bucket || '') }}</AppBadge></template>
                <template #cell-amount_paisa="{ row }">{{ money(row.amount_paisa, row.currency) }}</template>
                <template #cell-balance_after_paisa="{ row }">{{ money(row.balance_after_paisa, row.currency) }}</template>
            </DataTable>
            <Pagination class="mt-4" :links="transactions.links || []"
                :previous-label="t('app.common.previous')" :next-label="t('app.common.next')" :nav-label="t('app.common.pagination')" />
        </section>

        <div class="mt-8 grid gap-6 xl:grid-cols-2">
            <section aria-labelledby="commission-heading">
                <h2 id="commission-heading" :class="headingClass">{{ t('app.finance.commission_rules') }}</h2>
                <DataTable :columns="[
                        { key: 'name', label: t('app.finance.rule_name') },
                        { key: 'scope', label: t('app.finance.scope') },
                        { key: 'percent_bps', label: t('app.finance.percent'), align: 'right' },
                        { key: 'priority', label: t('app.finance.priority'), align: 'right' },
                        { key: 'is_active', label: t('app.common.status') },
                        { key: 'actions', label: t('app.common.actions') },
                    ]" :rows="commissionRules" :empty-text="t('app.finance.no_commission_rules')">
                    <template #cell-scope="{ row }">
                        {{ t(`app.finance.scopes.${row.scope}`, row.scope || '') }}
                        <span v-if="row.service" class="text-navy-500">· {{ t(`app.finance.services.${row.service}`, row.service) }}</span>
                    </template>
                    <template #cell-percent_bps="{ row }">{{ ((row.percent_bps || 0) / 100).toFixed(2) }}%</template>
                    <template #cell-is_active="{ row }">
                        <AppBadge :tone="row.is_active ? 'success' : 'neutral'">
                            {{ row.is_active ? t('app.finance.active') : t('app.finance.inactive') }}
                        </AppBadge>
                    </template>
                    <template #cell-actions="{ row }">
                        <AppButton size="sm" variant="danger" @click="deleteRule(row)">{{ t('app.finance.delete_rule') }}</AppButton>
                    </template>
                </DataTable>
                <AppCard class="mt-4">
                    <h3 class="font-display text-xl font-semibold text-navy-900">{{ t('app.finance.add_commission_rule') }}</h3>
                    <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="submitRule">
                        <FormField id="rule-name" :label="t('app.finance.rule_name')" :error="ruleForm.errors.name">
                            <input id="rule-name" v-model="ruleForm.name" type="text" required :class="inputClass" />
                        </FormField>
                        <FormField id="rule-scope" :label="t('app.finance.scope')" :error="ruleForm.errors.scope">
                            <select id="rule-scope" v-model="ruleForm.scope" required :class="inputClass">
                                <option v-for="scope in ['global', 'service', 'astrologer', 'country', 'promotional']" :key="scope" :value="scope">
                                    {{ t(`app.finance.scopes.${scope}`) }}
                                </option>
                            </select>
                        </FormField>
                        <FormField id="rule-service" :label="t('app.finance.service')" :error="ruleForm.errors.service">
                            <select id="rule-service" v-model="ruleForm.service" :class="inputClass">
                                <option value="">{{ t('app.common.all') }}</option>
                                <option v-for="service in ['chat', 'audio', 'video', 'consultation', 'puja', 'shop', 'course', 'ai']" :key="service" :value="service">
                                    {{ t(`app.finance.services.${service}`) }}
                                </option>
                            </select>
                        </FormField>
                        <FormField id="rule-percent" :label="t('app.finance.percent')" :error="ruleForm.errors.percent_bps">
                            <input id="rule-percent" v-model="ruleForm.percent" type="number" min="0" max="100" step="0.01" required :class="inputClass" />
                        </FormField>
                        <FormField id="rule-fixed" :label="t('app.finance.fixed_amount')" :error="ruleForm.errors.fixed_paisa">
                            <input id="rule-fixed" v-model="ruleForm.fixed_npr" type="number" min="0" step="0.01" :class="inputClass" />
                        </FormField>
                        <FormField id="rule-min" :label="t('app.finance.min_amount')" :error="ruleForm.errors.min_paisa">
                            <input id="rule-min" v-model="ruleForm.min_npr" type="number" min="0" step="0.01" :class="inputClass" />
                        </FormField>
                        <FormField id="rule-max" :label="t('app.finance.max_amount')" :error="ruleForm.errors.max_paisa">
                            <input id="rule-max" v-model="ruleForm.max_npr" type="number" min="0" step="0.01" :class="inputClass" />
                        </FormField>
                        <FormField id="rule-priority" :label="t('app.finance.priority')" :error="ruleForm.errors.priority">
                            <input id="rule-priority" v-model="ruleForm.priority" type="number" step="1" :class="inputClass" />
                        </FormField>
                        <label class="flex min-h-11 items-center gap-2 text-sm font-medium text-navy-800">
                            <input v-model="ruleForm.is_active" type="checkbox"
                                class="h-5 w-5 rounded border-navy-300 text-royal-800 focus:ring-gold-500" />
                            {{ t('app.finance.active') }}
                        </label>
                        <div class="flex items-end">
                            <AppButton type="submit" variant="secondary" :loading="ruleForm.processing">{{ t('app.finance.add_commission_rule') }}</AppButton>
                        </div>
                    </form>
                </AppCard>
            </section>

            <div class="space-y-8">
                <section aria-labelledby="packages-heading">
                    <h2 id="packages-heading" :class="headingClass">{{ t('app.finance.coin_packages') }}</h2>
                    <DataTable :columns="[
                            { key: 'name_en', label: t('app.finance.package_name') },
                            { key: 'price_paisa', label: t('app.finance.price'), align: 'right' },
                            { key: 'coins', label: t('app.finance.coins'), align: 'right' },
                            { key: 'bonus_coins', label: t('app.finance.bonus_coins'), align: 'right' },
                            { key: 'is_active', label: t('app.common.status') },
                            { key: 'actions', label: t('app.common.actions') },
                        ]" :rows="packages" :empty-text="t('app.finance.no_packages')">
                        <template #cell-price_paisa="{ row }">{{ money(row.price_paisa, row.currency) }}</template>
                        <template #cell-is_active="{ row }">
                            <AppBadge :tone="row.is_active ? 'success' : 'neutral'">
                                {{ row.is_active ? t('app.finance.active') : t('app.finance.inactive') }}
                            </AppBadge>
                        </template>
                        <template #cell-actions="{ row }">
                            <AppButton size="sm" variant="danger" @click="deletePackage(row)">{{ t('app.finance.delete_package') }}</AppButton>
                        </template>
                    </DataTable>
                    <AppCard class="mt-4">
                        <h3 class="font-display text-xl font-semibold text-navy-900">{{ t('app.finance.add_package') }}</h3>
                        <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="submitPackage">
                            <FormField id="package-name" :label="t('app.finance.package_name')" :error="packageForm.errors.name_en">
                                <input id="package-name" v-model="packageForm.name_en" type="text" required :class="inputClass" />
                            </FormField>
                            <FormField id="package-slug" :label="t('app.finance.slug')" :error="packageForm.errors.slug">
                                <input id="package-slug" v-model="packageForm.slug" type="text" required :class="inputClass" />
                            </FormField>
                            <FormField id="package-price" :label="t('app.finance.price')" :error="packageForm.errors.price_paisa">
                                <input id="package-price" v-model="packageForm.price_npr" type="number" min="0" step="0.01" required :class="inputClass" />
                            </FormField>
                            <FormField id="package-currency" :label="t('app.finance.currency')" :error="packageForm.errors.currency">
                                <input id="package-currency" v-model="packageForm.currency" type="text" maxlength="3" required :class="inputClass" />
                            </FormField>
                            <FormField id="package-coins" :label="t('app.finance.coins')" :error="packageForm.errors.coins">
                                <input id="package-coins" v-model="packageForm.coins" type="number" min="1" step="1" required :class="inputClass" />
                            </FormField>
                            <FormField id="package-bonus" :label="t('app.finance.bonus_coins')" :error="packageForm.errors.bonus_coins">
                                <input id="package-bonus" v-model="packageForm.bonus_coins" type="number" min="0" step="1" :class="inputClass" />
                            </FormField>
                            <label class="flex min-h-11 items-center gap-2 text-sm font-medium text-navy-800">
                                <input v-model="packageForm.is_active" type="checkbox"
                                    class="h-5 w-5 rounded border-navy-300 text-royal-800 focus:ring-gold-500" />
                                {{ t('app.finance.active') }}
                            </label>
                            <div class="flex items-end">
                                <AppButton type="submit" variant="secondary" :loading="packageForm.processing">{{ t('app.finance.add_package') }}</AppButton>
                            </div>
                        </form>
                    </AppCard>
                </section>

                <section aria-labelledby="rates-heading">
                    <h2 id="rates-heading" :class="headingClass">{{ t('app.finance.fx_rates') }}</h2>
                    <DataTable :columns="[
                            { key: 'pair', label: t('app.finance.currency') },
                            { key: 'rate', label: t('app.finance.rate'), align: 'right' },
                            { key: 'effective_at', label: t('app.finance.effective_at') },
                            { key: 'source', label: t('app.finance.source') },
                        ]" :rows="rates.map((r) => ({ ...r, pair: `${r.base_currency}/${r.quote_currency}` }))"
                        :empty-text="t('app.finance.no_rates')">
                        <template #cell-effective_at="{ row }">{{ row.effective_at ? formatDateTime(row.effective_at, locale) : '—' }}</template>
                        <template #cell-source="{ row }">{{ row.source || '—' }}</template>
                    </DataTable>
                    <AppCard class="mt-4">
                        <h3 class="font-display text-xl font-semibold text-navy-900">{{ t('app.finance.add_rate') }}</h3>
                        <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="submitRate">
                            <FormField id="rate-base" :label="t('app.finance.base_currency')" :error="rateForm.errors.base_currency">
                                <input id="rate-base" v-model="rateForm.base_currency" type="text" maxlength="3" required :class="inputClass" />
                            </FormField>
                            <FormField id="rate-quote" :label="t('app.finance.quote_currency')" :error="rateForm.errors.quote_currency">
                                <input id="rate-quote" v-model="rateForm.quote_currency" type="text" maxlength="3" required :class="inputClass" />
                            </FormField>
                            <FormField id="rate-value" :label="t('app.finance.rate')" :error="rateForm.errors.rate">
                                <input id="rate-value" v-model="rateForm.rate" type="number" min="0" step="any" required :class="inputClass" />
                            </FormField>
                            <FormField id="rate-source" :label="t('app.finance.source')" :error="rateForm.errors.source">
                                <input id="rate-source" v-model="rateForm.source" type="text" :class="inputClass" />
                            </FormField>
                            <div>
                                <AppButton type="submit" variant="secondary" :loading="rateForm.processing">{{ t('app.finance.add_rate') }}</AppButton>
                            </div>
                        </form>
                    </AppCard>
                </section>

                <AppCard>
                    <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.finance.adjustment') }}</h2>
                    <p class="mt-1 text-sm text-navy-600">{{ t('app.finance.adjust_note') }}</p>
                    <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="submitAdjust">
                        <FormField id="adjust-user" :label="t('app.finance.user_id')" :error="adjustForm.errors.user_id">
                            <input id="adjust-user" v-model="adjustForm.user_id" type="number" min="1" step="1" required :class="inputClass" />
                        </FormField>
                        <FormField id="adjust-amount" :label="t('app.finance.amount_npr')"
                            :hint="t('app.finance.signed_amount_hint')" :error="adjustForm.errors.amount_paisa">
                            <input id="adjust-amount" v-model="adjustForm.amount_npr" type="number" step="0.01" required :class="inputClass" />
                        </FormField>
                        <FormField id="adjust-reason" :label="t('app.finance.reason')" :error="adjustForm.errors.reason" class="sm:col-span-2">
                            <input id="adjust-reason" v-model="adjustForm.reason" type="text" required :class="inputClass" />
                        </FormField>
                        <div>
                            <AppButton type="submit" variant="danger" :loading="adjustForm.processing">{{ t('app.finance.adjust_wallet') }}</AppButton>
                        </div>
                    </form>
                </AppCard>
            </div>
        </div>

        <ConfirmDialog :open="confirm.open" :title="confirm.title" :body="t('app.finance.confirm_body')"
            :confirm-label="t('app.common.confirm')" :cancel-label="t('app.common.cancel')"
            :danger="confirm.danger" @confirm="runConfirm" @cancel="confirm.open = false" />
    </AdminLayout>
</template>
