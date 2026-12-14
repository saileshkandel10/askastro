<script setup>
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Activity, CircleAlert, KeyRound, Settings2 } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    settings: { type: Object, default: () => ({}) },
    usage: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();

const form = useForm({
    provider: props.settings.provider || 'builtin',
    ayanamsa: props.settings.ayanamsa || 'lahiri',
    chart_style: props.settings.chart_style || 'north',
    cache_ttl_minutes: props.settings.cache_ttl_minutes ?? '',
    fallback_to_builtin: !!props.settings.fallback_to_builtin,
    kundli_price_paisa: props.settings.kundli_price_paisa ?? 0,
    matchmaking_price_paisa: props.settings.matchmaking_price_paisa ?? 0,
    report_template: props.settings.report_template || 'standard',
    vedicastroapi_base_url: props.settings.vedicastroapi_base_url || '',
    vedicastroapi_key: '',
});

const byProvider = computed(() => props.usage.by_provider || []);
const recentFailures = computed(() => props.usage.recent_failures || []);
const recent = computed(() => props.usage.recent || []);

function providerLabel(provider) {
    return provider ? t(`app.astrology.provider_${provider}`, provider) : '—';
}

function submit() {
    form.transform((data) => ({
        ...data,
        cache_ttl_minutes: data.cache_ttl_minutes === '' ? null : Number(data.cache_ttl_minutes),
        kundli_price_paisa: Number(data.kundli_price_paisa) || 0,
        matchmaking_price_paisa: Number(data.matchmaking_price_paisa) || 0,
        // Blank credential fields mean "leave unchanged" server-side.
        vedicastroapi_base_url: data.vedicastroapi_base_url || null,
        vedicastroapi_key: data.vedicastroapi_key || null,
    })).put('/admin/astrology/settings', {
        preserveScroll: true,
        onSuccess: () => form.reset('vedicastroapi_base_url', 'vedicastroapi_key'),
    });
}
</script>

