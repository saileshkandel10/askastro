<script setup>
import { onMounted, ref } from 'vue';
import { MoonStar } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import StoryViewer from './StoryViewer.vue';
import { storyFetch, viewerToken } from './api.js';

/**
 * Story rail for Home / astrologer profile mounts.
 * Pass `rail` from Inertia props, or leave null to fetch
 * GET /stories/rail (optionally scoped with astrologerProfileId).
 */
const props = defineProps({
    rail: { type: Array, default: null },
    astrologerProfileId: { type: Number, default: null },
    showTitle: { type: Boolean, default: true },
});

const { t } = useI18n();
const groups = ref(props.rail ?? []);
const loading = ref(props.rail === null);
const activeGroup = ref(null);

onMounted(async () => {
    if (props.rail !== null) return;
    try {
        const params = new URLSearchParams();
        if (viewerToken()) params.set('viewer_token', viewerToken());
        if (props.astrologerProfileId) params.set('astrologer_profile_id', String(props.astrologerProfileId));
        const query = params.toString();
        const data = await storyFetch(`/stories/rail${query ? `?${query}` : ''}`);
        groups.value = data.rail ?? [];
    } catch {
        groups.value = [];
    } finally {
        loading.value = false;
    }
});

function open(group) {
    activeGroup.value = group;
}

function onSeen(storyId) {
    for (const group of groups.value) {
        const found = group.stories.find((s) => s.id === storyId);
        if (found) {
            found.seen = true;
            group.has_unseen = group.stories.some((s) => !s.seen);
        }
    }
}
</script>

<template>
    <section v-if="loading || groups.length" :aria-label="t('app.stories.title')">
        <h2 v-if="showTitle" class="mb-3 flex items-center gap-2 font-display text-xl font-semibold text-navy-900">
            <MoonStar class="h-5 w-5 text-gold-600" aria-hidden="true" />
            {{ t('app.stories.title') }}
        </h2>
        <div class="flex gap-4 overflow-x-auto pb-2" role="list">
            <button
                v-for="group in groups"
                :key="group.astrologer.id"
                type="button"
                role="listitem"
                class="group flex w-20 shrink-0 flex-col items-center gap-2 text-center focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold-500"
                :aria-label="t('app.stories.view_stories_of', { name: group.astrologer.display_name })"
                @click="open(group)"
            >
                <span
                    class="rounded-full p-[3px] transition group-hover:scale-105"
                    :class="group.has_unseen ? 'bg-gradient-to-tr from-gold-600 via-gold-400 to-royal-500' : 'bg-navy-200'"
                >
                    <img
                        v-if="group.astrologer.avatar_url"
                        :src="group.astrologer.avatar_url"
                        :alt="group.astrologer.display_name"
                        class="h-16 w-16 rounded-full border-2 border-white object-cover"
                    >
                    <span v-else class="flex h-16 w-16 items-center justify-center rounded-full border-2 border-white bg-royal-800 font-display text-2xl text-gold-300">
                        {{ group.astrologer.display_name.charAt(0) }}
                    </span>
                </span>
                <span class="w-full truncate text-xs font-medium text-navy-800">{{ group.astrologer.display_name }}</span>
            </button>
        </div>

        <StoryViewer
            :group="activeGroup"
            :open="activeGroup !== null"
            @close="activeGroup = null"
            @seen="onSeen"
        />
    </section>
</template>
