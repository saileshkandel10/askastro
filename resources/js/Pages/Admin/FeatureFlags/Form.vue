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

const props = defineProps({ flag: { type: Object, default: null } });
const { t } = useI18n();
const isEdit = computed(() => !!props.flag);
const title = computed(() => (isEdit.value ? t('app.admin.edit_flag') : t('app.admin.create_flag')));
const form = useForm({
    key: props.flag?.key ?? '',
    name: props.flag?.name ?? '',
    description: props.flag?.description ?? '',
    is_enabled: props.flag?.is_enabled ?? false,
    rollout_percentage: props.flag?.rollout_percentage ?? null,
});
function submit() {
    if (isEdit.value) form.put(`/admin/feature-flags/${props.flag.id}`, { preserveScroll: true });
    else form.post('/admin/feature-flags', { preserveScroll: true });
}
</script>

<template>
    <AdminLayout active="feature-flags">
        <Head :title="title" />
        <PageHeader :title="title" :subtitle="t('app.admin.feature_flags_subtitle')">
            <template #actions><AppButton href="/admin/feature-flags" variant="outline">{{ t('app.common.back') }}</AppButton></template>
        </PageHeader>

        <AppCard class="mt-8 max-w-2xl">
            <form class="space-y-5" @submit.prevent="submit">
                <FormField id="key" :label="t('app.admin.flag_key')" :error="form.errors.key"
                    :hint="flag?.is_system ? t('app.admin.system_flag_key_immutable') : t('app.admin.slug_hint')">
                    <input id="key" v-model="form.key" :class="inputClass" :disabled="flag?.is_system" required />
                </FormField>
                <FormField id="name" :label="t('app.admin.field_name')" :error="form.errors.name">
                    <input id="name" v-model="form.name" :class="inputClass" required />
                </FormField>
                <FormField id="description" :label="t('app.admin.description')" :error="form.errors.description">
                    <textarea id="description" v-model="form.description" rows="2" :class="inputClass" />
                </FormField>
                <FormField id="rollout_percentage" :label="t('app.admin.rollout')"
                    :error="form.errors.rollout_percentage" :hint="t('app.admin.rollout_hint')">
                    <input id="rollout_percentage" v-model.number="form.rollout_percentage" type="number"
                        min="0" max="100" :class="inputClass" />
                </FormField>
                <label class="flex min-h-11 items-center gap-2.5 rounded-control border border-navy-100 bg-ivory-50 px-3 py-2 text-sm font-medium">
                    <input v-model="form.is_enabled" type="checkbox"
                        class="h-4 w-4 rounded border-navy-300 text-royal-800 focus:ring-gold-500" />
                    {{ t('app.common.enabled') }}
                </label>
                <div class="flex gap-2">
                    <AppButton type="submit" :loading="form.processing">
                        <Save class="h-4 w-4" aria-hidden="true" />{{ t('app.common.save') }}
                    </AppButton>
                    <AppButton href="/admin/feature-flags" variant="ghost">{{ t('app.common.cancel') }}</AppButton>
                </div>
            </form>
        </AppCard>
    </AdminLayout>
</template>