<template>
    <AdminLayout active="astrology">
        <Head :title="t('app.astrology.admin_title')" />
        <PageHeader :title="t('app.astrology.admin_title')" :subtitle="t('app.astrology.admin_subtitle')" />

        <section class="mt-6 grid gap-5 sm:grid-cols-2 xl:grid-cols-4" :aria-label="t('app.astrology.usage')">
            <StatCard :label="t('app.astrology.total_calls')" :value="usage.total ?? 0" :icon="Activity" />
            <StatCard :label="t('app.astrology.failures')" :value="usage.failures ?? 0" :icon="CircleAlert" />
            <StatCard
                :label="t('app.astrology.provider')"
                :value="providerLabel(settings.provider)"
                :hint="settings.ayanamsa ? t(`app.astrology.ayanamsa_${settings.ayanamsa}`, settings.ayanamsa) : undefined"
                :icon="Settings2"
            />
            <StatCard
                :label="t('app.astrology.provider_vedicastroapi')"
                :value="settings.vedicastroapi_configured ? t('app.astrology.configured') : t('app.astrology.not_configured')"
                :icon="KeyRound"
            />
        </section>

        <AppCard class="mt-8">
            <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.settings_title') }}</h2>
            <form class="mt-5 grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                <FormField id="astro-provider" :label="t('app.astrology.provider')" :error="form.errors.provider">
                    <select id="astro-provider" v-model="form.provider" :class="inputClass">
                        <option value="builtin">{{ t('app.astrology.provider_builtin') }}</option>
                        <option value="vedicastroapi">{{ t('app.astrology.provider_vedicastroapi') }}</option>
                    </select>
                </FormField>
                <FormField id="astro-ayanamsa" :label="t('app.astrology.ayanamsa')" :error="form.errors.ayanamsa">
                    <select id="astro-ayanamsa" v-model="form.ayanamsa" :class="inputClass">
                        <option value="lahiri">{{ t('app.astrology.ayanamsa_lahiri') }}</option>
                        <option value="raman">{{ t('app.astrology.ayanamsa_raman') }}</option>
                        <option value="kp">{{ t('app.astrology.ayanamsa_kp') }}</option>
                        <option value="fagan_bradley">{{ t('app.astrology.ayanamsa_fagan_bradley') }}</option>
                    </select>
                </FormField>
                <FormField id="astro-chart-style" :label="t('app.astrology.chart_style')" :error="form.errors.chart_style">
                    <select id="astro-chart-style" v-model="form.chart_style" :class="inputClass">
                        <option value="north">{{ t('app.astrology.chart_north') }}</option>
                        <option value="south">{{ t('app.astrology.chart_south') }}</option>
                    </select>
                </FormField>
                <FormField id="astro-cache-ttl" :label="t('app.astrology.cache_ttl_minutes')" :error="form.errors.cache_ttl_minutes">
                    <input id="astro-cache-ttl" v-model="form.cache_ttl_minutes" type="number" min="0" step="1" :class="inputClass" />
                </FormField>
                <FormField
                    id="astro-kundli-price"
                    :label="t('app.astrology.kundli_price_paisa')"
                    :hint="t('app.astrology.price_paisa_hint')"
                    :error="form.errors.kundli_price_paisa"
                >
                    <input id="astro-kundli-price" v-model="form.kundli_price_paisa" type="number" min="0" step="1" :class="inputClass" />
                </FormField>
                <FormField
                    id="astro-matchmaking-price"
                    :label="t('app.astrology.matchmaking_price_paisa')"
                    :hint="t('app.astrology.price_paisa_hint')"
                    :error="form.errors.matchmaking_price_paisa"
                >
                    <input id="astro-matchmaking-price" v-model="form.matchmaking_price_paisa" type="number" min="0" step="1" :class="inputClass" />
                </FormField>
                <FormField id="astro-report-template" :label="t('app.astrology.report_template')" :error="form.errors.report_template">
                    <select id="astro-report-template" v-model="form.report_template" :class="inputClass">
                        <option value="standard">{{ t('app.astrology.template_standard') }}</option>
                        <option value="detailed">{{ t('app.astrology.template_detailed') }}</option>
                    </select>
                </FormField>
                <div class="flex items-center gap-2">
                    <input id="astro-fallback" v-model="form.fallback_to_builtin" type="checkbox" class="h-4 w-4 rounded border-navy-300 text-royal-800 focus:ring-gold-500" />
                    <label for="astro-fallback" class="text-sm font-medium text-navy-800">{{ t('app.astrology.fallback_to_builtin') }}</label>
                </div>

                <div class="sm:col-span-2">
                    <div class="flex flex-wrap items-center gap-2 border-t border-navy-100 pt-5">
                        <h3 class="font-display text-lg font-semibold text-navy-900">{{ t('app.astrology.provider_vedicastroapi') }}</h3>
                        <AppBadge :tone="settings.vedicastroapi_configured ? 'success' : 'warning'">
                            {{ settings.vedicastroapi_configured ? t('app.astrology.configured') : t('app.astrology.not_configured') }}
                        </AppBadge>
                    </div>
                    <p class="mt-1 text-sm text-navy-600">{{ t('app.astrology.secret_blank_hint') }}</p>
                </div>
                <FormField id="astro-vedicastroapi-url" :label="t('app.astrology.vedicastroapi_base_url')" :error="form.errors.vedicastroapi_base_url">
                    <input id="astro-vedicastroapi-url" v-model="form.vedicastroapi_base_url" type="text" autocomplete="off" :class="inputClass" />
                </FormField>
                <FormField id="astro-vedicastroapi-key" :label="t('app.astrology.vedicastroapi_key')" :error="form.errors.vedicastroapi_key">
                    <input id="astro-vedicastroapi-key" v-model="form.vedicastroapi_key" type="password" autocomplete="new-password" :class="inputClass" />
                </FormField>

                <div class="sm:col-span-2">
                    <AppButton type="submit" :loading="form.processing">{{ t('app.common.save') }}</AppButton>
                </div>
            </form>
        </AppCard>

        <section v-if="byProvider.length" class="mt-8" :aria-label="t('app.astrology.by_provider')">
            <h2 class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.by_provider') }}</h2>
            <DataTable
                :columns="[
                    { key: 'provider', label: t('app.astrology.provider') },
                    { key: 'total', label: t('app.astrology.total_calls'), align: 'right' },
                    { key: 'failures', label: t('app.astrology.failures'), align: 'right' },
                ]"
                :rows="byProvider"
                row-key="provider"
                :empty-text="t('app.common.none')"
            >
                <template #cell-provider="{ row }">{{ providerLabel(row.provider) }}</template>
            </DataTable>
        </section>

        <section class="mt-8" :aria-label="t('app.astrology.recent_failures')">
            <h2 class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.recent_failures') }}</h2>
            <DataTable
                :columns="[
                    { key: 'created_at', label: t('app.astrology.date') },
                    { key: 'provider', label: t('app.astrology.provider') },
                    { key: 'operation', label: t('app.astrology.operation') },
                    { key: 'error', label: t('app.astrology.error') },
                ]"
                :rows="recentFailures"
                :empty-text="t('app.astrology.no_failures')"
            >
                <template #cell-created_at="{ row }">{{ formatDateTime(row.created_at, locale) }}</template>
                <template #cell-provider="{ row }">{{ providerLabel(row.provider) }}</template>
                <template #cell-error="{ row }"><span class="text-danger-700">{{ row.error || '—' }}</span></template>
            </DataTable>
        </section>

        <section v-if="recent.length" class="mt-8" :aria-label="t('app.astrology.recent_calls')">
            <h2 class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.recent_calls') }}</h2>
            <DataTable
                :columns="[
                    { key: 'created_at', label: t('app.astrology.date') },
                    { key: 'provider', label: t('app.astrology.provider') },
                    { key: 'operation', label: t('app.astrology.operation') },
                    { key: 'status', label: t('app.common.status') },
                ]"
                :rows="recent"
                :empty-text="t('app.common.none')"
            >
                <template #cell-created_at="{ row }">{{ formatDateTime(row.created_at, locale) }}</template>
                <template #cell-provider="{ row }">{{ providerLabel(row.provider) }}</template>
                <template #cell-status="{ row }">
                    <AppBadge :tone="row.error || row.status === 'failed' ? 'danger' : 'success'">
                        {{ row.error || row.status === 'failed' ? t('app.astrology.failed') : t('app.astrology.succeeded') }}
                    </AppBadge>
                </template>
            </DataTable>
        </section>
    </AdminLayout>
</template>
