<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { CalendarClock, Eye, PlayCircle, Radio } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatDateTime } from '@/composables/forms';

defineProps({
    live_now: { type: Array, default: () => [] },
    upcoming: { type: Array, default: () => [] },
    replays: { type: Array, default: () => [] },
    can_host: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
</script>

<template>
    <AppLayout>
        <Head :title="t('app.live.title', 'Live sessions')" />
        <PageHeader
            :title="t('app.live.title', 'Live sessions')"
            :subtitle="t('app.live.subtitle', 'Watch astrologers live, ask questions in chat and send virtual gifts.')"
        >
            <template v-if="can_host" #actions>
                <AppButton href="/live/create">
                    <Radio class="h-4 w-4" aria-hidden="true" />
                    {{ t('app.live.schedule', 'Schedule a live session') }}
                </AppButton>
                <AppButton href="/live/manage" variant="secondary">
                    {{ t('app.live.my_sessions', 'My live sessions') }}
                </AppButton>
            </template>
        </PageHeader>

        <section class="mt-8" :aria-label="t('app.live.live_now', 'Live now')">
            <h2 class="font-display text-2xl font-semibold text-navy-900">
                {{ t('app.live.live_now', 'Live now') }}
            </h2>
            <EmptyState
                v-if="live_now.length === 0"
                class="mt-4"
                :icon="Radio"
                :title="t('app.live.none_live', 'No one is live right now')"
                :body="t('app.live.none_live_body', 'Check the upcoming sessions below and join when they start.')"
            />
            <div v-else class="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <AppCard v-for="session in live_now" :key="session.id">
                    <div class="flex items-center justify-between gap-3">
                        <AppBadge tone="danger" dot>{{ t('app.live.badge_live', 'LIVE') }}</AppBadge>
                        <span class="inline-flex items-center gap-1 text-sm text-navy-600">
                            <Eye class="h-4 w-4" aria-hidden="true" />{{ session.viewer_count }}
                        </span>
                    </div>
                    <h3 class="mt-3 font-display text-xl font-semibold text-navy-900">{{ session.title }}</h3>
                    <p class="mt-1 text-sm text-navy-600">{{ session.host.display_name }}</p>
                    <p v-if="session.description" class="mt-2 line-clamp-2 text-sm text-navy-600">{{ session.description }}</p>
                    <AppButton :href="`/live/${session.id}`" class="mt-4" block>
                        {{ t('app.live.join_room', 'Join room') }}
                    </AppButton>
                </AppCard>
            </div>
        </section>

        <section class="mt-10" :aria-label="t('app.live.upcoming', 'Upcoming')">
            <h2 class="font-display text-2xl font-semibold text-navy-900">
                {{ t('app.live.upcoming', 'Upcoming') }}
            </h2>
            <EmptyState
                v-if="upcoming.length === 0"
                class="mt-4"
                :icon="CalendarClock"
                :title="t('app.live.none_upcoming', 'No upcoming sessions')"
            />
            <div v-else class="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <AppCard v-for="session in upcoming" :key="session.id">
                    <AppBadge tone="royal">{{ t('app.live.status_scheduled', 'Scheduled') }}</AppBadge>
                    <h3 class="mt-3 font-display text-xl font-semibold text-navy-900">{{ session.title }}</h3>
                    <p class="mt-1 text-sm text-navy-600">{{ session.host.display_name }}</p>
                    <p v-if="session.scheduled_at" class="mt-2 inline-flex items-center gap-1 text-sm text-navy-600">
                        <CalendarClock class="h-4 w-4" aria-hidden="true" />
                        {{ formatDateTime(session.scheduled_at, locale) }}
                    </p>
                    <AppButton :href="`/live/${session.id}`" variant="secondary" class="mt-4" block>
                        {{ t('app.live.view_room', 'View room') }}
                    </AppButton>
                </AppCard>
            </div>
        </section>

        <section v-if="replays.length" class="mt-10" :aria-label="t('app.live.replays', 'Replays')">
            <h2 class="font-display text-2xl font-semibold text-navy-900">
                {{ t('app.live.replays', 'Replays') }}
            </h2>
            <div class="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <AppCard v-for="session in replays" :key="session.id">
                    <AppBadge tone="neutral">{{ t('app.live.replay', 'Replay') }}</AppBadge>
                    <h3 class="mt-3 font-display text-xl font-semibold text-navy-900">{{ session.title }}</h3>
                    <p class="mt-1 text-sm text-navy-600">{{ session.host.display_name }}</p>
                    <Link :href="`/live/${session.id}/replay`" class="mt-4 inline-flex items-center gap-2 text-sm font-semibold text-royal-700 hover:text-royal-900">
                        <PlayCircle class="h-4 w-4" aria-hidden="true" />
                        {{ t('app.live.watch_replay', 'Watch replay') }}
                    </Link>
                </AppCard>
            </div>
        </section>
    </AppLayout>
</template>
