<script setup>
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    template: { type: Object, default: null },
    locales: { type: Object, default: () => ({}) },
    channels: { type: Array, default: () => [] },
    preview: { type: Object, default: null },
});
const { t } = useI18n();
const isEdit = computed(() => !!props.template);
const title = computed(() => (isEdit.value ? t('app.admin.edit_template') : t('app.admin.create_template')));
const form = useForm({
    key: props.template?.key ?? '',
    locale: props.template?.locale ?? 'en',
    channel: props.template?.channel ?? 'mail',
    subject: props.template?.subject ?? '',
    body: props.template?.body ?? '',
    placeholders: (props.template?.placeholders ?? []).join(', '),
});

function submit() {
    form.transform((data) => ({
        ...data,
        placeholders: data.placeholders.split(',').map((p) => p.trim()).filter(Boolean),
    }));
    if (isEdit.value) form.put(`/admin/notification-templates/${props.template.id}`, { preserveScroll: true });
    else form.post('/admin/notification-templates', { preserveScroll: true });
}
</script>

<template>
    <AdminLayout active="notification-templates">
        <Head :title="title" />
        <PageHeader :title="title" :subtitle="t('app.admin.templates_subtitle')">
            <template #actions><AppButton href="/admin/notification-templates" variant="outline">{{ t('app.common.back') }}</AppButton></template>
        </PageHeader>

        <div class="mt-8 grid gap-6 xl:grid-cols-2">
            <AppCard>
                <form class="space-y-5" @submit.prevent="submit">
                    <FormField id="key" :label="t('app.admin.template_key')" :error="form.errors.key" :hint="t('app.admin.slug_hint')">
                        <input id="key" v-model="form.key" :class="inputClass" required />
                    </FormField>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <FormField id="locale" :label="t('app.admin.filter_locale')" :error="form.errors.locale">
                            <select id="locale" v-model="form.locale" :class="inputClass">
                                <option v-for="(name, code) in locales" :key="code" :value="code">{{ name }}</option>
                            </select>
                        </FormField>
                        <FormField id="channel" :label="t('app.admin.channel')" :error="form.errors.channel">
                            <select id="channel" v-model="form.channel" :class="inputClass">
                                <option v-for="channel in channels" :key="channel" :value="channel">
                                    {{ t(`app.admin.channel_${channel}`) }}
                                </option>
                            </select>
                        </FormField>
                    </div>
                    <FormField id="subject" :label="t('app.admin.subject')" :error="form.errors.subject">
                        <input id="subject" v-model="form.subject" :class="inputClass" />
                    </FormField>
                    <FormField id="body" :label="t('app.admin.body')" :error="form.errors.body">
                        <textarea id="body" v-model="form.body" rows="8" :class="inputClass" required />
                    </FormField>
                    <FormField id="placeholders" :label="t('app.admin.placeholders')"
                        :error="form.errors.placeholders" :hint="t('app.admin.placeholders_hint')">
                        <input id="placeholders" v-model="form.placeholders" :class="inputClass" />
                    </FormField>
                    <div class="flex gap-2">
                        <AppButton type="submit" :loading="form.processing">
                            <Save class="h-4 w-4" aria-hidden="true" />{{ t('app.common.save') }}
                        </AppButton>
                        <AppButton href="/admin/notification-templates" variant="ghost">{{ t('app.common.cancel') }}</AppButton>
                    </div>
                </form>
            </AppCard>

            <AppCard v-if="preview" tone="ivory">
                <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.admin.preview') }}</h2>
                <p v-if="preview.subject" class="mt-4 font-semibold text-navy-900">{{ preview.subject }}</p>
                <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-navy-800">{{ preview.body }}</p>
            </AppCard>
        </div>
    </AdminLayout>
</template>
