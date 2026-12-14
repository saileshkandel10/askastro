<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Download, FilePlus2, Sparkles, TriangleAlert, Wallet } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import ChartNorth from '@/Components/Astrology/ChartNorth.vue';
import ChartSouth from '@/Components/Astrology/ChartSouth.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatDate, inputClass } from '@/composables/forms';

const props = defineProps({
    profiles: { type: Array, default: () => [] },
    report: { type: Object, default: null },
    chartStyle: { type: String, default: 'north' },
    pricePaisa: { type: Number, default: 0 },
    walletBalancePaisa: { type: Number, default: 0 },
});

const { t, locale } = useI18n();

const form = useForm({
    profile_id: props.profiles[0]?.id ?? '',
    chart_style: props.chartStyle || 'north',
});

const pdfLocale = ref(locale.value || 'en');
const selectedDivisional = ref('');

const chartComponent = computed(() => (props.chartStyle === 'south' ? ChartSouth : ChartNorth));
const birth = computed(() => props.report?.birth || {});
const warnings = computed(() => birth.value.warnings || props.report?.warnings || []);
const divisionalKeys = computed(() =>
    Object.keys(props.report?.charts || {}).filter((key) => !['D1', 'D9'].includes(key)),
);
const divisionalChart = computed(() =>
    selectedDivisional.value ? props.report?.charts?.[selectedDivisional.value] : null,
);

