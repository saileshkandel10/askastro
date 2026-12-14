<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Pencil } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    permissions: { type: Object, required: true },
    filters: { type: Object, required: true },
    canUpdate: { type: Boolean, default: false },
});
const { t } = useI18n();
const search = ref(props.filters.search || '');
const columns = computed(() => [
    { key: 'name', label: t('app.admin.field_name') },
    { key: 'slug', label: t('app.admin.slug') },
    { key: 'group', label: t('app.admin.group') },
    { key: 'description', label: t('app.admin.description') },
    { key: 'roles', label: t('app.admin.roles_with_permission') },
    ...(props.canUpdate ? [{ key: 'actions', label: t('app.common.actions'), align: 'right' }] : []),
]);
function applySearch() {
    router.get('/admin/permissions', search.value ? { search: search.value } : {},
        { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <AdminLayout active="permissions">
        <Head :title="t('app.admin.permissions')" />
        <PageHeader :title="t('app.admin.permissions')" :subtitle="t('app.admin.permissions_subtitle')" />

        <form class="mt-6 flex flex-col gap-2 sm:flex-row" role="search" @submit.prevent="applySearch">
            <FormField id="search" :label="t('app.common.search')" class="flex-1">
                <input id="search" v-model="search" type="search" :placeholder="t('app.admin.search_permissions_placeholder')" :class="inputClass" />
            </FormField>
            <div class="flex items-end"><AppButton type="submit" variant="secondary">{{ t('app.common.search') }}</AppButton></div>
        </form>

        <div class="mt-6">
            <DataTable :columns="columns" :rows="permissions.data" :empty-text="t('app.admin.no_results')" :caption="t('app.admin.permissions')">
                <template #cell-group="{ row }"><span class="capitalize">{{ row.group }}</span></template>
                <template #cell-roles="{ row }">
                    <span class="flex flex-wrap gap-1.5">
                        <AppBadge v-for="role in row.roles" :key="role.slug" tone="royal">
                            {{ t(`app.roles.${role.slug}`, role.name) }}
                        </AppBadge>
                        <span v-if="!row.roles.length" class="text-navy-400">{{ t('app.common.none') }}</span>
                    </span>
                </template>
                <template #cell-actions="{ row }">
                    <AppButton :href="`/admin/permissions/${row.id}/edit`" variant="ghost" size="sm" :aria-label="t('app.common.edit')">
                        <Pencil class="h-4 w-4" aria-hidden="true" />
                    </AppButton>
                </template>
            </DataTable>
            <PaginationBar :paginator="permissions" />
        </div>
    </AdminLayout>
</template>
