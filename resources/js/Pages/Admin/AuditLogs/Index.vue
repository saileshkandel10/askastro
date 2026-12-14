<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import { formatDateTime, inputClass } from '@/composables/forms';

const props = defineProps({
    logs: { type: Object, required: true },
    filters: { type: Object, required: true },
    actions: { type: Array, default: () => [] },
    subjectTypes: { type: Array, default: () => [] },
    actors: { type: Array, default: () => [] },
});
const { t, locale } = useI18n();
const form = ref({ ...props.filters });
const columns = computed(() => [
    { key: 'action', label: t('app.admin.action') },
    { key: 'actor', label: t('app.admin.actor') },
    { key: 'subject', label: t('app.admin.subject') },
    { key: 'when', label: t('app.admin.when') },
    { key: 'actions', label: t('app.common.actions'), align: 'right' },
]);
const rows = computed(() => props.logs.data.map((log) => ({
    ...log,
    actor: log.actor || t('app.admin.system'),
    subject: log.subject_type ? `${log.subject_type} #${log.subject_id}` : t('app.common.none'),
    when: formatDateTime(log.created_at, locale.value),
})));
function applyFilters() {
    router.get('/admin/audit-logs', Object.fromEntries(Object.entries(form.value).filter(([, v]) => v !== '')),
        { preserveState: true, preserveScroll: true });
}
function clearFilters() {
    form.value = { search: '', actor_id: '', action: '', subject_type: '', date_from: '', date_to: '' };
    router.get('/admin/audit-logs', {}, { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <AdminLayout active="audit-logs">
        <Head :title="t('app.admin.audit_logs')" />
        <PageHeader :title="t('app.admin.audit_logs')" :subtitle="t('app.admin.audit_logs_subtitle')" />

        <form class="mt-6 grid gap-3 rounded-card bg-white p-4 shadow-card ring-1 ring-navy-100 sm:grid-cols-2 xl:grid-cols-4" @submit.prevent="applyFilters">
            <FormField id="search" :label="t('app.common.search')">
                <input id="search" v-model="form.search" type="search" :placeholder="t('app.admin.search_action_placeholder')" :class="inputClass" />
            </FormField>
            <FormField id="actor_id" :label="t('app.admin.filter_actor')">
                <select id="actor_id" v-model="form.actor_id" :class="inputClass">
                    <option value="">{{ t('app.common.all') }}</option>
                    <option v-for="actor in actors" :key="actor.id" :value="String(actor.id)">{{ actor.name }} ({{ actor.email }})</option>
                </select>
            </FormField>
            <FormField id="action" :label="t('app.admin.filter_action')">
                <select id="action" v-model="form.action" :class="inputClass">
                    <option value="">{{ t('app.common.all') }}</option>
                    <option v-for="action in actions" :key="action" :value="action">{{ action }}</option>
                </select>
            </FormField>
            <FormField id="subject_type" :label="t('app.admin.filter_subject')">
                <select id="subject_type" v-model="form.subject_type" :class="inputClass">
                    <option value="">{{ t('app.common.all') }}</option>
                    <option v-for="type in subjectTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                </select>
            </FormField>
            <FormField id="date_from" :label="t('app.admin.date_from')">
                <input id="date_from" v-model="form.date_from" type="date" :class="inputClass" />
            </FormField>
            <FormField id="date_to" :label="t('app.admin.date_to')">
                <input id="date_to" v-model="form.date_to" type="date" :class="inputClass" />
            </FormField>
            <div class="flex items-end gap-2">
                <AppButton type="submit" variant="secondary">{{ t('app.common.filter') }}</AppButton>
                <AppButton variant="ghost" @click="clearFilters">{{ t('app.common.clear_filters') }}</AppButton>
            </div>
        </form>

        <div class="mt-6">
            <DataTable :columns="columns" :rows="rows" :empty-text="t('app.admin.no_activity')" :caption="t('app.admin.audit_logs')">
                <template #cell-action="{ row }">
                    <Link :href="`/admin/audit-logs/${row.id}`" class="font-semibold text-royal-800 hover:underline">{{ row.action }}</Link>
                </template>
                <template #cell-actions="{ row }">
                    <AppButton :href="`/admin/audit-logs/${row.id}`" variant="ghost" size="sm" :aria-label="t('app.common.view')">
                        <Eye class="h-4 w-4" aria-hidden="true" />
                    </AppButton>
                </template>
            </DataTable>
            <PaginationBar :paginator="logs" />
        </div>
    </AdminLayout>
</template>
