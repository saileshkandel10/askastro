<script setup>
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { BarChart3, Bot, Gift, MoonStar, Radio } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatCard from '@/Components/ui/StatCard.vue';

const props = defineProps({
    report: { type: Object, required: true },
});

const { t, locale } = useI18n();
const RANGES = [7, 30, 90];

const number = computed(() => new Intl.NumberFormat(locale.value || 'en'));
function fmt(value) {
    return number.value.format(value ?? 0);
}
/** Integer paisa -> NPR display (display only; server owns the money). */
function money(paisa) {
    const formatted = new Intl.NumberFormat(locale.value || 'en', {
        minimumFractionDigits: 2, maximumFractionDigits: 2,
    }).format((paisa ?? 0) / 100);
    return `Rs. ${formatted}`;
}

function setRange(days) {
    router.get('/admin/reports/phase6', { days }, { preserveState: true, preserveScroll: true });
}

const sections = computed(() => [
    {
        key: 'ai', icon: Bot, data: props.report.ai,
        stats: props.report.ai?.available ? [
            ['messages', fmt(props.report.ai.messages)],
            ['requests', fmt(props.report.ai.requests)],
            ['tokens', fmt(props.report.ai.tokens)],
            ['cost', money(props.report.ai.cost_paisa)],
            ['revenue', money(props.report.ai.revenue_paisa)],
            ['failures', fmt(props.report.ai.failures)],
        ] : [],
    },
    {
        key: 'live', icon: Radio, data: props.report.live,
        stats: props.report.live?.available ? [
            ['sessions', fmt(props.report.live.sessions)],
            ['live_now', fmt(props.report.live.live_now)],
            ['viewers', fmt(props.report.live.viewers)],
        ] : [],
    },
    {
        key: 'gifts', icon: Gift, data: props.report.gifts,
        stats: props.report.gifts?.available ? [
            ['count', fmt(props.report.gifts.count)],
            ['revenue', money(props.report.gifts.revenue_paisa)],
            ['commission', money(props.report.gifts.commission_paisa)],
        ] : [],
    },
    {
        key: 'stories', icon: MoonStar, data: props.report.stories,
        stats: props.report.stories?.available ? [
            ['total', fmt(props.report.stories.total)],
            ['pending', fmt(props.report.stories.by_status?.pending)],
            ['approved', fmt(props.report.stories.by_status?.approved)],
            ['rejected', fmt(props.report.stories.by_status?.rejected)],
            ['removed', fmt(props.report.stories.by_status?.removed)],
            ['views', fmt(props.report.stories.views)],
            ['reactions', fmt(props.report.stories.reactions)],
        ] : [],
    },
]);
</script>

<template>
    <AdminLayout active="reports-phase6">
        <Head :title="t('app.reports6.title')" />
        <PageHeader :title="t('app.reports6.title')" :subtitle="t('app.reports6.subtitle')">
            <template #actions>
                <div class="flex gap-2" role="group" :aria-label="t('app.reports6.range_label')">
                    <AppButton
                        v-for="days in RANGES"
                        :key="days"
                        size="sm"
                        :variant="report.days === days ? 'primary' : 'outline'"
                        @click="setRange(days)"
                    >
                        {{ t('app.reports6.days', { days }) }}
                    </AppButton>
                </div>
            </template>
        </PageHeader>

        <section v-for="section in sections" :key="section.key" class="mt-10">
            <h2 class="flex items-center gap-2 font-display text-2xl font-semibold text-navy-900">
                <component :is="section.icon" class="h-6 w-6 text-gold-600" aria-hidden="true" />
                {{ t(`app.reports6.${section.key}.title`) }}
            </h2>
            <div v-if="section.data?.available" class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <StatCard
                    v-for="[statKey, value] in section.stats"
                    :key="statKey"
                    :label="t(`app.reports6.${section.key}.${statKey}`)"
                    :value="value"
                    :icon="section.icon"
                />
            </div>
            <AppCard v-else class="mt-4" tone="ivory">
                <p class="flex items-center gap-2 text-sm text-navy-600">
                    <BarChart3 class="h-4 w-4" aria-hidden="true" />
                    {{ t('app.reports6.not_available') }}
                </p>
            </AppCard>
        </section>
    </AdminLayout>
</template>
