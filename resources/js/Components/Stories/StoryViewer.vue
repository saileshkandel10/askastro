<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Eye, HandHeart, Heart, Pause, Play, ThumbsUp, X } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import { rememberViewerToken, storyFetch, viewerToken } from './api.js';

const props = defineProps({
    group: { type: Object, default: null }, // { astrologer, stories[] }
    open: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'seen']);

const { t } = useI18n();
const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);

const index = ref(0);
const progress = ref(0);
const paused = ref(false);
const videoEl = ref(null);
const localReactions = ref({});
const localMine = ref({});
let raf = null;
let startedAt = 0;
let elapsedBeforePause = 0;
const PHOTO_MS = 5000;

const stories = computed(() => props.group?.stories ?? []);
const story = computed(() => stories.value[index.value] ?? null);
const astrologer = computed(() => props.group?.astrologer ?? story.value?.astrologer ?? null);
const reactions = computed(() => localReactions.value[story.value?.id] ?? story.value?.reactions ?? {});
const myReactions = computed(() => localMine.value[story.value?.id] ?? story.value?.my_reactions ?? []);

const REACTION_ICONS = { like: ThumbsUp, heart: Heart, pray: HandHeart };

function stopTimer() {
    if (raf) cancelAnimationFrame(raf);
    raf = null;
}

function startPhotoTimer() {
    stopTimer();
    startedAt = performance.now();
    const tick = (now) => {
        if (paused.value) return;
        const elapsed = elapsedBeforePause + (now - startedAt);
        progress.value = Math.min(1, elapsed / PHOTO_MS);
        if (progress.value >= 1) {
            next();
            return;
        }
        raf = requestAnimationFrame(tick);
    };
    raf = requestAnimationFrame(tick);
}

async function recordView(current) {
    try {
        const data = await storyFetch(`/stories/${current.id}/view`, {
            method: 'POST',
            body: { viewer_token: viewerToken() || null },
        });
        rememberViewerToken(data.viewer_token);
        current.seen = true;
        current.view_count = data.view_count;
        emit('seen', current.id);
    } catch {
        // View recording is best-effort; playback continues.
    }
}

function beginStory() {
    progress.value = 0;
    elapsedBeforePause = 0;
    paused.value = false;
    if (!story.value) return;
    recordView(story.value);
    if (story.value.media_type === 'photo') startPhotoTimer();
    else stopTimer();
}

function next() {
    if (index.value < stories.value.length - 1) {
        index.value += 1;
    } else {
        close();
    }
}

function prev() {
    if (index.value > 0) index.value -= 1;
    else beginStory();
}

function close() {
    stopTimer();
    emit('close');
}

function togglePause() {
    paused.value = !paused.value;
    if (story.value?.media_type === 'video') {
        if (paused.value) videoEl.value?.pause();
        else videoEl.value?.play().catch(() => {});
    } else if (paused.value) {
        elapsedBeforePause += performance.now() - startedAt;
        stopTimer();
    } else {
        startPhotoTimer();
    }
}

function onVideoTime() {
    const el = videoEl.value;
    if (el?.duration) progress.value = Math.min(1, el.currentTime / el.duration);
}

async function react(reaction) {
    if (!user.value || !story.value) return;
    try {
        const data = await storyFetch(`/stories/${story.value.id}/react`, {
            method: 'POST',
            body: { reaction },
        });
        localReactions.value = { ...localReactions.value, [story.value.id]: data.reactions };
        localMine.value = { ...localMine.value, [story.value.id]: data.my_reactions };
    } catch {
        // Keep the previous counts on failure.
    }
}

function onKeydown(event) {
    if (!props.open) return;
    if (event.key === 'Escape') close();
    if (event.key === 'ArrowRight') next();
    if (event.key === 'ArrowLeft') prev();
}

