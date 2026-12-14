<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({ permission: { type: Object, required: true } });
const { t } = useI18n();
const form = useForm({
    name: props.permission.name ?? '',
    group: props.permission.group ?? '',
    description: props.permission.description ?? '',
});
function submit() {
    form.put(`/admin/permissions/${props.permission.id}`, { preserveScroll: true });
}
</script>

<template>
    <AdminLayout active="permissions">
        <Head :title="t('app.admin.edit_permission')" />
        <PageHeader :title="t('app.admin.edit_permission')" :subtitle="t('app.admin.permissions_subtitle')">
            <template #actions><AppButton href="/admin/permissions" variant="outline">{{ t('app.common.back') }}</AppButton></template>
        </PageHeader>

        <AppCard class="mt-8 max-w-2xl">
            <form class="space-y-5" @submit.prevent="submit">
                <FormField id="slug" :label="t('app.admin.slug')" :hint="t('app.admin.slug_immutable_hint')">
                    <input id="slug" :value="permission.slug" :class="inputClass" disabled />
                </FormField>
                <FormField id="name" :label="t('app.admin.field_name')" :error="form.errors.name">
                    <input id="name" v-model="form.name" :class="inputClass" required />
                </FormField>
                <FormField id="group" :label="t('app.admin.group')" :error="form.errors.group">
                    <input id="group" v-model="form.group" :class="inputClass" required />
                </FormField>
                <FormField id="description" :label="t('app.admin.description')" :error="form.errors.description">
                    <textarea id="description" v-model="form.description" rows="3" :class="inputClass" />
                </FormField>
                <div class="flex gap-2">
                    <AppButton type="submit" :loading="form.processing">
                        <Save class="h-4 w-4" aria-hidden="true" />{{ t('app.common.save') }}
                    </AppButton>
                    <AppButton href="/admin/permissions" variant="ghost">{{ t('app.common.cancel') }}</AppButton>
                </div>
            </form>
        </AppCard>
    </AdminLayout>
</template>
