<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Trash2 } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    translations: { type: Object, required: true },
    filters: { type: Object, required: true },
    locales: { type: Object, default: () => ({}) },
    groups: { type: Array, default: () => [] },
    canUpdate: { type: Boolean, default: false },
});
const { t } = useI18n();
const form = ref({ ...props.filters });
const editing = ref(null);
const removeTarget = ref(null);
const busy = ref(false);
const editForm = useForm({ locale: '', group: '', key: '', value: '' });

const columns = computed(() => [
    { key: 'key', label: t('app.admin.translation_key') },
    { key: 'file_value', label: t('app.admin.file_value') },
    { key: 'effective_value', label: t('app.admin.effective_value') },
    { key: 'source', label: t('app.admin.source') },
    ...(props.canUpdate ? [{ key: 'actions', label: t('app.common.actions'), align: 'right' }] : []),
]);

function applyFilters() {
    router.get('/admin/translations', Object.fromEntries(Object.entries(form.value).filter(([, v]) => v !== '')),
        { preserveState: true, preserveScroll: true });
}
function startEdit(row) {
    editing.value = row.key;
    editForm.locale = props.filters.locale;
    editForm.group = props.filters.group;
    editForm.key = row.key;
    editForm.value = row.effective_value;
    editForm.clearErrors();
}
function saveEdit() {
    editForm.put('/admin/translations', {
        preserveScroll: true,
        onSuccess: () => { editing.value = null; },
    });
}
function confirmRemove() {
    busy.value = true;
    router.delete('/admin/translations', {
        data: { locale: props.filters.locale, group: props.filters.group, key: removeTarget.value.key },
        preserveScroll: true,
        onFinish: () => { busy.value = false; removeTarget.value = null; },
    });
}
</script>

<template>
    <AdminLayout active="translations">
        <Head :title="t('app.admin.translations')" />
        <PageHeader :title="t('app.admin.translations')" :subtitle="t('app.admin.translations_subtitle')" />

        <form class="mt-6 grid gap-3 rounded-card bg-white p-4 shadow-card ring-1 ring-navy-100 sm:grid-cols-2 xl:grid-cols-5" @submit.prevent="applyFilters">
            <FormField id="locale" :label="t('app.admin.filter_locale')">
                <select id="locale" v-model="form.locale" :class="inputClass">
                    <option v-for="(name, code) in locales" :key="code" :value="code">{{ name }}</option>
                </select>
            </FormField>
            <FormField id="group" :label="t('app.admin.group')">
                <select id="group" v-model="form.group" :class="inputClass">
                    <option v-for="group in groups" :key="group" :value="group">{{ group }}</option>
                </select>
            </FormField>
            <FormField id="source" :label="t('app.admin.filter_source')">
                <select id="source" v-model="form.source" :class="inputClass">
                    <option value="">{{ t('app.common.all') }}</option>
                    <option value="database">{{ t('app.admin.source_database') }}</option>
                    <option value="file">{{ t('app.admin.source_file') }}</option>
                </select>
            </FormField>
            <FormField id="search" :label="t('app.common.search')">
                <input id="search" v-model="form.search" type="search" :placeholder="t('app.admin.search_translations_placeholder')" :class="inputClass" />
            </FormField>
            <div class="flex items-end"><AppButton type="submit" variant="secondary">{{ t('app.common.filter') }}</AppButton></div>
        </form>

        <div class="mt-6">
            <DataTable :columns="columns" :rows="translations.data" :empty-text="t('app.admin.no_results')" :caption="t('app.admin.translations')">
                <template #cell-key="{ row }"><code class="text-xs">{{ row.key }}</code></template>
                <template #cell-effective_value="{ row }">
                    <div v-if="editing === row.key" class="min-w-64 space-y-2">
                        <label class="sr-only" :for="`edit-${row.key}`">{{ t('app.admin.edit_override') }}</label>
                        <textarea :id="`edit-${row.key}`" v-model="editForm.value" rows="3" :class="inputClass" />
                        <p v-if="editForm.errors.value" role="alert" class="text-sm text-danger-700">{{ editForm.errors.value }}</p>
                        <div class="flex gap-2">
                            <AppButton size="sm" :loading="editForm.processing" @click="saveEdit">{{ t('app.common.save') }}</AppButton>
                            <AppButton size="sm" variant="ghost" @click="editing = null">{{ t('app.common.cancel') }}</AppButton>
                        </div>
                    </div>
                    <span v-else>{{ row.effective_value }}</span>
                </template>
                <template #cell-source="{ row }">
                    <AppBadge :tone="row.source === 'database' ? 'gold' : 'neutral'">
                        {{ row.source === 'database' ? t('app.admin.source_database') : t('app.admin.source_file') }}
                    </AppBadge>
                </template>
                <template #cell-actions="{ row }">
                    <span class="inline-flex gap-1">
                        <AppButton variant="ghost" size="sm" :aria-label="t('app.admin.edit_override')" @click="startEdit(row)">
                            <Pencil class="h-4 w-4" aria-hidden="true" />
                        </AppButton>
                        <AppButton v-if="row.source === 'database'" variant="ghost" size="sm"
                            :aria-label="t('app.admin.remove_override')" @click="removeTarget = row">
                            <Trash2 class="h-4 w-4 text-danger-700" aria-hidden="true" />
                        </AppButton>
                    </span>
                </template>
            </DataTable>
            <PaginationBar :paginator="translations" />
        </div>

        <ConfirmDialog :open="!!removeTarget" danger :title="t('app.admin.remove_override_title')"
            :body="removeTarget ? `${removeTarget.key}. ${t('app.admin.remove_override_body')}` : ''"
            :confirm-label="t('app.admin.remove_override')" :cancel-label="t('app.common.cancel')"
            :loading="busy" @confirm="confirmRemove" @cancel="removeTarget = null" />
    </AdminLayout>
</template>