watch(() => props.open, (open) => {
    if (open) {
        index.value = Math.max(0, stories.value.findIndex((s) => !s.seen));
        document.addEventListener('keydown', onKeydown);
        beginStory();
    } else {
        stopTimer();
        document.removeEventListener('keydown', onKeydown);
    }
});
watch(index, () => {
    if (props.open) beginStory();
});
onBeforeUnmount(() => {
    stopTimer();
    document.removeEventListener('keydown', onKeydown);
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open && story"
            class="fixed inset-0 z-50 flex items-center justify-center bg-navy-950/95 p-3 sm:p-6"
            role="dialog"
            aria-modal="true"
            :aria-label="t('app.stories.viewer_label', { name: astrologer?.display_name ?? '' })"
            @click.self="close"
        >
            <div class="relative flex max-h-full w-full max-w-md flex-col overflow-hidden rounded-card bg-navy-900 shadow-raised">
                <!-- Progress bars -->
                <div class="absolute inset-x-3 top-3 z-20 flex gap-1.5">
                    <div v-for="(s, i) in stories" :key="s.id" class="h-1 flex-1 overflow-hidden rounded-full bg-white/30">
                        <div
                            class="h-full rounded-full bg-gold-400"
                            :style="{ width: i < index ? '100%' : i === index ? `${progress * 100}%` : '0%' }"
                        />
                    </div>
                </div>

                <!-- Header: astrologer + profile link -->
                <div class="absolute inset-x-0 top-0 z-10 flex items-center gap-3 bg-gradient-to-b from-navy-950/80 to-transparent px-4 pb-8 pt-6">
                    <img
                        v-if="astrologer?.avatar_url"
                        :src="astrologer.avatar_url"
                        :alt="astrologer.display_name"
                        class="h-10 w-10 rounded-full object-cover ring-2 ring-gold-400"
                    >
                    <span v-else class="flex h-10 w-10 items-center justify-center rounded-full bg-royal-700 font-display text-lg text-gold-300 ring-2 ring-gold-400">
                        {{ (astrologer?.display_name ?? '?').charAt(0) }}
                    </span>
                    <Link v-if="astrologer" :href="astrologer.profile_url" class="min-w-0 flex-1 text-left">
                        <span class="block truncate font-semibold text-white">{{ astrologer.display_name }}</span>
                        <span class="block text-xs text-navy-200">{{ t('app.stories.view_profile') }}</span>
                    </Link>
                    <button type="button" class="rounded-full p-2 text-white hover:bg-white/10" :aria-label="t('app.stories.pause')" @click="togglePause">
                        <Play v-if="paused" class="h-5 w-5" aria-hidden="true" />
                        <Pause v-else class="h-5 w-5" aria-hidden="true" />
                    </button>
                    <button type="button" class="rounded-full p-2 text-white hover:bg-white/10" :aria-label="t('app.stories.close')" @click="close">
                        <X class="h-5 w-5" aria-hidden="true" />
                    </button>
                </div>

                <!-- Media -->
                <div class="relative aspect-[9/16] max-h-[78vh] w-full bg-navy-950">
                    <img
                        v-if="story.media_type === 'photo'"
                        :src="story.media_url"
                        :alt="story.caption || t('app.stories.photo_alt')"
                        class="h-full w-full object-cover"
                    >
                    <video
                        v-else
                        ref="videoEl"
                        :src="story.media_url"
                        :poster="story.thumbnail_url || undefined"
                        class="h-full w-full object-cover"
                        autoplay
                        playsinline
                        @timeupdate="onVideoTime"
                        @ended="next"
                    />
                    <button type="button" class="absolute inset-y-0 left-0 w-1/3" :aria-label="t('app.stories.previous')" @click="prev">
                        <ChevronLeft class="ml-1 h-6 w-6 text-white/70" aria-hidden="true" />
                    </button>
                    <button type="button" class="absolute inset-y-0 right-0 w-1/3" :aria-label="t('app.stories.next')" @click="next">
                        <ChevronRight class="ml-auto mr-1 h-6 w-6 text-white/70" aria-hidden="true" />
                    </button>
                    <p v-if="story.caption" class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-navy-950/85 to-transparent px-4 pb-4 pt-10 text-sm text-ivory-50">
                        {{ story.caption }}
                    </p>
                </div>

                <!-- Reactions + views -->
                <div class="flex items-center gap-2 bg-navy-900 px-4 py-3">
                    <span class="mr-auto inline-flex items-center gap-1.5 text-sm text-navy-200">
                        <Eye class="h-4 w-4" aria-hidden="true" /> {{ story.view_count }}
                    </span>
                    <template v-if="user">
                        <button
                            v-for="reaction in ['like', 'heart', 'pray']"
                            :key="reaction"
                            type="button"
                            class="inline-flex min-h-10 items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-semibold transition"
                            :class="myReactions.includes(reaction) ? 'bg-gold-500 text-navy-950' : 'bg-royal-800 text-ivory-50 hover:bg-royal-700'"
                            :aria-pressed="myReactions.includes(reaction)"
                            :aria-label="t(`app.stories.reactions.${reaction}`)"
                            @click="react(reaction)"
                        >
                            <component :is="REACTION_ICONS[reaction]" class="h-4 w-4" aria-hidden="true" />
                            {{ reactions[reaction] ?? 0 }}
                        </button>
                    </template>
                    <Link v-else href="/login" class="text-sm font-semibold text-gold-300 hover:text-gold-200">
                        {{ t('app.stories.login_to_react') }}
                    </Link>
                </div>
            </div>
        </div>
    </Teleport>
</template>
