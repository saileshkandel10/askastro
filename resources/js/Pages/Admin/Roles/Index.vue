<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye, Pencil, Plus, Trash2 } from 'lucide-vue-next';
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
    roles: { type: Object, required: true },
    filters: { type: Object, required: true },
    can: { type: Object, required: true },
});
const { t } = useI18n();
const search = ref(props.filters.search || '');
const deleteTarget = ref(null);
const deleting = ref(false);
const columns = computed(() => [
    { key: 'name', label: t('app.admin.field_name') },
    { key: 'slug', label: t('app.admin.slug') },
    { key: 'type', label: t('app.profile.type') },
    { key: 'users_count', label: t('app.admin.users_count'), align: 'right' },
    { key: 'permissions_count', label: t('app.admin.permissions_count'), align: 'right' },
    { key: 'actions', label: t('app.common.actions'), align: 'right' },
]);
function applySearch() {
    router.get('/admin/roles', search.value ? { search: search.value } : {}, { preserveState: true, preserveScroll: true });
}
function confirmDelete() {
    deleting.value = true;
    router.delete(`/admin/roles/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => { deleting.value = false; deleteTarget.value = null; },
    });
}
</script>

<template>
    <AdminLayout active="roles">
        <Head :title="t('app.admin.total_roles')" />
        <PageHeader :title="t('app.admin.total_roles')" :subtitle="t('app.admin.roles_subtitle')">
            <template v-if="can.create" #actions>
                <AppButton href="/admin/roles/create"><Plus class="h-4 w-4" aria-hidden="true" />{{ t('app.admin.create_role') }}</AppButton>
            </template>
        </PageHeader>

        <form class="mt-6 flex flex-col gap-2 sm:flex-row" role="search" @submit.prevent="applySearch">
            <FormField id="search" :label="t('app.common.search')" class="flex-1">
                <input id="search" v-model="search" type="search" :placeholder="t('app.admin.search_roles_placeholder')" :class="inputClass" />
            </FormField>
            <div class="flex items-end"><AppButton type="submit" variant="secondary">{{ t('app.common.search') }}</AppButton></div>
        </form>

        <div class="mt-6">
            <DataTable :columns="columns" :rows="roles.data" :empty-text="t('app.admin.no_results')" :caption="t('app.admin.total_roles')">
                <template #cell-name="{ row }">
                    <Link :href="`/admin/roles/${row.id}`" class="font-semibold text-royal-800 hover:underline">
                        {{ t(`app.roles.${row.slug}`, row.name) }}
                    </Link>
                </template>
                <template #cell-type="{ row }">
                    <AppBadge :tone="row.is_system ? 'gold' : 'neutral'">
                        {{ row.is_system ? t('app.admin.system_role') : t('app.admin.custom_role') }}
                    </AppBadge>
                </template>
                <template #cell-actions="{ row }">
                    <span class="inline-flex gap-1">
                        <AppButton :href="`/admin/roles/${row.id}`" variant="ghost" size="sm" :aria-label="t('app.common.view')"><Eye class="h-4 w-4" aria-hidden="true" /></AppButton>
                        <AppButton v-if="can.update" :href="`/admin/roles/${row.id}/edit`" variant="ghost" size="sm" :aria-label="t('app.common.edit')"><Pencil class="h-4 w-4" aria-hidden="true" /></AppButton>
                        <AppButton v-if="can.delete && !row.is_system" variant="ghost" size="sm" :aria-label="t('app.common.delete')" @click="deleteTarget = row">
                            <Trash2 class="h-4 w-4 text-danger-700" aria-hidden="true" />
                        </AppButton>
                    </span>
                </template>
            </DataTable>
            <PaginationBar :paginator="roles" />
        </div>

        <ConfirmDialog :open="!!deleteTarget" danger :title="t('app.admin.delete_role_title')"
            :body="deleteTarget ? `${deleteTarget.name}. ${t('app.admin.delete_role_body')}` : ''"
            :confirm-label="t('app.common.delete')" :cancel-label="t('app.common.cancel')"
            :loading="deleting" @confirm="confirmDelete" @cancel="deleteTarget = null" />
    </AdminLayout>
</template>
