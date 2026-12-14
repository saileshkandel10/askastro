<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { Lock, PlayCircle } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';

const props = defineProps({
    session: { type: Object, required: true },
    replay_authorized: { type: Boolean, default: false },
});
const { t } = useI18n();

// Direct media files play inline; anything else (provider page/embed)
// is linked out honestly instead of pretending to be a player.
const isDirectMedia = computed(() => /\.(mp4|webm|m3u8)(\?|$)/i.test(props.session.replay_url || ''));
</script>

<template>
    <AppLayout>
        <Head :title="`${t('app.live.replay', 'Replay')} · ${session.title}`" />
        <PageHeader :title="session.title" :subtitle="session.host.display_name" />

        <AppCard class="mt-6">
            <template v-if="replay_authorized && session.replay_url">
                <video
                    v-if="isDirectMedia" :src="session.replay_url" controls
                    class="aspect-video w-full rounded-control bg-navy-900"
                />
                <div v-else class="py-8 text-center">
                    <PlayCircle class="mx-auto h-10 w-10 text-royal-700" aria-hidden="true" />
                    <p class="mt-3 text-sm text-navy-600">
                        {{ t('app.live.replay_external', 'This replay is hosted by the recording provider.') }}
                    </p>
                    <a
                        :href="session.replay_url" target="_blank" rel="noopener noreferrer"
                        class="mt-3 inline-flex min-h-11 items-center rounded-control bg-royal-700 px-4 text-sm font-semibold text-white hover:bg-royal-800"
                    >
                        {{ t('app.live.watch_replay', 'Watch replay') }}
                    </a>
                </div>
            </template>
            <EmptyState
                v-else-if="session.replay_available" :icon="Lock"
                :title="t('app.live.replay_restricted', 'This replay is not available to you')"
                :body="t('app.live.replay_restricted_body', 'The host limited this replay to their favoriters. Favorite the astrologer to watch future replays.')"
            />
            <EmptyState
                v-else :icon="PlayCircle"
                :title="t('app.live.replay_unavailable', 'Replay not available')"
                :body="t('app.live.replay_unavailable_body', 'No recording has been attached to this session.')"
            />
        </AppCard>

        <p class="mt-4 text-sm">
            <Link href="/live" class="font-semibold text-royal-700 hover:text-royal-900">
                {{ t('app.live.back_to_live', 'Back to live sessions') }}
            </Link>
        </p>
    </AppLayout>
</template>
