<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye, Radio } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatDateTime } from '@/composables/forms';

defineProps({
    sessions: { type: Array, default: () => [] },
    pagination: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();

const tone = (status) => ({ live: 'danger', scheduled: 'royal', ended: 'neutral', cancelled: 'warning' }[status] || 'neutral');
function act(session, action) {
    router.post(`/live/${session.id}/${action}`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <Head :title="t('app.live.my_sessions', 'My live sessions')" />
        <PageHeader :title="t('app.live.my_sessions', 'My live sessions')">
            <template #actions>
                <AppButton href="/live/create">
                    <Radio class="h-4 w-4" aria-hidden="true" />
                    {{ t('app.live.schedule', 'Schedule a live session') }}
                </AppButton>
            </template>
        </PageHeader>

        <EmptyState
            v-if="sessions.length === 0" class="mt-6" :icon="Radio"
            :title="t('app.live.none_mine', 'You have not scheduled any live sessions yet')"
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
                            <template v-if="session.scheduled_at">{{ formatDateTime(session.scheduled_at, locale) }} · </template>
                            {{ t('app.live.peak_viewers', 'Peak viewers') }}: {{ session.peak_viewers }} ·
                            {{ t('app.live.total_viewers', 'Total viewers') }}: {{ session.total_viewers }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <AppButton v-if="session.can.go_live" size="sm" @click="act(session, 'go-live')">
                            {{ t('app.live.go_live', 'Go live') }}
                        </AppButton>
                        <AppButton v-if="session.can.end" size="sm" variant="danger" @click="act(session, 'end')">
                            {{ t('app.live.end', 'End session') }}
                        </AppButton>
                        <AppButton v-if="session.can.cancel" size="sm" variant="secondary" @click="act(session, 'cancel')">
                            {{ t('app.live.cancel', 'Cancel') }}
                        </AppButton>
                        <Link :href="`/live/${session.id}`" class="inline-flex min-h-9 items-center rounded-control px-3 text-sm font-semibold text-royal-700 hover:text-royal-900">
                            {{ t('app.live.view_room', 'View room') }}
                        </Link>
                    </div>
                </div>
            </AppCard>
        </div>
    </AppLayout>
</template>
