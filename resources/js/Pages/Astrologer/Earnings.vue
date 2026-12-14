<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { Clock, Landmark, Lock, Wallet } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AstrologerLayout from '@/Layouts/AstrologerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    wallet: { type: Object, required: true },
    earnings: { type: Object, default: () => ({ data: [], links: [] }) },
    withdrawals: { type: Array, default: () => [] },
    payoutMethods: { type: Array, default: () => [] },
    limits: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();

function money(paisa, currency) {
    const code = currency || props.wallet.currency || 'NPR';
    return `${code} ${((Number(paisa) || 0) / 100).toLocaleString(locale.value, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
function statusTone(status) {
    return { completed: 'success', paid: 'success', approved: 'success', available: 'success', pending: 'warning', processing: 'warning', on_hold: 'warning', failed: 'danger', rejected: 'danger', cancelled: 'danger' }[status] || 'neutral';
}
const statusLabel = (s) => t(`app.finance.statuses.${s}`, s || '');
const payoutTypeLabel = (type) => t(`app.finance.payout_types.${type}`, type || '');

const methodForm = useForm({
    type: 'bank',
    account_name: '',
    account_number: '',
    bank_name: '',
    branch: '',
    is_default: false,
});
function submitMethod() {
    methodForm.post('/astrologer/earnings/payout-methods', {
        preserveScroll: true,
        onSuccess: () => methodForm.reset(),
    });
}

const defaultMethod = props.payoutMethods.find((m) => m.is_default) || props.payoutMethods[0];
const withdrawForm = useForm({
    amount_npr: '',
    payout_method_id: defaultMethod?.id || '',
});
function submitWithdraw() {
    withdrawForm
        .transform((data) => ({
            amount_paisa: Math.round(Number(data.amount_npr) * 100),
            payout_method_id: data.payout_method_id,
            idempotency_key: crypto.randomUUID(),
        }))
        .post('/astrologer/earnings/withdraw', {
            preserveScroll: true,
            onSuccess: () => withdrawForm.reset('amount_npr'),
        });
}
</script>

<template>
    <AstrologerLayout active="earnings">
        <Head :title="t('app.finance.earnings')" />
        <PageHeader :title="t('app.finance.earnings')" :subtitle="t('app.finance.earnings_subtitle')" />

        <section class="mt-6 grid gap-5 sm:grid-cols-3">
            <StatCard :label="t('app.finance.available_balance')" :value="money(wallet.available_paisa, wallet.currency)" :icon="Wallet" />
            <StatCard :label="t('app.finance.pending_balance')" :value="money(wallet.pending_paisa, wallet.currency)" :icon="Clock" />
            <StatCard :label="t('app.finance.reserved_balance')" :value="money(wallet.reserved_paisa, wallet.currency)" :icon="Lock" />
        </section>

        <div class="mt-8 grid gap-6 xl:grid-cols-2">
            <AppCard>
                <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.finance.withdraw') }}</h2>
                <p class="mt-1 text-sm text-navy-600">
                    {{ t('app.finance.min_withdrawal_hint', { min: money(limits.min_withdrawal_paisa, wallet.currency) }) }}
                </p>
                <EmptyState v-if="!payoutMethods.length" class="mt-4" :title="t('app.finance.no_payout_methods')" :icon="Landmark" />
                <form v-else class="mt-5 space-y-4" @submit.prevent="submitWithdraw">
                    <FormField id="withdraw-amount" :label="t('app.finance.amount_npr')" :error="withdrawForm.errors.amount_paisa">
                        <input id="withdraw-amount" v-model="withdrawForm.amount_npr" type="number" min="0" step="0.01" required :class="inputClass" />
                    </FormField>
                    <FormField id="withdraw-method" :label="t('app.finance.payout_method')" :error="withdrawForm.errors.payout_method_id">
                        <select id="withdraw-method" v-model="withdrawForm.payout_method_id" required :class="inputClass">
                            <option v-for="m in payoutMethods" :key="m.id" :value="m.id">
                                {{ payoutTypeLabel(m.type) }} — {{ m.masked_account }}<template v-if="m.bank_name"> ({{ m.bank_name }})</template>
                            </option>
                        </select>
                    </FormField>
                    <AppButton type="submit" :loading="withdrawForm.processing">{{ t('app.finance.withdraw_now') }}</AppButton>
                </form>

                <h3 class="mt-8 border-t border-navy-100 pt-6 font-display text-xl font-semibold text-navy-900">
                    {{ t('app.finance.payout_methods') }}
                </h3>
                <ul v-if="payoutMethods.length" class="mt-3 space-y-2 text-sm">
                    <li v-for="m in payoutMethods" :key="m.id" class="flex flex-wrap items-center gap-2 rounded-control bg-ivory-50 px-3 py-2 ring-1 ring-ivory-200">
                        <span class="font-semibold text-navy-900">{{ payoutTypeLabel(m.type) }}</span>
                        <span class="text-navy-700">{{ m.account_name }} · {{ m.masked_account }}</span>
                        <span v-if="m.bank_name" class="text-navy-500">{{ m.bank_name }}<template v-if="m.branch">, {{ m.branch }}</template></span>
                        <AppBadge v-if="m.is_default" tone="gold">{{ t('app.finance.default_method') }}</AppBadge>
                    </li>
                </ul>
            </AppCard>

            <AppCard>
                <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.finance.add_payout_method') }}</h2>
                <form class="mt-5 grid gap-4 sm:grid-cols-2" @submit.prevent="submitMethod">
                    <FormField id="method-type" :label="t('app.finance.payout_type')" :error="methodForm.errors.type">
                        <select id="method-type" v-model="methodForm.type" required :class="inputClass">
                            <option v-for="type in ['bank', 'esewa', 'khalti', 'fonepay']" :key="type" :value="type">
                                {{ payoutTypeLabel(type) }}
                            </option>
                        </select>
                    </FormField>
                    <FormField id="method-account-name" :label="t('app.finance.account_name')" :error="methodForm.errors.account_name">
                        <input id="method-account-name" v-model="methodForm.account_name" type="text" required :class="inputClass" />
                    </FormField>
                    <FormField id="method-account-number" :label="t('app.finance.account_number')" :error="methodForm.errors.account_number">
                        <input id="method-account-number" v-model="methodForm.account_number" type="text" required :class="inputClass" />
                    </FormField>
                    <FormField id="method-bank-name" :label="t('app.finance.bank_name')" :error="methodForm.errors.bank_name">
                        <input id="method-bank-name" v-model="methodForm.bank_name" type="text" :class="inputClass" />
                    </FormField>
                    <FormField id="method-branch" :label="t('app.finance.branch')" :error="methodForm.errors.branch">
                        <input id="method-branch" v-model="methodForm.branch" type="text" :class="inputClass" />
                    </FormField>
                    <label class="flex min-h-11 items-center gap-2 self-end text-sm font-medium text-navy-800">
                        <input v-model="methodForm.is_default" type="checkbox"
                            class="h-5 w-5 rounded border-navy-300 text-royal-800 focus:ring-gold-500" />
                        {{ t('app.finance.is_default') }}
                    </label>
                    <div class="sm:col-span-2">
                        <AppButton type="submit" variant="secondary" :loading="methodForm.processing">
                            {{ t('app.finance.add_payout_method') }}
                        </AppButton>
                    </div>
                </form>
            </AppCard>
        </div>

        <section class="mt-8" aria-labelledby="earnings-heading">
            <h2 id="earnings-heading" class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.finance.earnings_history') }}</h2>
            <DataTable :columns="[
                    { key: 'created_at', label: t('app.finance.date') },
                    { key: 'service', label: t('app.finance.service') },
                    { key: 'gross_paisa', label: t('app.finance.gross'), align: 'right' },
                    { key: 'commission_paisa', label: t('app.finance.commission'), align: 'right' },
                    { key: 'net_paisa', label: t('app.finance.net'), align: 'right' },
                    { key: 'status', label: t('app.common.status') },
                    { key: 'available_at', label: t('app.finance.available_at') },
                ]" :rows="earnings.data || []" row-key="uuid" :empty-text="t('app.finance.no_earnings')">
                <template #cell-created_at="{ row }">{{ formatDateTime(row.created_at, locale) }}</template>
                <template #cell-service="{ row }">{{ t(`app.finance.services.${row.service}`, row.service || '') }}</template>
                <template #cell-gross_paisa="{ row }">{{ money(row.gross_paisa, wallet.currency) }}</template>
                <template #cell-commission_paisa="{ row }">{{ money(row.commission_paisa, wallet.currency) }}</template>
                <template #cell-net_paisa="{ row }"><span class="font-semibold text-navy-900">{{ money(row.net_paisa, wallet.currency) }}</span></template>
                <template #cell-status="{ row }"><AppBadge :tone="statusTone(row.status)">{{ statusLabel(row.status) }}</AppBadge></template>
                <template #cell-available_at="{ row }">{{ row.available_at ? formatDateTime(row.available_at, locale) : '—' }}</template>
            </DataTable>
            <Pagination class="mt-4" :links="earnings.links || []"
                :previous-label="t('app.common.previous')" :next-label="t('app.common.next')" :nav-label="t('app.common.pagination')" />
        </section>

        <section class="mt-8" aria-labelledby="withdrawals-heading">
            <h2 id="withdrawals-heading" class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.finance.withdrawal_history') }}</h2>
            <DataTable :columns="[
                    { key: 'created_at', label: t('app.finance.date') },
                    { key: 'amount_paisa', label: t('app.finance.amount'), align: 'right' },
                    { key: 'status', label: t('app.common.status') },
                    { key: 'reason', label: t('app.finance.reason') },
                    { key: 'payout_reference', label: t('app.finance.payout_reference') },
                ]" :rows="withdrawals" row-key="uuid" :empty-text="t('app.finance.no_withdrawals')">
                <template #cell-created_at="{ row }">{{ formatDateTime(row.created_at, locale) }}</template>
                <template #cell-amount_paisa="{ row }">{{ money(row.amount_paisa, row.currency) }}</template>
                <template #cell-status="{ row }"><AppBadge :tone="statusTone(row.status)">{{ statusLabel(row.status) }}</AppBadge></template>
                <template #cell-reason="{ row }">{{ row.reason || '—' }}</template>
                <template #cell-payout_reference="{ row }">{{ row.payout_reference || '—' }}</template>
            </DataTable>
        </section>
    </AstrologerLayout>
</template>
