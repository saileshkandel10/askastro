<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { CircleCheck, CircleX, Clock } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';

const props = defineProps({
    payment: { type: Object, required: true },
});

const { t, locale } = useI18n();

function money(paisa, currency) {
    return `${currency || 'NPR'} ${((Number(paisa) || 0) / 100).toLocaleString(locale.value, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
const providerLabel = (p) => t(`app.finance.providers.${p}`, p || '');

const state = computed(() => {
    if (['completed', 'verified', 'paid', 'success'].includes(props.payment.status)) return 'success';
    if (['pending', 'processing', 'initiated', 'awaiting_verification'].includes(props.payment.status)) return 'pending';
    return 'failed';
});
const icon = computed(() => ({ success: CircleCheck, pending: Clock, failed: CircleX })[state.value]);
const iconClass = computed(() => ({ success: 'text-success-600', pending: 'text-warning-600', failed: 'text-danger-600' })[state.value]);
const badgeTone = computed(() => ({ success: 'success', pending: 'warning', failed: 'danger' })[state.value]);
const title = computed(() => t({
    success: 'app.finance.payment_success',
    pending: 'app.finance.payment_pending',
    failed: 'app.finance.payment_failed_title',
}[state.value]));
const note = computed(() => t({
    success: 'app.finance.payment_success_note',
    pending: 'app.finance.payment_pending_note',
    failed: 'app.finance.payment_failed_note',
}[state.value], { provider: providerLabel(props.payment.provider), amount: money(props.payment.amount_paisa, props.payment.currency) }));
</script>

<template>
    <AppLayout>
        <Head :title="title" />
        <AppCard class="mx-auto mt-10 max-w-xl text-center">
            <component :is="icon" :class="['mx-auto h-12 w-12', iconClass]" aria-hidden="true" />
            <h1 class="mt-4 font-display text-3xl font-semibold text-navy-900">{{ title }}</h1>
            <p class="mt-3 text-sm text-navy-600">{{ note }}</p>
            <p class="mt-4">
                <AppBadge :tone="badgeTone">{{ t(`app.finance.statuses.${payment.status}`, payment.status || '') }}</AppBadge>
            </p>
            <AppButton href="/wallet" class="mt-6">{{ t('app.finance.back_to_wallet') }}</AppButton>
        </AppCard>
    </AppLayout>
</template>
