<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    flags: { type: Object, required: true },
    filters: { type: Object, required: true },
    can: { type: Object, required: true },
});
const { t, locale } = useI18n();
const form = ref({ search: props.filters.search || '', state: props.filters.state || '' });
const toggleTarget = ref(null);
const deleteTarget = ref(null);
const busy = ref(false);
const columns = computed(() => [
    { key: 'name', label: t('app.admin.field_name') },
    { key: 'key', label: t('app.admin.flag_key') },
    { key: 'description', label: t('app.admin.description') },
    { key: 'rollout', label: t('app.admin.rollout'), align: 'right' },
    { key: 'is_enabled', label: t('app.admin.state') },
    { key: 'updated', label: t('app.admin.when') },
    { key: 'actions', label: t('app.common.actions'), align: 'right' },
]);
const rows = computed(() => props.flags.data.map((f) => ({
    ...f,
    rollout: f.rollout_percentage === null ? '100%' : `${f.rollout_percentage}%`,
    updated: formatDateTime(f.updated_at, locale.value),
})));
function applyFilters() {
    router.get('/admin/feature-flags', Object.fromEntries(Object.entries(form.value).filter(([, v]) => v !== '')),
        { preserveState: true, preserveScroll: true });
}
function confirmToggle() {
    busy.value = true;
    router.post(`/admin/feature-flags/${toggleTarget.value.id}/toggle`, {}, {
        preserveScroll: true,
        onFinish: () => { busy.value = false; toggleTarget.value = null; },
    });
}
function confirmDelete() {
    busy.value = true;
    router.delete(`/admin/feature-flags/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => { busy.value = false; deleteTarget.value = null; },
    });
}
</script>

<template>
    <AdminLayout active="feature-flags">
        <Head :title="t('app.admin.feature_flags')" />
        <PageHeader :title="t('app.admin.feature_flags')" :subtitle="t('app.admin.feature_flags_subtitle')">
            <template v-if="can.create" #actions>
                <AppButton href="/admin/feature-flags/create"><Plus class="h-4 w-4" aria-hidden="true" />{{ t('app.admin.create_flag') }}</AppButton>
            </template>
        </PageHeader>

        <form class="mt-6 grid gap-3 rounded-card bg-white p-4 shadow-card ring-1 ring-navy-100 sm:grid-cols-3" @submit.prevent="applyFilters">
            <FormField id="search" :label="t('app.common.search')">
                <input id="search" v-model="form.search" type="search" :placeholder="t('app.admin.search_flags_placeholder')" :class="inputClass" />
            </FormField>
            <FormField id="state" :label="t('app.admin.filter_state')">
                <select id="state" v-model="form.state" :class="inputClass">
                    <option value="">{{ t('app.common.all') }}</option>
                    <option value="enabled">{{ t('app.common.enabled') }}</option>
                    <option value="disabled">{{ t('app.common.disabled') }}</option>
                </select>
            </FormField>
            <div class="flex items-end"><AppButton type="submit" variant="secondary">{{ t('app.common.filter') }}</AppButton></div>
        </form>

        <div class="mt-6">
            <DataTable :columns="columns" :rows="rows" :empty-text="t('app.admin.no_results')" :caption="t('app.admin.feature_flags')">
                <template #cell-name="{ row }">
                    <span class="font-semibold text-navy-900">{{ row.name }}</span>
                    <AppBadge v-if="row.is_system" tone="gold" class="ml-2">{{ t('app.common.system') }}</AppBadge>
                </template>
                <template #cell-is_enabled="{ row }">
                    <button v-if="can.update" type="button" role="switch" :aria-checked="row.is_enabled"
                        :aria-label="`${row.name}: ${row.is_enabled ? t('app.common.enabled') : t('app.common.disabled')}`"
                        class="inline-flex min-h-9 items-center gap-2 rounded-full px-1 py-1 focus-visible:outline-2 focus-visible:outline-gold-500"
                        @click="toggleTarget = row">
                        <span :class="['relative h-6 w-11 rounded-full transition', row.is_enabled ? 'bg-success-600' : 'bg-navy-200']">
                            <span :class="['absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-all', row.is_enabled ? 'left-[1.375rem]' : 'left-0.5']" />
                        </span>
                        <span class="text-sm font-medium">{{ row.is_enabled ? t('app.common.enabled') : t('app.common.disabled') }}</span>
                    </button>
                    <AppBadge v-else :tone="row.is_enabled ? 'success' : 'neutral'">
                        {{ row.is_enabled ? t('app.common.enabled') : t('app.common.disabled') }}
                    </AppBadge>
                </template>
                <template #cell-actions="{ row }">
                    <span class="inline-flex gap-1">
                        <AppButton v-if="can.update" :href="`/admin/feature-flags/${row.id}/edit`" variant="ghost" size="sm" :aria-label="t('app.common.edit')">
                            <Pencil class="h-4 w-4" aria-hidden="true" />
                        </AppButton>
                        <AppButton v-if="can.delete && !row.is_system" variant="ghost" size="sm" :aria-label="t('app.common.delete')" @click="deleteTarget = row">
                            <Trash2 class="h-4 w-4 text-danger-700" aria-hidden="true" />
                        </AppButton>
                    </span>
                </template>
            </DataTable>
            <PaginationBar :paginator="flags" />
        </div>

        <ConfirmDialog :open="!!toggleTarget"
            :title="toggleTarget?.is_enabled ? t('app.admin.toggle_disable_title') : t('app.admin.toggle_enable_title')"
            :body="toggleTarget ? `${toggleTarget.name}. ${toggleTarget.is_enabled ? t('app.admin.toggle_disable_body') : t('app.admin.toggle_enable_body')}` : ''"
            :confirm-label="t('app.common.confirm')" :cancel-label="t('app.common.cancel')"
            :loading="busy" @confirm="confirmToggle" @cancel="toggleTarget = null" />
        <ConfirmDialog :open="!!deleteTarget" danger :title="t('app.admin.delete_flag_title')"
            :body="deleteTarget ? `${deleteTarget.name}. ${t('app.admin.delete_flag_body')}` : ''"
            :confirm-label="t('app.common.delete')" :cancel-label="t('app.common.cancel')"
            :loading="busy" @confirm="confirmDelete" @cancel="deleteTarget = null" />
    </AdminLayout>
</template>
