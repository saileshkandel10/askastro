<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Download, FilePlus2, HeartHandshake, TriangleAlert, Wallet } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    profiles: { type: Array, default: () => [] },
    report: { type: Object, default: null },
    pricePaisa: { type: Number, default: 0 },
    walletBalancePaisa: { type: Number, default: 0 },
});

const { t, locale } = useI18n();

const form = useForm({
    profile_a_id: props.profiles[0]?.id ?? '',
    profile_b_id: props.profiles[1]?.id ?? props.profiles[0]?.id ?? '',
});

const pdfLocale = ref(locale.value || 'en');

const warnings = computed(() => props.report?.warnings || props.report?.birth?.warnings || []);
const totalScore = computed(() => props.report?.total_score ?? props.report?.score ?? null);
const maxScore = computed(() => props.report?.max_score ?? 36);
const categories = computed(() => props.report?.categories || []);
const mangal = computed(() => props.report?.mangal || null);
const partnerAName = computed(() =>
    props.report?.profile_a?.name || props.report?.partner_a?.name || t('app.astrology.partner_a'),
);
const partnerBName = computed(() =>
    props.report?.profile_b?.name || props.report?.partner_b?.name || t('app.astrology.partner_b'),
);

function money(paisa) {
    return `NPR ${((Number(paisa) || 0) / 100).toLocaleString(locale.value, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

function percent(score, max) {
    if (!max) return 0;
    return Math.min(100, Math.max(0, (Number(score) / Number(max)) * 100));
}

function submit() {
    form.post('/matchmaking', { preserveScroll: true });
}
</script>

<template>
    <CustomerLayout active="astrology">
        <Head :title="t('app.astrology.matchmaking_title')" />
        <PageHeader :title="t('app.astrology.matchmaking_title')" :subtitle="t('app.astrology.matchmaking_subtitle')">
            <template v-if="report" #actions>
                <AppButton href="/matchmaking" variant="outline">
                    <FilePlus2 class="h-4 w-4" aria-hidden="true" />{{ t('app.astrology.create_another') }}
                </AppButton>
            </template>
        </PageHeader>

        <template v-if="!report">
            <EmptyState
                v-if="profiles.length < 2"
                class="mt-6"
                :title="t('app.astrology.matchmaking_need_profiles')"
                :body="t('app.astrology.no_profiles_body')"
                :icon="HeartHandshake"
            >
                <template #actions>
                    <AppButton href="/birth-profiles">{{ t('app.astrology.birth_profiles') }}</AppButton>
                </template>
            </EmptyState>
            <AppCard v-else class="mt-6 max-w-2xl">
                <form class="space-y-4" @submit.prevent="submit">
                    <FormField id="match-profile-a" :label="t('app.astrology.select_profile_a')" :error="form.errors.profile_a_id">
                        <select id="match-profile-a" v-model="form.profile_a_id" required :class="inputClass">
                            <option v-for="profile in profiles" :key="profile.id" :value="profile.id">
                                {{ profile.name }} — {{ profile.birth_date }}
                            </option>
                        </select>
                    </FormField>
                    <FormField id="match-profile-b" :label="t('app.astrology.select_profile_b')" :error="form.errors.profile_b_id">
                        <select id="match-profile-b" v-model="form.profile_b_id" required :class="inputClass">
                            <option v-for="profile in profiles" :key="profile.id" :value="profile.id">
                                {{ profile.name }} — {{ profile.birth_date }}
                            </option>
                        </select>
                    </FormField>
                    <p v-if="pricePaisa > 0" class="flex items-center gap-2 text-sm text-navy-700">
                        <Wallet class="h-4 w-4 text-gold-600" aria-hidden="true" />
                        {{ t('app.astrology.price_notice', { price: money(pricePaisa), balance: money(walletBalancePaisa) }) }}
                    </p>
                    <AppButton type="submit" :loading="form.processing">
                        <HeartHandshake class="h-4 w-4" aria-hidden="true" />{{ t('app.astrology.generate_matchmaking') }}
                    </AppButton>
                </form>
            </AppCard>
        </template>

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

            <AppCard tone="dark" class="mt-6 text-center">
                <p class="text-sm font-semibold uppercase tracking-wider text-gold-300">
                    {{ partnerAName }} · {{ partnerBName }}
                </p>
                <p class="mt-2 font-display text-6xl font-semibold text-white">
                    {{ totalScore ?? '—' }}<span class="text-3xl text-navy-200"> / {{ maxScore }}</span>
                </p>
                <p class="mt-2 text-sm text-navy-100">{{ t('app.astrology.total_score') }}</p>
                <div class="mx-auto mt-5 h-2.5 max-w-md overflow-hidden rounded-full bg-white/15" aria-hidden="true">
                    <div class="h-full rounded-full bg-gold-500" :style="{ width: `${percent(totalScore, maxScore)}%` }" />
                </div>
                <p v-if="report.summary_key || report.summary" class="mx-auto mt-5 max-w-2xl text-sm leading-relaxed text-navy-100">
                    {{ report.summary_key ? t(report.summary_key, report.summary_params || {}) : report.summary }}
                </p>
                <div class="mt-6 flex flex-wrap items-end justify-center gap-2">
                    <FormField id="match-pdf-locale" :label="t('app.astrology.pdf_language')">
                        <select id="match-pdf-locale" v-model="pdfLocale" :class="inputClass">
                            <option value="en">EN</option>
                            <option value="ne">NE</option>
                            <option value="hi">HI</option>
                        </select>
                    </FormField>
                    <a
                        :href="`/matchmaking/${report.uuid}/pdf?locale=${pdfLocale}`"
                        class="inline-flex min-h-11 items-center gap-2 rounded-control bg-gold-500 px-4 py-2.5 text-sm font-semibold text-navy-950 shadow-gold hover:bg-gold-400"
                    >
                        <Download class="h-4 w-4" aria-hidden="true" />{{ t('app.astrology.download_pdf') }}
                    </a>
                </div>
            </AppCard>

            <section v-if="categories.length" class="mt-8" :aria-label="t('app.astrology.categories')">
                <h2 class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.categories') }}</h2>
                <DataTable
                    :columns="[
                        { key: 'category', label: t('app.astrology.category') },
                        { key: 'progress', label: t('app.astrology.score') },
                        { key: 'score', label: t('app.astrology.score'), align: 'right' },
                    ]"
                    :rows="categories"
                    row-key="name_key"
                    :empty-text="t('app.common.none')"
                >
                    <template #cell-category="{ row }">
                        <span class="font-semibold text-navy-900">{{ t(row.name_key, row.name || '') }}</span>
                        <span v-if="row.description_key" class="block text-xs text-navy-500">{{ t(row.description_key) }}</span>
                    </template>
                    <template #cell-progress="{ row }">
                        <div class="h-2 w-32 overflow-hidden rounded-full bg-ivory-200 sm:w-48" aria-hidden="true">
                            <div class="h-full rounded-full bg-royal-800" :style="{ width: `${percent(row.score, row.max)}%` }" />
                        </div>
                    </template>
                    <template #cell-score="{ row }">
                        <span class="font-semibold text-navy-900">{{ row.score }}</span>
                        <span class="text-navy-500"> / {{ row.max }}</span>
                    </template>
                </DataTable>
            </section>

            <AppCard v-if="mangal" class="mt-8">
                <h2 class="font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.mangal_dosha') }}</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div class="rounded-card bg-ivory-50 p-4 ring-1 ring-ivory-200">
                        <p class="font-semibold text-navy-900">{{ partnerAName }}</p>
                        <AppBadge :tone="mangal.a?.present ? 'danger' : 'success'" class="mt-2">
                            {{ mangal.a?.present ? t('app.astrology.present') : t('app.astrology.absent') }}
                        </AppBadge>
                        <p v-if="mangal.a?.description_key" class="mt-2 text-sm text-navy-600">{{ t(mangal.a.description_key) }}</p>
                    </div>
                    <div class="rounded-card bg-ivory-50 p-4 ring-1 ring-ivory-200">
                        <p class="font-semibold text-navy-900">{{ partnerBName }}</p>
                        <AppBadge :tone="mangal.b?.present ? 'danger' : 'success'" class="mt-2">
                            {{ mangal.b?.present ? t('app.astrology.present') : t('app.astrology.absent') }}
                        </AppBadge>
                        <p v-if="mangal.b?.description_key" class="mt-2 text-sm text-navy-600">{{ t(mangal.b.description_key) }}</p>
                    </div>
                </div>
                <p v-if="mangal.summary_key" class="mt-4 text-sm leading-relaxed text-navy-700">
                    {{ t(mangal.summary_key, mangal.summary_params || {}) }}
                </p>
            </AppCard>

            <p class="mt-8 text-sm text-navy-500">{{ t('app.astrology.methodology_note') }}</p>
            <p class="mt-4">
                <Link href="/matchmaking" class="font-semibold text-royal-800 hover:underline">{{ t('app.astrology.create_another') }}</Link>
            </p>
        </template>
    </CustomerLayout>
</template>
