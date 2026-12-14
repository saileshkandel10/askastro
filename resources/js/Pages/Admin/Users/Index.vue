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
import StatusBadge from '@/Components/StatusBadge.vue';
import { formatDate, inputClass } from '@/composables/forms';

const props = defineProps({
    users: { type: Object, required: true },
    filters: { type: Object, required: true },
    roles: { type: Array, default: () => [] },
    statuses: { type: Array, default: () => [] },
    can: { type: Object, required: true },
});
const { t, locale } = useI18n();
const form = ref({ ...props.filters });
const deleteTarget = ref(null);
const deleting = ref(false);

const columns = computed(() => [
    { key: 'name', label: t('auth.fields.name') },
    { key: 'email', label: t('app.dashboard.email') },
    { key: 'phone', label: t('app.profile.phone') },
    { key: 'roles', label: t('app.dashboard.your_roles') },
    { key: 'status', label: t('app.common.status') },
    { key: 'created_at', label: t('app.dashboard.member_since') },
    { key: 'actions', label: t('app.common.actions'), align: 'right' },
]);
const rows = computed(() => props.users.data.map((u) => ({ ...u, created: formatDate(u.created_at, locale.value) })));

function applyFilters() {
    router.get('/admin/users', Object.fromEntries(Object.entries(form.value).filter(([, v]) => v !== '')),
        { preserveState: true, preserveScroll: true });
}
function clearFilters() {
    form.value = { search: '', role: '', status: '', sort: 'created_at', direction: 'desc' };
    router.get('/admin/users', {}, { preserveState: true, preserveScroll: true });
}
function confirmDelete() {
    deleting.value = true;
    router.delete(`/admin/users/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => { deleting.value = false; deleteTarget.value = null; },
    });
}
</script>

<template>
    <AdminLayout active="users">
        <Head :title="t('app.admin.users')" />
        <PageHeader :title="t('app.admin.users')" :subtitle="t('app.admin.users_subtitle')">
            <template v-if="can.create" #actions>
                <AppButton href="/admin/users/create"><Plus class="h-4 w-4" aria-hidden="true" />{{ t('app.admin.create_user') }}</AppButton>
            </template>
        </PageHeader>

        <form class="mt-6 grid gap-3 rounded-card bg-white p-4 shadow-card ring-1 ring-navy-100 sm:grid-cols-2 xl:grid-cols-6" @submit.prevent="applyFilters">
            <FormField id="search" :label="t('app.common.search')" class="xl:col-span-2">
                <input id="search" v-model="form.search" type="search" :placeholder="t('app.admin.search_users_placeholder')" :class="inputClass" />
            </FormField>
            <FormField id="role" :label="t('app.admin.filter_role')">
                <select id="role" v-model="form.role" :class="inputClass">
                    <option value="">{{ t('app.common.all') }}</option>
                    <option v-for="role in roles" :key="role.slug" :value="role.slug">{{ t(`app.roles.${role.slug}`, role.name) }}</option>
                </select>
            </FormField>
            <FormField id="status" :label="t('app.admin.filter_status')">
                <select id="status" v-model="form.status" :class="inputClass">
                    <option value="">{{ t('app.common.all') }}</option>
                    <option v-for="status in statuses" :key="status" :value="status">{{ t(`app.admin.status_${status}`) }}</option>
                </select>
            </FormField>
            <FormField id="sort" :label="t('app.admin.sort_by')">
                <select id="sort" v-model="form.sort" :class="inputClass">
                    <option value="created_at">{{ t('app.admin.sort_created') }}</option>
                    <option value="name">{{ t('app.admin.sort_name') }}</option>
                    <option value="email">{{ t('app.admin.sort_email') }}</option>
                    <option value="last_login_at">{{ t('app.admin.sort_last_login') }}</option>
                </select>
            </FormField>
            <div class="flex items-end gap-2">
                <AppButton type="submit" variant="secondary">{{ t('app.common.filter') }}</AppButton>
                <AppButton variant="ghost" @click="clearFilters">{{ t('app.common.clear_filters') }}</AppButton>
            </div>
        </form>

        <div class="mt-6">
            <DataTable :columns="columns" :rows="rows" :empty-text="t('app.admin.no_results')" :caption="t('app.admin.users')">
                <template #cell-name="{ row }">
                    <Link :href="`/admin/users/${row.id}`" class="font-semibold text-royal-800 hover:underline">{{ row.name }}</Link>
                </template>
                <template #cell-roles="{ row }">
                    <span class="flex flex-wrap gap-1.5">
                        <AppBadge v-for="role in row.roles" :key="role" tone="royal">{{ t(`app.roles.${role}`, role) }}</AppBadge>
                    </span>
                </template>
                <template #cell-status="{ row }"><StatusBadge :status="row.status" /></template>
                <template #cell-created_at="{ row }">{{ row.created }}</template>
                <template #cell-actions="{ row }">
                    <span class="inline-flex gap-1">
                        <AppButton :href="`/admin/users/${row.id}`" variant="ghost" size="sm" :aria-label="t('app.common.view')">
                            <Eye class="h-4 w-4" aria-hidden="true" />
                        </AppButton>
                        <AppButton v-if="can.update" :href="`/admin/users/${row.id}/edit`" variant="ghost" size="sm" :aria-label="t('app.common.edit')">
                            <Pencil class="h-4 w-4" aria-hidden="true" />
                        </AppButton>
                        <AppButton v-if="can.delete" variant="ghost" size="sm" :aria-label="t('app.common.delete')" @click="deleteTarget = row">
                            <Trash2 class="h-4 w-4 text-danger-700" aria-hidden="true" />
                        </AppButton>
                    </span>
                </template>
            </DataTable>
            <PaginationBar :paginator="users" />
        </div>

        <ConfirmDialog :open="!!deleteTarget" danger
            :title="t('app.admin.delete_user_title')"
            :body="deleteTarget ? `${deleteTarget.name} (${deleteTarget.email}). ${t('app.admin.delete_user_body')}` : ''"
            :confirm-label="t('app.common.delete')" :cancel-label="t('app.common.cancel')"
            :loading="deleting" @confirm="confirmDelete" @cancel="deleteTarget = null" />
    </AdminLayout>
</template>
