<script setup>
import { onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { ExternalLink, Landmark, LoaderCircle } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';

const props = defineProps({
    payment: { type: Object, required: true },
    initiation: { type: Object, required: true },
});

const { t, locale } = useI18n();
const formEl = ref(null);

function money(paisa, currency) {
    return `${currency || 'NPR'} ${((Number(paisa) || 0) / 100).toLocaleString(locale.value, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
const providerLabel = (p) => t(`app.finance.providers.${p}`, p || '');

onMounted(() => {
    if (props.initiation.type === 'form' && formEl.value) {
        formEl.value.submit();
    } else if (props.initiation.type === 'redirect' && props.initiation.url) {
        window.location.href = props.initiation.url;
    }
});
</script>

<template>
    <AppLayout>
        <Head :title="t('app.finance.payment_redirecting')" />
        <AppCard class="mx-auto mt-10 max-w-xl text-center">
            <LoaderCircle v-if="initiation.type !== 'manual'" class="mx-auto h-10 w-10 animate-spin text-gold-600" aria-hidden="true" />
            <Landmark v-else class="mx-auto h-10 w-10 text-gold-600" aria-hidden="true" />
            <h1 class="mt-4 font-display text-3xl font-semibold text-navy-900">{{ t('app.finance.payment_redirecting') }}</h1>

            <template v-if="initiation.type === 'manual'">
                <p class="mt-3 text-sm text-navy-600">{{ t('app.finance.payment_manual_note') }}</p>
                <AppButton href="/wallet" class="mt-6">{{ t('app.finance.back_to_wallet') }}</AppButton>
            </template>

            <template v-else>
                <p class="mt-3 text-sm text-navy-600">
                    {{ t('app.finance.payment_redirecting_note', { provider: providerLabel(payment.provider), amount: money(payment.amount_paisa, payment.currency) }) }}
                </p>
                <form v-if="initiation.type === 'form'" ref="formEl" :action="initiation.url" :method="initiation.method || 'POST'" class="mt-6">
                    <input v-for="(value, name) in initiation.fields || {}" :key="name" type="hidden" :name="name" :value="value" />
                    <AppButton type="submit">
                        <ExternalLink class="h-4 w-4" aria-hidden="true" />{{ t('app.finance.continue_to_provider') }}
                    </AppButton>
                </form>
                <a v-else-if="initiation.url" :href="initiation.url"
                    class="mt-6 inline-flex min-h-11 items-center justify-center gap-2 rounded-control bg-gold-500 px-4 py-2.5 text-sm font-semibold text-navy-950 shadow-gold hover:bg-gold-400">
                    <ExternalLink class="h-4 w-4" aria-hidden="true" />{{ t('app.finance.continue_to_provider') }}
                </a>
            </template>
        </AppCard>
    </AppLayout>
</template>