function money(paisa) {
    return `NPR ${((Number(paisa) || 0) / 100).toLocaleString(locale.value, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

// Formatting only — the degree itself is calculated on the server.
function formatDegree(value) {
    if (value === null || value === undefined || value === '') return '—';
    if (typeof value === 'string') return value;
    const degrees = Math.floor(value);
    const minutes = Math.round((value - degrees) * 60);
    return minutes === 60 ? `${degrees + 1}°00′` : `${degrees}°${String(minutes).padStart(2, '0')}′`;
}

function planetName(key) {
    return key ? t(`app.astrology.planets.${key}`, key) : '—';
}

function nameOf(value) {
    if (!value) return '—';
    if (typeof value === 'string') return value;
    if (value.name_key) return t(value.name_key, value.name || '');
    return value.name || value.key || '—';
}

function dashaLord(period) {
    const key = period?.lord || period?.planet || period?.lord_key || period?.planet_key;
    return key ? planetName(key) : nameOf(period);
}

function submit() {
    form.post('/kundli', { preserveScroll: true });
}
</script>

<template>
    <CustomerLayout active="astrology">
        <Head :title="t('app.astrology.kundli')" />
        <PageHeader :title="t('app.astrology.kundli')" :subtitle="t('app.astrology.kundli_subtitle')">
            <template v-if="report" #actions>
                <AppButton href="/kundli" variant="outline">
                    <FilePlus2 class="h-4 w-4" aria-hidden="true" />{{ t('app.astrology.create_another') }}
                </AppButton>
            </template>
        </PageHeader>

        <!-- Generation form -->
        <template v-if="!report">
            <EmptyState
                v-if="!profiles.length"
                class="mt-6"
                :title="t('app.astrology.no_profiles')"
                :body="t('app.astrology.no_profiles_body')"
                :icon="Sparkles"
            >
                <template #actions>
                    <AppButton href="/birth-profiles">{{ t('app.astrology.birth_profiles') }}</AppButton>
                </template>
            </EmptyState>
            <AppCard v-else class="mt-6 max-w-2xl">
                <form class="space-y-4" @submit.prevent="submit">
                    <FormField id="kundli-profile" :label="t('app.astrology.select_profile')" :error="form.errors.profile_id">
                        <select id="kundli-profile" v-model="form.profile_id" required :class="inputClass">
                            <option v-for="profile in profiles" :key="profile.id" :value="profile.id">
                                {{ profile.name }} — {{ profile.birth_date }}
                            </option>
                        </select>
                    </FormField>
                    <FormField id="kundli-chart-style" :label="t('app.astrology.chart_style')" :error="form.errors.chart_style">
                        <select id="kundli-chart-style" v-model="form.chart_style" :class="inputClass">
                            <option value="north">{{ t('app.astrology.chart_north') }}</option>
                            <option value="south">{{ t('app.astrology.chart_south') }}</option>
                        </select>
                    </FormField>
                    <p v-if="pricePaisa > 0" class="flex items-center gap-2 text-sm text-navy-700">
                        <Wallet class="h-4 w-4 text-gold-600" aria-hidden="true" />
                        {{ t('app.astrology.price_notice', { price: money(pricePaisa), balance: money(walletBalancePaisa) }) }}
                    </p>
                    <AppButton type="submit" :loading="form.processing">
                        <Sparkles class="h-4 w-4" aria-hidden="true" />{{ t('app.astrology.generate_kundli') }}
                    </AppButton>
                </form>
            </AppCard>
        </template>

        <!-- Report -->
        <template v-else>
            <div
                v-if="warnings.length"
                class="mt-6 flex items-start gap-3 rounded-card bg-warning-50 p-4 ring-1 ring-warning-600/20"
                role="alert"
            >
                <TriangleAlert class="mt-0.5 h-5 w-5 shrink-0 text-warning-700" aria-hidden="true" />
                <div>
                    <h2 class="font-semibold text-warning-700">{{ t('app.astrology.warnings_title') }}</h2>
                    <ul class="mt-1 list-disc space-y-1 pl-5 text-sm text-navy-800">
                        <li v-for="(warning, index) in warnings" :key="index">{{ t(warning, warning) }}</li>
                    </ul>
                </div>
            </div>

            <AppCard class="mt-6">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.birth_summary') }}</h2>
                        <dl class="mt-3 grid gap-x-8 gap-y-2 text-sm sm:grid-cols-2">
                            <div v-if="birth.name">
                                <dt class="font-semibold text-navy-500">{{ t('app.astrology.profile_name') }}</dt>
                                <dd class="text-navy-900">{{ birth.name }}</dd>
                            </div>
                            <div>
                                <dt class="font-semibold text-navy-500">{{ t('app.astrology.birth_date') }}</dt>
                                <dd class="text-navy-900">
                                    {{ birth.date || birth.birth_date }}
                                    <template v-if="birth.time || birth.birth_time"> · {{ String(birth.time || birth.birth_time).slice(0, 5) }}</template>
                                    <AppBadge v-else tone="warning" class="ml-2">{{ t('app.astrology.unknown_time') }}</AppBadge>
                                </dd>
                            </div>
                            <div v-if="birth.place || birth.birth_place">
                                <dt class="font-semibold text-navy-500">{{ t('app.astrology.birth_place') }}</dt>
                                <dd class="text-navy-900">{{ birth.place || birth.birth_place }}</dd>
                            </div>
                            <div v-if="birth.timezone">
                                <dt class="font-semibold text-navy-500">{{ t('app.astrology.timezone') }}</dt>
                                <dd class="text-navy-900">{{ birth.timezone }}</dd>
                            </div>
                            <div v-if="birth.ascendant_sign_name || report.ascendant_sign_name">
                                <dt class="font-semibold text-navy-500">{{ t('app.astrology.ascendant') }}</dt>
                                <dd class="text-navy-900">{{ birth.ascendant_sign_name || report.ascendant_sign_name }}</dd>
                            </div>
                        </dl>
                    </div>
                    <div class="flex flex-wrap items-end gap-2">
                        <FormField id="kundli-pdf-locale" :label="t('app.astrology.pdf_language')">
                            <select id="kundli-pdf-locale" v-model="pdfLocale" :class="inputClass">
                                <option value="en">EN</option>
                                <option value="ne">NE</option>
                                <option value="hi">HI</option>
                            </select>
                        </FormField>
                        <a
                            :href="`/kundli/${report.uuid}/pdf?locale=${pdfLocale}`"
                            class="inline-flex min-h-11 items-center gap-2 rounded-control bg-gold-500 px-4 py-2.5 text-sm font-semibold text-navy-950 shadow-gold hover:bg-gold-400"
                        >
                            <Download class="h-4 w-4" aria-hidden="true" />{{ t('app.astrology.download_pdf') }}
                        </a>
                    </div>
                </div>
            </AppCard>

            <div class="mt-6 grid gap-6 lg:grid-cols-2">
                <AppCard v-if="report.charts?.D1">
                    <component :is="chartComponent" :chart="report.charts.D1" :title="t('app.astrology.lagna_chart')" />
                </AppCard>
                <AppCard v-if="report.charts?.D9">
                    <component :is="chartComponent" :chart="report.charts.D9" :title="t('app.astrology.navamsa_chart')" />
                </AppCard>
            </div>

            <AppCard v-if="divisionalKeys.length" class="mt-6">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.divisional_chart') }}</h2>
                    <FormField id="kundli-divisional" :label="t('app.astrology.divisional_chart')">
                        <select id="kundli-divisional" v-model="selectedDivisional" :class="inputClass">
                            <option value="">{{ t('app.common.none') }}</option>
                            <option v-for="key in divisionalKeys" :key="key" :value="key">{{ key }}</option>
                        </select>
                    </FormField>
                </div>
                <div v-if="divisionalChart" class="mx-auto mt-5 max-w-md">
                    <component :is="chartComponent" :chart="divisionalChart" :title="selectedDivisional" />
                </div>
            </AppCard>

            <section v-if="report.planets?.length" class="mt-8" :aria-label="t('app.astrology.planets_title')">
                <h2 class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.planets_title') }}</h2>
                <DataTable
                    :columns="[
                        { key: 'planet', label: t('app.astrology.planet') },
                        { key: 'sign', label: t('app.astrology.sign') },
                        { key: 'degree', label: t('app.astrology.degree'), align: 'right' },
                        { key: 'house', label: t('app.astrology.house'), align: 'center' },
                        { key: 'nakshatra', label: t('app.astrology.nakshatra') },
                        { key: 'pada', label: t('app.astrology.pada'), align: 'center' },
                        { key: 'dignity', label: t('app.astrology.dignity') },
                    ]"
                    :rows="report.planets"
                    row-key="key"
                    :empty-text="t('app.common.none')"
                >
                    <template #cell-planet="{ row }">
                        <span class="font-semibold text-navy-900">{{ planetName(row.key) }}</span>
                        <AppBadge v-if="row.retrograde" tone="gold" class="ml-2">{{ t('app.astrology.retrograde') }}</AppBadge>
                    </template>
                    <template #cell-sign="{ row }">{{ row.sign_name || '—' }}</template>
                    <template #cell-degree="{ row }">{{ formatDegree(row.degree_in_sign) }}</template>
                    <template #cell-house="{ row }">{{ row.house ?? '—' }}</template>
                    <template #cell-nakshatra="{ row }">{{ nameOf(row.nakshatra) }}</template>
                    <template #cell-pada="{ row }">{{ row.pada ?? '—' }}</template>
                    <template #cell-dignity="{ row }">{{ nameOf(row.dignity) }}</template>
                </DataTable>
            </section>

            <section v-if="report.houses?.length" class="mt-8" :aria-label="t('app.astrology.houses_title')">
                <h2 class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.houses_title') }}</h2>
                <DataTable
                    :columns="[
                        { key: 'house', label: t('app.astrology.house'), align: 'center' },
                        { key: 'sign', label: t('app.astrology.sign') },
                        { key: 'lord', label: t('app.astrology.lord') },
                        { key: 'planets', label: t('app.astrology.planets_title') },
                    ]"
                    :rows="report.houses"
                    row-key="house"
                    :empty-text="t('app.common.none')"
                >
                    <template #cell-sign="{ row }">{{ row.sign_name || '—' }}</template>
                    <template #cell-lord="{ row }">{{ row.lord ? planetName(row.lord) : '—' }}</template>
                    <template #cell-planets="{ row }">
                        {{ (row.planets || []).map((p) => planetName(p.key || p)).join(', ') || '—' }}
                    </template>
                </DataTable>
            </section>

            <div class="mt-8 grid gap-6 lg:grid-cols-2">
                <AppCard v-if="report.nakshatra">
                    <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.nakshatra_details') }}</h2>
                    <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="font-semibold text-navy-500">{{ t('app.astrology.nakshatra') }}</dt>
                            <dd class="text-navy-900">{{ nameOf(report.nakshatra) }}</dd>
                        </div>
                        <div v-if="report.nakshatra.pada">
                            <dt class="font-semibold text-navy-500">{{ t('app.astrology.pada') }}</dt>
                            <dd class="text-navy-900">{{ report.nakshatra.pada }}</dd>
                        </div>
                        <div v-if="report.nakshatra.lord">
                            <dt class="font-semibold text-navy-500">{{ t('app.astrology.lord') }}</dt>
                            <dd class="text-navy-900">{{ planetName(report.nakshatra.lord) }}</dd>
                        </div>
                        <div v-if="report.nakshatra.deity">
                            <dt class="font-semibold text-navy-500">{{ t('app.astrology.deity') }}</dt>
                            <dd class="text-navy-900">{{ nameOf(report.nakshatra.deity) }}</dd>
                        </div>
                    </dl>
                </AppCard>

                <AppCard v-if="report.dasha">
                    <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.dasha') }}</h2>
                    <p v-if="report.dasha.current" class="mt-3 text-sm text-navy-700">
                        <span class="font-semibold text-navy-500">{{ t('app.astrology.current_dasha') }}:</span>
                        <span class="ml-1 font-display text-xl font-semibold text-royal-800">{{ dashaLord(report.dasha.current) }}</span>
                        <span v-if="report.dasha.current.antardasha" class="ml-1">
                            / {{ planetName(report.dasha.current.antardasha) }}
                        </span>
                        <span v-if="report.dasha.current.start" class="block text-navy-600">
                            {{ formatDate(report.dasha.current.start, locale) }}
                            <template v-if="report.dasha.current.end"> – {{ formatDate(report.dasha.current.end, locale) }}</template>
                        </span>
                    </p>
                </AppCard>
            </div>

            <section v-if="report.dasha?.periods?.length" class="mt-8" :aria-label="t('app.astrology.dasha_periods')">
                <h2 class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.dasha_periods') }}</h2>
                <div class="space-y-3">
                    <details
                        v-for="(period, index) in report.dasha.periods"
                        :key="index"
                        class="rounded-card bg-white p-4 shadow-card ring-1 ring-navy-100"
                    >
                        <summary class="flex cursor-pointer flex-wrap items-center justify-between gap-2 text-sm">
                            <span class="font-display text-lg font-semibold text-navy-900">{{ dashaLord(period) }}</span>
                            <span class="text-navy-600">
                                {{ formatDate(period.start, locale) }} – {{ formatDate(period.end, locale) }}
                            </span>
                        </summary>
                        <ul v-if="period.antardashas?.length" class="mt-3 divide-y divide-navy-50 border-t border-navy-100">
                            <li
                                v-for="(sub, subIndex) in period.antardashas"
                                :key="subIndex"
                                class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"
                            >
                                <span class="font-medium text-navy-800">
                                    {{ t('app.astrology.antardasha') }}: {{ dashaLord(sub) }}
                                </span>
                                <span class="text-navy-600">{{ formatDate(sub.start, locale) }} – {{ formatDate(sub.end, locale) }}</span>
                            </li>
                        </ul>
                    </details>
                </div>
            </section>

            <div class="mt-8 grid gap-6 lg:grid-cols-2">
                <AppCard v-if="report.yogas?.length">
                    <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.yogas_title') }}</h2>
                    <ul class="mt-4 space-y-4">
                        <li v-for="(item, index) in report.yogas" :key="index">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-semibold text-navy-900">{{ t(item.name_key, item.name || '') }}</span>
                                <AppBadge :tone="item.present ? 'success' : 'neutral'">
                                    {{ item.present ? t('app.astrology.present') : t('app.astrology.absent') }}
                                </AppBadge>
                            </div>
                            <p v-if="item.description_key" class="mt-1 text-sm text-navy-600">{{ t(item.description_key, item.description || '') }}</p>
                        </li>
                    </ul>
                </AppCard>
                <AppCard v-if="report.doshas?.length">
                    <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.doshas_title') }}</h2>
                    <ul class="mt-4 space-y-4">
                        <li v-for="(item, index) in report.doshas" :key="index">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-semibold text-navy-900">{{ t(item.name_key, item.name || '') }}</span>
                                <AppBadge :tone="item.present ? 'danger' : 'success'">
                                    {{ item.present ? t('app.astrology.present') : t('app.astrology.absent') }}
                                </AppBadge>
                            </div>
                            <p v-if="item.description_key" class="mt-1 text-sm text-navy-600">{{ t(item.description_key, item.description || '') }}</p>
                        </li>
                    </ul>
                </AppCard>
            </div>

            <AppCard v-if="report.interpretation?.length" class="mt-8">
                <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.interpretation_title') }}</h2>
                <div class="mt-4 space-y-5">
                    <article v-for="(item, index) in report.interpretation" :key="index">
                        <h3 class="font-display text-lg font-semibold text-royal-800">
                            {{ t(item.title_key, item.params || {}) }}
                        </h3>
                        <p class="mt-1 whitespace-pre-line text-sm leading-relaxed text-navy-700">
                            {{ t(item.body_key, item.params || {}) }}
                        </p>
                    </article>
                </div>
            </AppCard>

            <p class="mt-8 text-sm text-navy-500">
                {{ report.methodology_key ? t(report.methodology_key) : t('app.astrology.methodology_note') }}
            </p>
            <p class="mt-4">
                <Link href="/kundli" class="font-semibold text-royal-800 hover:underline">{{ t('app.astrology.create_another') }}</Link>
            </p>
        </template>
    </CustomerLayout>
</template>
