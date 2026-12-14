<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AstrologerLayout from '@/Layouts/AstrologerLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({ astrologer: { type: Object, required: true } });
const { t } = useI18n();
const map = Object.fromEntries((props.astrologer.pricing ?? []).map((p) => [p.service, p]));
const rows = ref(['chat', 'audio', 'video'].map((service) => ({
    service,
    rate_npr: map[service] ? map[service].rate_paisa / 100 : '',
    is_active: map[service]?.is_active ?? true,
})));
function save() {
    router.put('/astrologer/pricing', {
        pricing: rows.value.filter((r) => r.rate_npr !== '').map((r) => ({
            service: r.service, rate_paisa: Math.round(Number(r.rate_npr) * 100), is_active: r.is_active,
        })),
    }, { preserveScroll: true });
}
</script>

<template>
    <AstrologerLayout active="pricing">
        <Head :title="t('app.astrologer.pricing')" />
        <PageHeader :title="t('app.astrologer.pricing')" :subtitle="t('app.astrologer.pricing_note')" />
        <AppCard class="mt-6">
            <div class="grid gap-4 sm:grid-cols-3">
                <div v-for="row in rows" :key="row.service">
                    <FormField :id="`rate-${row.service}`" :label="`${t(`app.astrologer.${row.service}`)} — ${t('app.astrologer.rate_per_minute_npr')}`">
                        <input :id="`rate-${row.service}`" v-model="row.rate_npr" type="number" min="0" :class="inputClass" />
                    </FormField>
                    <label class="mt-2 flex min-h-11 items-center gap-2 text-sm">
                        <input v-model="row.is_active" type="checkbox" class="h-5 w-5 rounded border-navy-300 text-royal-800 focus:ring-gold-500" />
                        {{ t('app.astrologer.active') }}
                    </label>
                    <p class="text-sm text-navy-500">
                        {{ t('app.astrologer.rates') }}: {{ astrologer.rates[row.service].currency }}
                        {{ (astrologer.rates[row.service].rate_paisa / 100).toFixed(0) }}{{ t('app.astrologer.per_minute') }}
                    </p>
                </div>
            </div>
            <AppButton type="button" class="mt-6" @click="save">{{ t('app.astrologer.save') }}</AppButton>
        </AppCard>
    </AstrologerLayout>
</template>
