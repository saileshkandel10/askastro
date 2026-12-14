<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { BookOpenText, CalendarRange } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatDate } from '@/composables/forms';

const props = defineProps({
    period: { type: String, default: 'daily' },
    sign: { type: String, default: null },
    signs: { type: Array, default: () => [] },
    content: { type: Object, default: null },
    contents: { type: Array, default: () => [] },
});

const { t, locale } = useI18n();

const PERIODS = ['daily', 'weekly', 'monthly', 'yearly'];
const FALLBACK_SIGNS = [
    'aries', 'taurus', 'gemini', 'cancer', 'leo', 'virgo',
    'libra', 'scorpio', 'sagittarius', 'capricorn', 'aquarius', 'pisces',
];

const signList = computed(() =>
    props.signs.length
        ? props.signs
        : FALLBACK_SIGNS.map((slug) => ({ slug, name_key: `app.astrology.signs.${slug}` })),
);
const currentSign = computed(() => props.sign || 'aries');
const pageTitle = computed(() => props.content?.title || t('app.astrology.horoscope_title'));
const metaDescription = computed(() =>
    props.content?.body
        ? String(props.content.body).slice(0, 160)
        : t('app.astrology.horoscope_meta_description'),
);

function signLabel(item) {
    return item.name_key ? t(item.name_key, item.name || item.slug) : (item.name || item.slug);
}
</script>

<template>
    <AppLayout>
        <Head :title="pageTitle">
            <meta name="description" :content="metaDescription" />
        </Head>
        <PageHeader :title="t('app.astrology.horoscope_title')" :subtitle="t('app.astrology.horoscope_subtitle')" />
        <p class="mt-3 flex flex-wrap items-center gap-2">
            <AppBadge tone="royal">
                <BookOpenText class="h-3.5 w-3.5" aria-hidden="true" />{{ t('app.astrology.editorial_label') }}
            </AppBadge>
            <span class="text-sm text-navy-600">{{ t('app.astrology.editorial_note') }}</span>
        </p>

        <nav class="mt-6 flex flex-wrap gap-2" :aria-label="t('app.astrology.period')">
            <Link
                v-for="item in PERIODS"
                :key="item"
                :href="`/horoscope/${item}/${currentSign}`"
                :class="[
                    'inline-flex min-h-11 items-center rounded-control px-4 py-2.5 text-sm font-semibold transition',
                    period === item
                        ? 'bg-royal-800 text-white'
                        : 'bg-white text-navy-800 ring-1 ring-navy-200 hover:border-gold-500 hover:text-royal-800',
                ]"
                :aria-current="period === item ? 'page' : undefined"
            >
                {{ t(`app.astrology.period_${item}`) }}
            </Link>
        </nav>

        <nav class="mt-4 grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-6" :aria-label="t('app.astrology.sign')">
            <Link
                v-for="item in signList"
                :key="item.slug"
                :href="`/horoscope/${period}/${item.slug}`"
                :class="[
                    'flex min-h-11 items-center justify-center rounded-control px-2 py-2.5 text-center text-sm font-semibold transition',
                    currentSign === item.slug
                        ? 'bg-gold-500 text-navy-950 shadow-gold'
                        : 'bg-white text-navy-800 ring-1 ring-navy-200 hover:text-royal-800',
                ]"
                :aria-current="currentSign === item.slug ? 'page' : undefined"
            >
                {{ signLabel(item) }}
            </Link>
        </nav>

        <AppCard v-if="content" class="mt-8">
            <div class="flex flex-wrap items-center gap-2">
                <AppBadge tone="gold">{{ t(`app.astrology.period_${content.period || period}`) }}</AppBadge>
                <AppBadge tone="neutral">{{ signLabel(signList.find((s) => s.slug === (content.sign || currentSign)) || { slug: content.sign || currentSign }) }}</AppBadge>
                <AppBadge tone="royal">{{ t('app.astrology.editorial_label') }}</AppBadge>
            </div>
            <h2 class="mt-4 font-display text-3xl font-semibold leading-tight text-navy-900">{{ content.title }}</h2>
            <p v-if="content.starts_on || content.ends_on" class="mt-2 flex items-center gap-2 text-sm text-navy-500">
                <CalendarRange class="h-4 w-4 text-gold-600" aria-hidden="true" />
                {{ t('app.astrology.valid_period', { from: formatDate(content.starts_on, locale), to: formatDate(content.ends_on, locale) }) }}
            </p>
            <div class="gold-rule mt-4 w-20" aria-hidden="true" />
            <p class="mt-4 whitespace-pre-line leading-relaxed text-navy-800">{{ content.body }}</p>
        </AppCard>

        <EmptyState
            v-else
            class="mt-8"
            :title="t('app.astrology.no_horoscope')"
            :body="t('app.astrology.no_horoscope_body')"
            :icon="BookOpenText"
        />

        <section v-if="contents.length" class="mt-10" :aria-label="t('app.astrology.more_horoscopes')">
            <h2 class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.astrology.more_horoscopes') }}</h2>
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <AppCard v-for="item in contents" :key="item.id || `${item.period}-${item.sign}`">
                    <div class="flex flex-wrap items-center gap-2">
                        <AppBadge tone="gold">{{ t(`app.astrology.period_${item.period}`) }}</AppBadge>
                        <AppBadge tone="royal">{{ t('app.astrology.editorial_label') }}</AppBadge>
                    </div>
                    <h3 class="mt-3 font-display text-xl font-semibold text-navy-900">{{ item.title }}</h3>
                    <p v-if="item.starts_on || item.ends_on" class="mt-1 text-xs text-navy-500">
                        {{ t('app.astrology.valid_period', { from: formatDate(item.starts_on, locale), to: formatDate(item.ends_on, locale) }) }}
                    </p>
                    <Link
                        :href="`/horoscope/${item.period}/${item.sign}`"
                        class="mt-4 inline-block text-sm font-semibold text-royal-800 hover:underline"
                    >
                        {{ t('app.astrology.read_more') }}
                    </Link>
                </AppCard>
            </div>
        </section>
    </AppLayout>
</template>
