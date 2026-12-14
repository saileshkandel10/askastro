<script setup>
import { Head } from '@inertiajs/vue3';
import { MoonStar } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import StoryRail from '@/Components/Stories/StoryRail.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';

defineProps({
    rail: { type: Array, default: () => [] },
});

const { t } = useI18n();
</script>

<template>
    <AppLayout>
        <Head :title="t('app.stories.title')" />
        <PageHeader :title="t('app.stories.title')" :subtitle="t('app.stories.subtitle')" />

        <div class="mt-8">
            <StoryRail v-if="rail.length" :rail="rail" :show-title="false" />
            <EmptyState
                v-else
                :icon="MoonStar"
                :title="t('app.stories.empty_title')"
                :body="t('app.stories.empty_body')"
            />
        </div>
    </AppLayout>
</template>
