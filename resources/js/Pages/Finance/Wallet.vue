<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Coins, Download, Gift, Landmark, Lock, Wallet } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    wallet: { type: Object, required: true },
    transactions: { type: Object, default: () => ({ data: [], links: [] }) },
    payments: { type: Array, default: () => [] },
    packages: { type: Array, default: () => [] },
    providers: { type: Array, default: () => [] },
    limits: { type: Object, default: () => ({}) },
    manual: { type: Object, default: null },
    pendingManual: { type: Object, default: null },
});

const { t, locale } = useI18n();

function money(paisa, currency) {
    const code = currency || props.wallet.currency || 'NPR';
    return `${code} ${((Number(paisa) || 0) / 100).toLocaleString(locale.value, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
function statusTone(status) {
    return { completed: 'success', verified: 'success', paid: 'success', approved: 'success', pending: 'warning', processing: 'warning', initiated: 'warning', awaiting_verification: 'warning', failed: 'danger', cancelled: 'danger', expired: 'danger', rejected: 'danger', refunded: 'royal', partially_refunded: 'royal' }[status] || 'neutral';
}
const statusLabel = (s) => t(`app.finance.statuses.${s}`, s || '');
const providerLabel = (p) => t(`app.finance.providers.${p}`, p || '');

const configuredProviders = computed(() => props.providers.filter((p) => p.configured));

const rechargeForm = useForm({
    provider: configuredProviders.value[0]?.key || '',
    amount_npr: '',
});
function submitRecharge() {
    rechargeForm
        .transform((data) => ({
            provider: data.provider,
            amount_paisa: Math.round(Number(data.amount_npr) * 100),
            idempotency_key: crypto.randomUUID(),
        }))
        .post('/wallet/recharge', { preserveScroll: true });
}

const buyingPackageId = ref(null);
function buyPackage(pkg) {
    if (!rechargeForm.provider) return;
    buyingPackageId.value = pkg.id;
    router.post('/wallet/recharge', {
        provider: rechargeForm.provider,
        coin_package_id: pkg.id,
        idempotency_key: crypto.randomUUID(),
    }, { preserveScroll: true, onFinish: () => { buyingPackageId.value = null; } });
}

const redeemForm = useForm({ coins: '' });
const redeemValue = computed(() => (Number(redeemForm.coins) || 0) * (props.limits.coin_value_paisa || 0));
function submitRedeem() {
    redeemForm
        .transform((data) => ({ coins: Number(data.coins), idempotency_key: crypto.randomUUID() }))
        .post('/wallet/coins/redeem', { preserveScroll: true, onSuccess: () => redeemForm.reset() });
}

const showManual = computed(() => rechargeForm.provider === 'manual' || !!props.pendingManual);
const proofForm = useForm({ reference: '', proof: null });
function onProofChange(event) {
    proofForm.proof = event.target.files?.[0] || null;
}
function submitProof() {
    if (!props.pendingManual) return;
    proofForm.post(`/wallet/payments/${props.pendingManual.uuid}/manual-proof`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => proofForm.reset(),
    });
}
</script>

<template>
    <CustomerLayout active="wallet">
        <Head :title="t('app.finance.wallet')" />
        <PageHeader :title="t('app.finance.wallet')" :subtitle="t('app.finance.wallet_subtitle')" />

        <section class="mt-6 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard :label="t('app.finance.available_balance')" :value="money(wallet.available_paisa, wallet.currency)" :icon="Wallet" />
            <StatCard :label="t('app.finance.promo_balance')" :value="money(wallet.promo_paisa, wallet.currency)" :icon="Gift" />
            <StatCard :label="t('app.finance.reserved_balance')" :value="money(wallet.reserved_paisa, wallet.currency)"
                :hint="`${t('app.finance.pending_balance')}: ${money(wallet.pending_paisa, wallet.currency)}`" :icon="Lock" />
            <StatCard :label="t('app.finance.coin_balance')" :value="wallet.coin_balance ?? 0"
                :hint="t('app.finance.coin_value_hint', { value: money(limits.coin_value_paisa, wallet.currency) })" :icon="Coins" />
        </section>

        <div class="mt-8 grid gap-6 xl:grid-cols-2">
            <AppCard>
                <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.finance.recharge_title') }}</h2>
                <p class="mt-1 text-sm text-navy-600">{{ t('app.finance.recharge_note') }}</p>
                <p v-if="!configuredProviders.length" class="mt-4 text-sm font-medium text-warning-700">{{ t('app.finance.no_providers') }}</p>
                <form class="mt-5 space-y-4" @submit.prevent="submitRecharge">
                    <FormField id="recharge-amount" :label="t('app.finance.amount_npr')"
                        :hint="t('app.finance.limits_hint', { min: money(limits.min_recharge_paisa, wallet.currency), max: money(limits.max_recharge_paisa, wallet.currency) })"
                        :error="rechargeForm.errors.amount_paisa">
                        <input id="recharge-amount" v-model="rechargeForm.amount_npr" type="number" min="0" step="0.01" required :class="inputClass" />
                    </FormField>
                    <FormField id="recharge-provider" :label="t('app.finance.provider')" :error="rechargeForm.errors.provider">
                        <select id="recharge-provider" v-model="rechargeForm.provider" required :class="inputClass">
                            <option value="" disabled>{{ t('app.finance.select_provider') }}</option>
                            <option v-for="p in configuredProviders" :key="p.key" :value="p.key">
                                {{ providerLabel(p.key) }}<template v-if="p.environment"> ({{ p.environment }})</template>
                            </option>
                        </select>
                    </FormField>
                    <AppButton type="submit" :loading="rechargeForm.processing" :disabled="!configuredProviders.length">
                        {{ t('app.finance.recharge_now') }}
                    </AppButton>
                </form>

                <div class="mt-8 border-t border-navy-100 pt-6">
                    <h3 class="font-display text-xl font-semibold text-navy-900">{{ t('app.finance.redeem_coins') }}</h3>
                    <p class="mt-1 text-sm text-navy-600">{{ t('app.finance.redeem_note') }}</p>
                    <form class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="submitRedeem">
                        <FormField id="redeem-coins" :label="t('app.finance.coins')"
                            :hint="redeemForm.coins ? t('app.finance.redeem_value_hint', { value: money(redeemValue, wallet.currency) }) : undefined"
                            :error="redeemForm.errors.coins">
                            <input id="redeem-coins" v-model="redeemForm.coins" type="number" min="1" step="1" required :class="inputClass" />
                        </FormField>
                        <AppButton type="submit" variant="secondary" :loading="redeemForm.processing">{{ t('app.finance.redeem') }}</AppButton>
                    </form>
                </div>
            </AppCard>

            <section aria-labelledby="coin-packages-heading">
                <h2 id="coin-packages-heading" class="font-display text-2xl font-semibold text-navy-900">{{ t('app.finance.coin_packages') }}</h2>
                <p class="mt-1 text-sm text-navy-600">{{ t('app.finance.coin_packages_note') }}</p>
                <EmptyState v-if="!packages.length" class="mt-4" :title="t('app.finance.no_packages')" :icon="Coins" />
                <div v-else class="mt-4 grid gap-4 sm:grid-cols-2">
                    <AppCard v-for="pkg in packages" :key="pkg.id">
                        <p class="font-display text-xl font-semibold text-navy-900">{{ pkg.name }}</p>
                        <p class="mt-2 text-sm text-navy-600">
                            {{ t('app.finance.you_get') }}: <strong class="text-navy-900">{{ pkg.coins }} {{ t('app.finance.coins') }}</strong>
                            <AppBadge v-if="pkg.bonus_coins" tone="gold" class="ml-2">+{{ pkg.bonus_coins }} {{ t('app.finance.bonus_coins') }}</AppBadge>
                        </p>
                        <p class="mt-1 font-display text-2xl font-semibold text-royal-800">{{ money(pkg.price_paisa, pkg.currency) }}</p>
                        <AppButton class="mt-4" block :loading="buyingPackageId === pkg.id" :disabled="!rechargeForm.provider" @click="buyPackage(pkg)">
                            {{ t('app.finance.buy_package') }}
                        </AppButton>
                    </AppCard>
                </div>
            </section>
        </div>

        <AppCard v-if="showManual && manual" class="mt-8">
            <div class="flex items-center gap-2">
                <Landmark class="h-5 w-5 text-gold-600" aria-hidden="true" />
                <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.finance.manual_payment') }}</h2>
            </div>
            <p v-if="pendingManual" class="mt-2 text-sm text-navy-600">
                {{ t('app.finance.manual_pending_note', { amount: money(pendingManual.amount_paisa, wallet.currency) }) }}
                <AppBadge :tone="statusTone(pendingManual.status)" class="ml-2">{{ statusLabel(pendingManual.status) }}</AppBadge>
            </p>
            <p v-else class="mt-2 text-sm text-navy-600">{{ t('app.finance.manual_start_note') }}</p>
            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-3">
                <div><dt class="font-semibold text-navy-500">{{ t('app.finance.bank_name') }}</dt><dd class="text-navy-900">{{ manual.bank_name }}</dd></div>
                <div><dt class="font-semibold text-navy-500">{{ t('app.finance.account_name') }}</dt><dd class="text-navy-900">{{ manual.account_name }}</dd></div>
                <div><dt class="font-semibold text-navy-500">{{ t('app.finance.account_number') }}</dt><dd class="text-navy-900">{{ manual.account_number }}</dd></div>
            </dl>
            <p v-if="manual.instructions" class="mt-3 text-sm text-navy-600">
                <span class="font-semibold text-navy-800">{{ t('app.finance.instructions') }}:</span> {{ manual.instructions }}
            </p>
            <form v-if="pendingManual" class="mt-5 grid gap-4 sm:grid-cols-2" @submit.prevent="submitProof">
                <FormField id="manual-reference" :label="t('app.finance.reference')" :error="proofForm.errors.reference">
                    <input id="manual-reference" v-model="proofForm.reference" type="text" required :class="inputClass" />
                </FormField>
                <FormField id="manual-proof" :label="t('app.finance.proof')" :hint="t('app.finance.proof_hint')" :error="proofForm.errors.proof">
                    <input id="manual-proof" type="file" accept="image/*,.pdf" required :class="inputClass" @change="onProofChange" />
                </FormField>
                <div><AppButton type="submit" :loading="proofForm.processing">{{ t('app.finance.submit_proof') }}</AppButton></div>
            </form>
        </AppCard>

        <section class="mt-8" aria-labelledby="payments-heading">
            <h2 id="payments-heading" class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.finance.payment_history') }}</h2>
            <DataTable :columns="[
                    { key: 'created_at', label: t('app.finance.date') },
                    { key: 'provider', label: t('app.finance.provider') },
                    { key: 'purpose', label: t('app.finance.purpose') },
                    { key: 'amount_paisa', label: t('app.finance.amount'), align: 'right' },
                    { key: 'status', label: t('app.common.status') },
                    { key: 'invoice_number', label: t('app.finance.invoice') },
                ]" :rows="payments" row-key="uuid" :empty-text="t('app.finance.no_payments')">
                <template #cell-created_at="{ row }">{{ formatDateTime(row.created_at, locale) }}</template>
                <template #cell-provider="{ row }">{{ providerLabel(row.provider) }}</template>
                <template #cell-purpose="{ row }">{{ t(`app.finance.purposes.${row.purpose}`, row.purpose || '') }}</template>
                <template #cell-amount_paisa="{ row }">{{ money(row.amount_paisa, row.currency) }}</template>
                <template #cell-status="{ row }"><AppBadge :tone="statusTone(row.status)">{{ statusLabel(row.status) }}</AppBadge></template>
                <template #cell-invoice_number="{ row }">
                    <a v-if="row.invoice_number" :href="`/wallet/invoices/${row.invoice_number}`"
                        class="inline-flex items-center gap-1.5 font-semibold text-royal-800 hover:underline">
                        <Download class="h-4 w-4" aria-hidden="true" />{{ row.invoice_number }}
                    </a>
                    <span v-else class="text-navy-400">—</span>
                </template>
            </DataTable>
        </section>

        <section class="mt-8" aria-labelledby="transactions-heading">
            <h2 id="transactions-heading" class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.finance.transaction_history') }}</h2>
            <DataTable :columns="[
                    { key: 'created_at', label: t('app.finance.date') },
                    { key: 'type', label: t('app.finance.type') },
                    { key: 'bucket', label: t('app.finance.bucket') },
                    { key: 'description', label: t('app.finance.description') },
                    { key: 'amount_paisa', label: t('app.finance.amount'), align: 'right' },
                    { key: 'balance_after_paisa', label: t('app.finance.balance_after'), align: 'right' },
                ]" :rows="transactions.data || []" :empty-text="t('app.finance.no_transactions')">
                <template #cell-created_at="{ row }">{{ formatDateTime(row.created_at, locale) }}</template>
                <template #cell-type="{ row }">{{ t(`app.finance.types.${row.type}`, row.type || '') }}</template>
                <template #cell-bucket="{ row }"><AppBadge tone="neutral">{{ t(`app.finance.buckets.${row.bucket}`, row.bucket || '') }}</AppBadge></template>
                <template #cell-amount_paisa="{ row }">
                    <span :class="row.direction === 'debit' ? 'font-semibold text-danger-700' : 'font-semibold text-success-700'">
                        {{ row.direction === 'debit' ? '−' : '+' }}{{ money(Math.abs(row.amount_paisa), row.currency) }}
                    </span>
                </template>
                <template #cell-balance_after_paisa="{ row }">{{ money(row.balance_after_paisa, row.currency) }}</template>
            </DataTable>
            <Pagination class="mt-4" :links="transactions.links || []"
                :previous-label="t('app.common.previous')" :next-label="t('app.common.next')" :nav-label="t('app.common.pagination')" />
        </section>
    </CustomerLayout>
</template>
