<script setup>
import { computed, reactive } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Calculator, CheckCircle2, Sunrise, Sunset, XCircle } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    panchang: { type: Object, default: null },
    muhurat: { type: Object, default: null },
    input: { type: Object, default: () => ({}) },
});

const { t } = useI18n();

const form = reactive({
    date: props.input.date || '',
    place: props.input.place || '',
    latitude: props.input.latitude ?? '',
    longitude: props.input.longitude ?? '',
    timezone: props.input.timezone || '',
});

function submit() {
    router.get('/panchang', { ...form }, { preserveState: true, preserveScroll: true });
}

// Server values may be plain strings or { name, name_key, ends_at, ... }.
function nameOf(value) {
    if (!value) return '—';
    if (typeof value === 'string') return value;
    if (value.name_key) return t(value.name_key, value.name || '');
    return value.name || '—';
}

function endsAt(value) {
    return value && typeof value === 'object' ? value.ends_at || value.end || '' : '';
}

function timeOf(value) {
    if (!value) return '—';
    if (typeof value === 'string') return value.length > 5 && value.includes('T') ? value.slice(11, 16) : value;
    return value.time || value.at || '—';
}

function windowText(window) {
    if (!window) return '—';
    const start = window.start || window.starts_at;
    const end = window.end || window.ends_at;
    if (!start && !end) return nameOf(window);
    return `${timeOf(start)} – ${timeOf(end)}`;
}

const elements = computed(() => {
    if (!props.panchang) return [];
    return [
        { key: 'tithi', label: t('app.astrology.tithi'), value: props.panchang.tithi },
        { key: 'vara', label: t('app.astrology.vara'), value: props.panchang.vara },
        { key: 'nakshatra', label: t('app.astrology.nakshatra'), value: props.panchang.nakshatra },
        { key: 'yoga', label: t('app.astrology.yoga'), value: props.panchang.yoga },
        { key: 'karana', label: t('app.astrology.karana'), value: props.panchang.karana },
    ].filter((item) => item.value);
});

const windows = computed(() => {
    if (!props.panchang) return [];
    return [
        { key: 'rahu_kaal', label: t('app.astrology.rahu_kaal'), value: props.panchang.rahu_kaal, tone: 'danger' },
        { key: 'yamaganda', label: t('app.astrology.yamaganda'), value: props.panchang.yamaganda, tone: 'warning' },
        { key: 'gulika', label: t('app.astrology.gulika'), value: props.panchang.gulika, tone: 'warning' },
        { key: 'abhijit', label: t('app.astrology.abhijit'), value: props.panchang.abhijit, tone: 'success' },
    ].filter((item) => item.value);
});

const choghadiyaDay = computed(() => props.panchang?.choghadiya?.day || []);
const choghadiyaNight = computed(() => props.panchang?.choghadiya?.night || []);
const auspiciousWindows = computed(() => props.panchang?.auspicious_windows || []);

function qualityTone(quality) {
    return { good: 'success', auspicious: 'success', bad: 'danger', inauspicious: 'danger', neutral: 'neutral' }[quality] || 'neutral';
}

function choghadiyaColumns() {
    return [
        { key: 'name', label: t('app.astrology.name') },
        { key: 'window', label: t('app.astrology.window') },
        { key: 'quality', label: t('app.astrology.quality') },
    ];
}
</script>

