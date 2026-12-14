<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Eye, ImagePlus, MoonStar, Trash2 } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AstrologerLayout from '@/Layouts/AstrologerLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatDate, inputClass } from '@/composables/forms';

const props = defineProps({
    stories: { type: Array, default: () => [] },
    limits: { type: Object, default: () => ({}) },
    astrologer: { type: Object, default: null },
});

const { t, locale } = useI18n();
const deleting = ref(null);
const previewUrl = ref(null);

const form = useForm({ media: null, thumbnail: null, caption: '' });

function onMedia(event) {
    const file = event.target.files?.[0] ?? null;
    form.media = file;
    previewUrl.value = file && file.type.startsWith('image/') ? URL.createObjectURL(file) : null;
}

function submit() {
    form.post('/astrologer/stories', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            previewUrl.value = null;
        },
    });
}

function destroy() {
    router.delete(`/astrologer/stories/${deleting.value.id}`, {
        preserveScroll: true,
        onFinish: () => { deleting.value = null; },
    });
}

const statusTone = { pending: 'warning', approved: 'success', rejected: 'danger', removed: 'neutral' };
</script>

<template>
    <AstrologerLayout active="stories">
        <Head :title="t('app.stories.my_title')" />
        <PageHeader :title="t('app.stories.my_title')" :subtitle="t('app.stories.my_subtitle')" />

        <AppCard class="mt-8">
            <h2 class="flex items-center gap-2 font-display text-xl font-semibold text-navy-900">
                <ImagePlus class="h-5 w-5 text-gold-600" aria-hidden="true" />
                {{ t('app.stories.create_title') }}
            </h2>
            <p class="mt-2 text-sm text-navy-600">
                {{ t('app.stories.create_hint', {
                    photo: limits.max_photo_mb ?? 5,
                    video: limits.max_video_mb ?? 25,
                    hours: limits.expiry_hours ?? 24,
                }) }}
                {{ limits.auto_approve ? t('app.stories.auto_approve_note') : t('app.stories.moderation_note') }}
            </p>

            <form class="mt-5 grid gap-4" @submit.prevent="submit">
                <FormField :label="t('app.stories.media_label')" :error="form.errors.media">
                    <input
                        type="file"
                        accept=".jpg,.jpeg,.png,.webp,.mp4,.webm,image/jpeg,image/png,image/webp,video/mp4,video/webm"
                        :class="inputClass"
                        required
                        @change="onMedia"
                    >
                </FormField>
                <img v-if="previewUrl" :src="previewUrl" :alt="t('app.stories.photo_alt')" class="max-h-64 w-auto rounded-card object-cover">
                <FormField :label="t('app.stories.thumbnail_label')" :error="form.errors.thumbnail">
                    <input
                        type="file"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        :class="inputClass"
                        @change="form.thumbnail = $event.target.files?.[0] ?? null"
                    >
                </FormField>
                <FormField :label="t('app.stories.caption_label')" :error="form.errors.caption">
                    <textarea
                        v-model="form.caption"
                        rows="2"
                        :maxlength="limits.caption_max_length ?? 280"
                        :class="inputClass"
                        :placeholder="t('app.stories.caption_placeholder')"
                    />
                </FormField>
                <div>
                    <AppButton type="submit" :loading="form.processing" :disabled="!form.media">
                        {{ t('app.stories.publish') }}
                    </AppButton>
                </div>
            </form>
        </AppCard>

        <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <AppCard v-for="story in stories" :key="story.id" :padded="false" class="overflow-hidden">
                <div class="relative aspect-[4/5] bg-navy-900">
                    <img
                        v-if="story.thumbnail_url || story.media_type === 'photo'"
                        :src="story.thumbnail_url || story.media_url"
                        :alt="story.caption || t('app.stories.photo_alt')"
                        class="h-full w-full object-cover"
                    >
                    <video v-else :src="story.media_url" class="h-full w-full object-cover" muted playsinline preload="metadata" />
                    <AppBadge class="absolute left-3 top-3" :tone="statusTone[story.status] ?? 'neutral'">
                        {{ t(`app.stories.status.${story.status}`) }}
                    </AppBadge>
                </div>
                <div class="space-y-2 p-4">
                    <p v-if="story.caption" class="text-sm text-navy-800">{{ story.caption }}</p>
                    <p v-if="story.moderation_reason" class="text-sm text-danger-700">
                        {{ t('app.stories.moderation_reason') }}: {{ story.moderation_reason }}
                    </p>
                    <p class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-navy-500">
                        <span class="inline-flex items-center gap-1"><Eye class="h-3.5 w-3.5" aria-hidden="true" /> {{ story.view_count }}</span>
                        <span>{{ formatDate(story.created_at, locale) }}</span>
                        <span v-if="story.expires_at">{{ t('app.stories.expires_at') }}: {{ formatDate(story.expires_at, locale) }}</span>
                    </p>
                    <AppButton variant="danger" size="sm" @click="deleting = story">
                        <Trash2 class="h-4 w-4" aria-hidden="true" /> {{ t('app.stories.delete') }}
                    </AppButton>
                </div>
            </AppCard>
        </div>

        <EmptyState
            v-if="!stories.length"
            class="mt-8"
            :icon="MoonStar"
            :title="t('app.stories.my_empty_title')"
            :body="t('app.stories.my_empty_body')"
        />

        <ConfirmDialog
            :open="deleting !== null"
            :title="t('app.stories.delete_title')"
            :body="t('app.stories.delete_body')"
            :confirm-label="t('app.stories.delete')"
            :cancel-label="t('app.common.cancel')"
            danger
            @confirm="destroy"
            @cancel="deleting = null"
        />
    </AstrologerLayout>
</template>
