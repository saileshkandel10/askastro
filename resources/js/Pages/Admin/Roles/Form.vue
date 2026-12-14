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
    role: { type: Object, default: null },
    permissionGroups: { type: Array, default: () => [] },
});
const { t } = useI18n();
const isEdit = computed(() => !!props.role);
const title = computed(() => (isEdit.value ? t('app.admin.edit_role') : t('app.admin.create_role')));
const form = useForm({
    name: props.role?.name ?? '',
    slug: props.role?.slug ?? '',
    description: props.role?.description ?? '',
    permissions: props.role?.permissions ?? [],
});

function toggleGroup(group, checked) {
    const slugs = group.permissions.map((p) => p.slug);
    form.permissions = checked
        ? [...new Set([...form.permissions, ...slugs])]
        : form.permissions.filter((slug) => !slugs.includes(slug));
}
function groupChecked(group) {
    return group.permissions.every((p) => form.permissions.includes(p.slug));
}
function submit() {
    if (isEdit.value) form.put(`/admin/roles/${props.role.id}`, { preserveScroll: true });
    else form.post('/admin/roles', { preserveScroll: true });
}
</script>

<template>
    <AdminLayout active="roles">
        <Head :title="title" />
        <PageHeader :title="title" :subtitle="t('app.admin.roles_subtitle')">
            <template #actions><AppButton href="/admin/roles" variant="outline">{{ t('app.common.back') }}</AppButton></template>
        </PageHeader>

        <AppCard class="mt-8">
            <form class="space-y-6" @submit.prevent="submit">
                <div class="grid gap-5 sm:grid-cols-2">
                    <FormField id="name" :label="t('app.admin.field_name')" :error="form.errors.name">
                        <input id="name" v-model="form.name" :class="inputClass" required />
                    </FormField>
                    <FormField id="slug" :label="t('app.admin.slug')" :error="form.errors.slug"
                        :hint="role?.is_system ? t('app.admin.system_role_slug_immutable') : t('app.admin.slug_hint')">
                        <input id="slug" v-model="form.slug" :class="inputClass" :disabled="role?.is_system" required />
                    </FormField>
                </div>
                <FormField id="description" :label="t('app.admin.description')" :error="form.errors.description">
                    <textarea id="description" v-model="form.description" rows="2" :class="inputClass" />
                </FormField>

                <fieldset>
                    <legend class="text-sm font-semibold text-navy-800">{{ t('app.admin.select_permissions') }}</legend>
                    <div class="mt-3 grid gap-4 lg:grid-cols-2">
                        <div v-for="group in permissionGroups" :key="group.group"
                            class="rounded-card border border-navy-100 bg-ivory-50 p-4">
                            <label class="flex min-h-11 items-center gap-2.5 font-semibold capitalize text-navy-900">
                                <input type="checkbox" :checked="groupChecked(group)"
                                    class="h-4 w-4 rounded border-navy-300 text-royal-800 focus:ring-gold-500"
                                    @change="toggleGroup(group, $event.target.checked)" />
                                {{ group.group }}
                            </label>
                            <div class="mt-1 space-y-1">
                                <label v-for="permission in group.permissions" :key="permission.slug"
                                    class="flex min-h-9 items-center gap-2.5 rounded-control px-2 py-1 text-sm text-navy-800 hover:bg-white">
                                    <input v-model="form.permissions" type="checkbox" :value="permission.slug"
                                        class="h-4 w-4 rounded border-navy-300 text-royal-800 focus:ring-gold-500" />
                                    <span>{{ permission.name }} <span class="text-xs text-navy-400">({{ permission.slug }})</span></span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <p v-if="form.errors.permissions" role="alert" class="mt-1 text-sm text-danger-700">{{ form.errors.permissions }}</p>
                </fieldset>

                <div class="flex gap-2">
                    <AppButton type="submit" :loading="form.processing">
                        <Save class="h-4 w-4" aria-hidden="true" />{{ t('app.common.save') }}
                    </AppButton>
                    <AppButton href="/admin/roles" variant="ghost">{{ t('app.common.cancel') }}</AppButton>
                </div>
            </form>
        </AppCard>
    </AdminLayout>
</template>