<template>
    <AppLayout>
        <Head :title="t('app.astrology.panchang_title')" />
        <PageHeader :title="t('app.astrology.panchang_title')" :subtitle="t('app.astrology.panchang_subtitle')" />
        <p class="mt-3">
            <AppBadge tone="gold">{{ t('app.astrology.calculated_label') }}</AppBadge>
            <span class="ml-2 text-sm text-navy-600">{{ t('app.astrology.calculated_note') }}</span>
        </p>

        <AppCard class="mt-6">
            <form class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="submit">
                <FormField id="panchang-date" :label="t('app.astrology.date')">
                    <input id="panchang-date" v-model="form.date" type="date" required :class="inputClass" />
                </FormField>
                <FormField id="panchang-place" :label="t('app.astrology.place')">
                    <input id="panchang-place" v-model="form.place" type="text" :class="inputClass" />
                </FormField>
                <FormField id="panchang-timezone" :label="t('app.astrology.timezone')">
                    <input id="panchang-timezone" v-model="form.timezone" type="text" required :class="inputClass" />
                </FormField>
                <FormField id="panchang-latitude" :label="t('app.astrology.latitude')">
                    <input id="panchang-latitude" v-model="form.latitude" type="number" step="any" min="-90" max="90" required :class="inputClass" />
                </FormField>
                <FormField id="panchang-longitude" :label="t('app.astrology.longitude')">
                    <input id="panchang-longitude" v-model="form.longitude" type="number" step="any" min="-180" max="180" required :class="inputClass" />
                </FormField>
                <div class="flex items-end">
                    <AppButton type="submit">
                        <Calculator class="h-4 w-4" aria-hidden="true" />{{ t('app.astrology.calculate') }}
                    </AppButton>
                </div>
            </form>
        </AppCard>

        <EmptyState
            v-if="!panchang && !muhurat"
            class="mt-6"
            :title="t('app.astrology.no_panchang')"
            :body="t('app.astrology.no_panchang_body')"
            :icon="Sunrise"
        />

        <template v-if="panchang">
            <section class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3" :aria-label="t('app.astrology.panchang_title')">
                <StatCard
                    v-for="element in elements"
                    :key="element.key"
                    :label="element.label"
                    :value="nameOf(element.value)"
                    :hint="endsAt(element.value) ? t('app.astrology.ends_at', { time: timeOf(endsAt(element.value)) }) : undefined"
                />
                <StatCard v-if="panchang.sunrise" :label="t('app.astrology.sunrise')" :value="timeOf(panchang.sunrise)" :icon="Sunrise" />
                <StatCard v-if="panchang.sunset" :label="t('app.astrology.sunset')" :value="timeOf(panchang.sunset)" :icon="Sunset" />
            </section>

            <section v-if="windows.length" class="mt-8" :aria-label="t('app.astrology.windows_title')">
                <h2 class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.windows_title') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <AppCard v-for="window in windows" :key="window.key">
                        <AppBadge :tone="window.tone">{{ window.label }}</AppBadge>
                        <p class="mt-3 font-display text-xl font-semibold text-navy-900">{{ windowText(window.value) }}</p>
                    </AppCard>
                </div>
            </section>

            <section v-if="auspiciousWindows.length" class="mt-8" :aria-label="t('app.astrology.auspicious_windows')">
                <h2 class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.auspicious_windows') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <AppCard v-for="(window, index) in auspiciousWindows" :key="index">
                        <p class="font-semibold text-navy-900">{{ nameOf(window) }}</p>
                        <p class="mt-1 text-sm text-navy-600">{{ windowText(window) }}</p>
                    </AppCard>
                </div>
            </section>

            <div v-if="choghadiyaDay.length || choghadiyaNight.length" class="mt-8 grid gap-6 lg:grid-cols-2">
                <section v-if="choghadiyaDay.length" :aria-label="t('app.astrology.choghadiya_day')">
                    <h2 class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.choghadiya_day') }}</h2>
                    <DataTable :columns="choghadiyaColumns()" :rows="choghadiyaDay" row-key="name_key" :empty-text="t('app.common.none')">
                        <template #cell-name="{ row }">{{ row.name_key ? t(row.name_key, row.name || '') : nameOf(row) }}</template>
                        <template #cell-window="{ row }">{{ windowText(row) }}</template>
                        <template #cell-quality="{ row }">
                            <AppBadge :tone="qualityTone(row.quality)">
                                {{ t(`app.astrology.quality_${row.quality}`, row.quality || '') }}
                            </AppBadge>
                        </template>
                    </DataTable>
                </section>
                <section v-if="choghadiyaNight.length" :aria-label="t('app.astrology.choghadiya_night')">
                    <h2 class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.choghadiya_night') }}</h2>
                    <DataTable :columns="choghadiyaColumns()" :rows="choghadiyaNight" row-key="name_key" :empty-text="t('app.common.none')">
                        <template #cell-name="{ row }">{{ row.name_key ? t(row.name_key, row.name || '') : nameOf(row) }}</template>
                        <template #cell-window="{ row }">{{ windowText(row) }}</template>
                        <template #cell-quality="{ row }">
                            <AppBadge :tone="qualityTone(row.quality)">
                                {{ t(`app.astrology.quality_${row.quality}`, row.quality || '') }}
                            </AppBadge>
                        </template>
                    </DataTable>
                </section>
            </div>
        </template>

        <AppCard v-if="muhurat" class="mt-8">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.muhurat_title') }}</h2>
                    <p v-if="muhurat.verdict_key" class="mt-1 text-sm text-navy-600">{{ t(muhurat.verdict_key, muhurat.verdict || '') }}</p>
                </div>
                <div v-if="muhurat.score !== null && muhurat.score !== undefined" class="text-right">
                    <p class="text-xs font-bold uppercase tracking-wider text-navy-500">{{ t('app.astrology.muhurat_score') }}</p>
                    <p class="font-display text-4xl font-semibold text-royal-800">{{ muhurat.score }}</p>
                </div>
            </div>
            <ul v-if="muhurat.factors?.length" class="mt-5 divide-y divide-navy-50">
                <li v-for="(factor, index) in muhurat.factors" :key="index" class="flex items-center gap-3 py-2.5 text-sm">
                    <CheckCircle2 v-if="factor.good" class="h-5 w-5 shrink-0 text-success-600" aria-hidden="true" />
                    <XCircle v-else class="h-5 w-5 shrink-0 text-danger-600" aria-hidden="true" />
                    <span class="text-navy-800">{{ t(`app.astrology.muhurat_factors.${factor.key}`, factor.key || '') }}</span>
                    <AppBadge :tone="factor.good ? 'success' : 'danger'" class="ml-auto">
                        {{ factor.good ? t('app.astrology.favourable') : t('app.astrology.unfavourable') }}
                    </AppBadge>
                </li>
            </ul>
        </AppCard>
    </AppLayout>
</template>
