<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Pencil, Plus, Star, Trash2 } from 'lucide-vue-next';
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
    resource: { type: String, required: true }, // countries|currencies|locales
    fields: { type: Array, required: true },
    rows: { type: Object, required: true },
    filters: { type: Object, required: true },
    defaultable: { type: Boolean, default: false },
    can: { type: Object, required: true },
});
const { t } = useI18n();
const title = computed(() => t(`app.admin.${props.resource === 'locales' ? 'languages' : props.resource}`));
const subtitle = computed(() => t(`app.admin.${props.resource}_subtitle`));
const base = computed(() => `/admin/${props.resource}`);
const form = ref({ search: props.filters.search || '', active: props.filters.active || '' });
const deleteTarget = ref(null);
const defaultTarget = ref(null);
const busy = ref(false);

const columns = computed(() => [
    ...props.fields.map((field) => ({ key: field.name, label: t(field.label) })),
    { key: 'actions', label: t('app.common.actions'), align: 'right' },
]);

function applyFilters() {
    router.get(base.value, Object.fromEntries(Object.entries(form.value).filter(([, v]) => v !== '')),
        { preserveState: true, preserveScroll: true });
}
function clearFilters() {
    form.value = { search: '', active: '' };
    router.get(base.value, {}, { preserveState: true, preserveScroll: true });
}
function confirmDelete() {
    busy.value = true;
    router.delete(`${base.value}/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => { busy.value = false; deleteTarget.value = null; },
    });
}
function confirmSetDefault() {
    busy.value = true;
    router.post(`${base.value}/${defaultTarget.value.id}/set-default`, {}, {
        preserveScroll: true,
        onFinish: () => { busy.value = false; defaultTarget.value = null; },
    });
}
function rowLabel(row) {
    return row.name || row.code || row.iso2 || `#${row.id}`;
}
</script>

<template>
    <AdminLayout :active="resource">
        <Head :title="title" />
        <PageHeader :title="title" :subtitle="subtitle">
            <template v-if="can.create" #actions>
                <AppButton :href="`${base}/create`"><Plus class="h-4 w-4" aria-hidden="true" />{{ t('app.admin.create_record') }}</AppButton>
            </template>
        </PageHeader>

        <form class="mt-6 grid gap-3 rounded-card bg-white p-4 shadow-card ring-1 ring-navy-100 sm:grid-cols-3" @submit.prevent="applyFilters">
            <FormField id="search" :label="t('app.common.search')">
                <input id="search" v-model="form.search" type="search" :placeholder="t('app.admin.search_records_placeholder')" :class="inputClass" />
            </FormField>
            <FormField id="active" :label="t('app.admin.filter_active')">
                <select id="active" v-model="form.active" :class="inputClass">
                    <option value="">{{ t('app.common.all') }}</option>
                    <option value="1">{{ t('app.common.active') }}</option>
                    <option value="0">{{ t('app.common.inactive') }}</option>
                </select>
            </FormField>
            <div class="flex items-end gap-2">
                <AppButton type="submit" variant="secondary">{{ t('app.common.filter') }}</AppButton>
                <AppButton variant="ghost" @click="clearFilters">{{ t('app.common.clear_filters') }}</AppButton>
            </div>
        </form>

        <div class="mt-6">
            <DataTable :columns="columns" :rows="rows.data" :empty-text="t('app.admin.no_results')" :caption="title">
                <template v-for="field in fields" :key="field.name" #[`cell-${field.name}`]="{ row }">
                    <AppBadge v-if="field.name === 'is_active'" :tone="row.is_active ? 'success' : 'neutral'">
                        {{ row.is_active ? t('app.common.active') : t('app.common.inactive') }}
                    </AppBadge>
                    <AppBadge v-else-if="field.name === 'is_default' && row.is_default" tone="gold">
                        {{ t('app.common.default') }}
                    </AppBadge>
                    <span v-else-if="field.type === 'checkbox'">{{ row[field.name] ? t('app.common.yes') : t('app.common.no') }}</span>
                    <span v-else>{{ row[field.name] }}</span>
                </template>
                <template #cell-actions="{ row }">
                    <span class="inline-flex gap-1">
                        <AppButton v-if="defaultable && can.update && !row.is_default" variant="ghost" size="sm"
                            :aria-label="t('app.admin.set_default')" @click="defaultTarget = row">
                            <Star class="h-4 w-4" aria-hidden="true" />
                        </AppButton>
                        <AppButton v-if="can.update" :href="`${base}/${row.id}/edit`" variant="ghost" size="sm" :aria-label="t('app.common.edit')">
                            <Pencil class="h-4 w-4" aria-hidden="true" />
                        </AppButton>
                        <AppButton v-if="can.delete" variant="ghost" size="sm" :aria-label="t('app.common.delete')" @click="deleteTarget = row">
                            <Trash2 class="h-4 w-4 text-danger-700" aria-hidden="true" />
                        </AppButton>
                    </span>
                </template>
            </DataTable>
            <PaginationBar :paginator="rows" />
        </div>

        <ConfirmDialog :open="!!deleteTarget" danger :title="t('app.admin.delete_record_title')"
            :body="deleteTarget ? `${rowLabel(deleteTarget)}. ${t('app.admin.delete_record_body')}` : ''"
            :confirm-label="t('app.common.delete')" :cancel-label="t('app.common.cancel')"
            :loading="busy" @confirm="confirmDelete" @cancel="deleteTarget = null" />
        <ConfirmDialog :open="!!defaultTarget" :title="t('app.admin.set_default')"
            :body="defaultTarget ? rowLabel(defaultTarget) : ''"
            :confirm-label="t('app.common.confirm')" :cancel-label="t('app.common.cancel')"
            :loading="busy" @confirm="confirmSetDefault" @cancel="defaultTarget = null" />
    </AdminLayout>
</template>
