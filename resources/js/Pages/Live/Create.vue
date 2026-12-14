<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { Radio } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    slow_mode_max_seconds: { type: Number, default: 300 },
});
const { t } = useI18n();

const form = useForm({
    title: '',
    description: '',
    category: '',
    language: 'en',
    scheduled_at: '',
    slow_mode_seconds: 0,
    replay_visibility: 'none',
});

function submit() {
    form.transform((data) => ({
        ...data,
        description: data.description || null,
        category: data.category || null,
        scheduled_at: data.scheduled_at ? new Date(data.scheduled_at).toISOString() : null,
        slow_mode_seconds: Number(data.slow_mode_seconds) || 0,
    })).post('/live');
}
</script>

<template>
    <AppLayout>
        <Head :title="t('app.live.schedule', 'Schedule a live session')" />
        <PageHeader
            :title="t('app.live.schedule', 'Schedule a live session')"
            :subtitle="t('app.live.schedule_subtitle', 'Your favoriters are notified when you schedule and when you go live.')"
        />
        <AppCard class="mt-6 max-w-2xl">
            <form class="grid gap-5" @submit.prevent="submit">
                <FormField id="live-title" :label="t('app.live.field_title', 'Title')" :error="form.errors.title">
                    <input id="live-title" v-model="form.title" :class="inputClass" required maxlength="160" />
                </FormField>
                <FormField id="live-description" :label="t('app.live.field_description', 'Description')" :error="form.errors.description">
                    <textarea id="live-description" v-model="form.description" :class="inputClass" rows="3" maxlength="2000" />
                </FormField>
                <div class="grid gap-5 sm:grid-cols-2">
                    <FormField id="live-category" :label="t('app.live.field_category', 'Category')" :error="form.errors.category">
                        <input id="live-category" v-model="form.category" :class="inputClass" maxlength="60" />
                    </FormField>
                    <FormField id="live-language" :label="t('app.live.field_language', 'Language')" :error="form.errors.language">
                        <select id="live-language" v-model="form.language" :class="inputClass">
                            <option value="en">English</option>
                            <option value="ne">नेपाली</option>
                            <option value="hi">हिन्दी</option>
                        </select>
                    </FormField>
                    <FormField
                        id="live-scheduled-at"
                        :label="t('app.live.field_scheduled_at', 'Scheduled at (optional)')"
                        :error="form.errors.scheduled_at"
                        :hint="t('app.live.field_scheduled_at_hint', 'Leave empty to go live whenever you are ready.')"
                    >
                        <input id="live-scheduled-at" v-model="form.scheduled_at" type="datetime-local" :class="inputClass" />
                    </FormField>
                    <FormField
                        id="live-slow-mode"
                        :label="t('app.live.field_slow_mode', 'Chat slow mode (seconds)')"
                        :error="form.errors.slow_mode_seconds"
                        :hint="t('app.live.field_slow_mode_hint', 'Minimum seconds between messages per viewer. 0 is off.')"
                    >
                        <input
                            id="live-slow-mode" v-model.number="form.slow_mode_seconds" type="number"
                            min="0" :max="props.slow_mode_max_seconds" :class="inputClass"
                        />
                    </FormField>
                    <FormField id="live-replay-visibility" :label="t('app.live.field_replay_visibility', 'Replay visibility')" :error="form.errors.replay_visibility">
                        <select id="live-replay-visibility" v-model="form.replay_visibility" :class="inputClass">
                            <option value="none">{{ t('app.live.replay_none', 'No replay') }}</option>
                            <option value="followers">{{ t('app.live.replay_followers', 'Favoriters only') }}</option>
                            <option value="public">{{ t('app.live.replay_public', 'Public') }}</option>
                        </select>
                    </FormField>
                </div>
                <div>
                    <AppButton type="submit" :loading="form.processing">
                        <Radio class="h-4 w-4" aria-hidden="true" />
                        {{ t('app.live.schedule', 'Schedule a live session') }}
                    </AppButton>
                </div>
            </form>
        </AppCard>
    </AppLayout>
</template>
