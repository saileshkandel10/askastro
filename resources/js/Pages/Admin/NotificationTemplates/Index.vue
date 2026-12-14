<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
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
    templates: { type: Object, required: true },
    filters: { type: Object, required: true },
    locales: { type: Object, default: () => ({}) },
    channels: { type: Array, default: () => [] },
    can: { type: Object, required: true },
});
const { t, locale } = useI18n();
const form = ref({ search: props.filters.search || '', locale: props.filters.locale || '', channel: props.filters.channel || '' });
const deleteTarget = ref(null);
const busy = ref(false);
const columns = computed(() => [
    { key: 'key', label: t('app.admin.template_key') },
    { key: 'locale', label: t('app.admin.filter_locale') },
    { key: 'channel', label: t('app.admin.channel') },
    { key: 'subject', label: t('app.admin.subject') },
    { key: 'updated', label: t('app.admin.when') },
    { key: 'actions', label: t('app.common.actions'), align: 'right' },
]);
const rows = computed(() => props.templates.data.map((tpl) => ({
    ...tpl, updated: formatDateTime(tpl.updated_at, locale.value),
})));
function applyFilters() {
    router.get('/admin/notification-templates', Object.fromEntries(Object.entries(form.value).filter(([, v]) => v !== '')),
        { preserveState: true, preserveScroll: true });
}
function confirmDelete() {
    busy.value = true;
    router.delete(`/admin/notification-templates/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => { busy.value = false; deleteTarget.value = null; },
    });
}
</script>

<template>
    <AdminLayout active="notification-templates">
        <Head :title="t('app.admin.notification_templates')" />
        <PageHeader :title="t('app.admin.notification_templates')" :subtitle="t('app.admin.templates_subtitle')">
            <template v-if="can.create" #actions>
                <AppButton href="/admin/notification-templates/create">
                    <Plus class="h-4 w-4" aria-hidden="true" />{{ t('app.admin.create_template') }}
                </AppButton>
            </template>
        </PageHeader>

        <form class="mt-6 grid gap-3 rounded-card bg-white p-4 shadow-card ring-1 ring-navy-100 sm:grid-cols-2 xl:grid-cols-4" @submit.prevent="applyFilters">
            <FormField id="search" :label="t('app.common.search')">
                <input id="search" v-model="form.search" type="search" :placeholder="t('app.admin.search_templates_placeholder')" :class="inputClass" />
            </FormField>
            <FormField id="locale" :label="t('app.admin.filter_locale')">
                <select id="locale" v-model="form.locale" :class="inputClass">
                    <option value="">{{ t('app.common.all') }}</option>
                    <option v-for="(name, code) in locales" :key="code" :value="code">{{ name }}</option>
                </select>
            </FormField>
            <FormField id="channel" :label="t('app.admin.filter_channel')">
                <select id="channel" v-model="form.channel" :class="inputClass">
                    <option value="">{{ t('app.common.all') }}</option>
                    <option v-for="channel in channels" :key="channel" :value="channel">{{ t(`app.admin.channel_${channel}`) }}</option>
                </select>
            </FormField>
            <div class="flex items-end"><AppButton type="submit" variant="secondary">{{ t('app.common.filter') }}</AppButton></div>
        </form>

        <div class="mt-6">
            <DataTable :columns="columns" :rows="rows" :empty-text="t('app.admin.no_results')" :caption="t('app.admin.notification_templates')">
                <template #cell-key="{ row }">
                    <Link v-if="can.update" :href="`/admin/notification-templates/${row.id}/edit`" class="font-semibold text-royal-800 hover:underline">{{ row.key }}</Link>
                    <span v-else class="font-semibold">{{ row.key }}</span>
                </template>
                <template #cell-locale="{ row }">{{ locales[row.locale] || row.locale }}</template>
                <template #cell-channel="{ row }"><AppBadge tone="royal">{{ t(`app.admin.channel_${row.channel}`) }}</AppBadge></template>
                <template #cell-actions="{ row }">
                    <span class="inline-flex gap-1">
                        <AppButton v-if="can.update" :href="`/admin/notification-templates/${row.id}/edit`" variant="ghost" size="sm" :aria-label="t('app.common.edit')">
                            <Pencil class="h-4 w-4" aria-hidden="true" />
                        </AppButton>
                        <AppButton v-if="can.delete" variant="ghost" size="sm" :aria-label="t('app.common.delete')" @click="deleteTarget = row">
                            <Trash2 class="h-4 w-4 text-danger-700" aria-hidden="true" />
                        </AppButton>
                    </span>
                </template>
            </DataTable>
            <PaginationBar :paginator="templates" />
        </div>

        <ConfirmDialog :open="!!deleteTarget" danger :title="t('app.admin.delete_template_title')"
            :body="deleteTarget ? `${deleteTarget.key} (${deleteTarget.locale}/${deleteTarget.channel}). ${t('app.admin.delete_template_body')}` : ''"
            :confirm-label="t('app.common.delete')" :cancel-label="t('app.common.cancel')"
            :loading="busy" @confirm="confirmDelete" @cancel="deleteTarget = null" />
    </AdminLayout>
</template>
