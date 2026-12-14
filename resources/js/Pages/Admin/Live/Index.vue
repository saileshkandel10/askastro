<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye, Gift as GiftIcon, Radio, Search, Users } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import { formatMoney } from '@/composables/consultations';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    sessions: { type: Array, default: () => [] },
    pagination: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
    stats: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const status = ref(props.filters.status ?? '');
const search = ref(props.filters.search ?? '');

function apply() {
    router.get('/admin/live', {
        ...(status.value ? { status: status.value } : {}),
        ...(search.value ? { search: search.value } : {}),
    }, { preserveState: true, preserveScroll: true });
}
function act(session, action) {
    router.post(`/admin/live/${session.id}/${action}`, {}, { preserveScroll: true });
}
const tone = (s) => ({ live: 'danger', scheduled: 'royal', ended: 'neutral', cancelled: 'warning' }[s] || 'neutral');
</script>

<template>
    <AdminLayout active="live">
        <Head :title="t('app.live.admin_title', 'Live sessions')" />
        <PageHeader
            :title="t('app.live.admin_title', 'Live sessions')"
            :subtitle="t('app.live.admin_subtitle', 'Oversee live rooms, force-end streams and moderate chat.')"
        />

        <section class="mt-6 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard :label="t('app.live.stat_sessions', 'Sessions')" :value="stats.sessions_total ?? 0" :icon="Radio" />
            <StatCard :label="t('app.live.live_now', 'Live now')" :value="stats.live_now ?? 0" :icon="Eye" />
            <StatCard :label="t('app.live.stat_viewers_now', 'Viewers now')" :value="stats.viewers_now ?? 0" :icon="Users" />
            <StatCard
                :label="t('app.live.stat_gifts_revenue', 'Gift revenue')"
                :value="formatMoney(stats.gifts_revenue_paisa ?? 0, 'NPR', locale)"
                :hint="`${t('app.live.stat_gifts_commission', 'Commission')} ${formatMoney(stats.gifts_commission_paisa ?? 0, 'NPR', locale)}`"
                :icon="GiftIcon"
            />
        </section>

        <form class="mt-6 flex flex-wrap items-end gap-3" @submit.prevent="apply">
            <label class="text-sm font-semibold text-navy-800">
                {{ t('app.live.filter_status', 'Status') }}
                <select v-model="status" :class="[inputClass, 'mt-1.5 w-auto']" @change="apply">
                    <option value="">{{ t('app.live.all_statuses', 'All statuses') }}</option>
                    <option v-for="s in ['scheduled', 'live', 'ended', 'cancelled']" :key="s" :value="s">
                        {{ t(`app.live.status_${s}`, s) }}
                    </option>
                </select>
            </label>
            <label class="text-sm font-semibold text-navy-800">
                {{ t('app.live.search', 'Search') }}
                <span class="relative mt-1.5 block">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-navy-400" aria-hidden="true" />
                    <input v-model="search" :class="[inputClass, 'pl-9']" :placeholder="t('app.live.search_placeholder', 'Title or astrologer')" />
                </span>
            </label>
            <AppButton type="submit" variant="secondary">{{ t('app.live.filter', 'Filter') }}</AppButton>
        </form>

        <EmptyState
            v-if="sessions.length === 0" class="mt-6" :icon="Radio"
            :title="t('app.live.none_found', 'No live sessions found')"
        />
        <div v-else class="mt-6 grid gap-4">
            <AppCard v-for="session in sessions" :key="session.id">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <AppBadge :tone="tone(session.status)" :dot="session.status === 'live'">
                                {{ t(`app.live.status_${session.status}`, session.status) }}
                            </AppBadge>
                            <span v-if="session.status === 'live'" class="inline-flex items-center gap-1 text-sm text-navy-600">
                                <Eye class="h-4 w-4" aria-hidden="true" />{{ session.viewer_count }}
                            </span>
                        </div>
                        <h3 class="mt-2 font-display text-xl font-semibold text-navy-900">{{ session.title }}</h3>
                        <p class="mt-1 text-sm text-navy-600">
                            {{ session.host.display_name }}
                            <template v-if="session.scheduled_at"> · {{ formatDateTime(session.scheduled_at, locale) }}</template>
                            · {{ t('app.live.peak_viewers', 'Peak viewers') }} {{ session.peak_viewers }}
                            · {{ t('app.live.total_viewers', 'Total viewers') }} {{ session.total_viewers }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <AppButton v-if="session.status === 'live'" size="sm" variant="danger" @click="act(session, 'force-end')">
                            {{ t('app.live.force_end', 'Force end') }}
                        </AppButton>
                        <AppButton v-if="session.status === 'scheduled'" size="sm" variant="secondary" @click="act(session, 'cancel')">
                            {{ t('app.live.cancel', 'Cancel') }}
                        </AppButton>
                        <Link :href="`/admin/live/${session.id}`" class="inline-flex min-h-9 items-center rounded-control px-3 text-sm font-semibold text-royal-700 hover:text-royal-900">
                            {{ t('app.live.moderate', 'Moderate') }}
                        </Link>
                    </div>
                </div>
            </AppCard>
        </div>
    </AdminLayout>
</template>
