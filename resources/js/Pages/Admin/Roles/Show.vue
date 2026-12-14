<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Pencil, Trash2 } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatusBadge from '@/Components/StatusBadge.vue';

const props = defineProps({
    role: { type: Object, required: true },
    users: { type: Array, default: () => [] },
    can: { type: Object, required: true },
    canViewUsers: { type: Boolean, default: false },
});
const { t } = useI18n();
const deleteOpen = ref(false);
const deleting = ref(false);
const grouped = computed(() => {
    const groups = {};
    for (const p of props.role.permissions) (groups[p.group] ??= []).push(p);
    return Object.entries(groups).map(([group, permissions]) => ({ group, permissions }));
});
function confirmDelete() {
    deleting.value = true;
    router.delete(`/admin/roles/${props.role.id}`, {
        onFinish: () => { deleting.value = false; deleteOpen.value = false; },
    });
}
</script>

<template>
    <AdminLayout active="roles">
        <Head :title="t(`app.roles.${role.slug}`, role.name)" />
        <PageHeader :title="t(`app.roles.${role.slug}`, role.name)" :subtitle="role.description || t('app.admin.role_details')">
            <template #actions>
                <AppButton href="/admin/roles" variant="outline">{{ t('app.common.back') }}</AppButton>
                <AppButton v-if="can.update" :href="`/admin/roles/${role.id}/edit`" variant="secondary">
                    <Pencil class="h-4 w-4" aria-hidden="true" />{{ t('app.common.edit') }}
                </AppButton>
                <AppButton v-if="can.delete && !role.is_system" variant="danger" @click="deleteOpen = true">
                    <Trash2 class="h-4 w-4" aria-hidden="true" />{{ t('app.common.delete') }}
                </AppButton>
            </template>
        </PageHeader>

        <div class="mt-6 flex flex-wrap gap-2">
            <AppBadge tone="royal">{{ role.slug }}</AppBadge>
            <AppBadge :tone="role.is_system ? 'gold' : 'neutral'">
                {{ role.is_system ? t('app.admin.system_role') : t('app.admin.custom_role') }}
            </AppBadge>
            <AppBadge tone="neutral">{{ t('app.admin.users_count') }}: {{ role.users_count }}</AppBadge>
            <AppBadge tone="neutral">{{ t('app.admin.permissions_count') }}: {{ role.permissions_count }}</AppBadge>
        </div>

        <AppCard class="mt-6">
            <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.admin.permissions') }}</h2>
            <div v-if="grouped.length" class="mt-4 grid gap-4 lg:grid-cols-2">
                <div v-for="group in grouped" :key="group.group">
                    <h3 class="font-semibold capitalize text-navy-800">{{ group.group }}</h3>
                    <ul class="mt-1.5 space-y-1 text-sm text-navy-700">
                        <li v-for="permission in group.permissions" :key="permission.slug">
                            {{ permission.name }} <span class="text-xs text-navy-400">({{ permission.slug }})</span>
                        </li>
                    </ul>
                </div>
            </div>
            <p v-else class="mt-3 text-sm text-navy-500">{{ t('app.admin.no_results') }}</p>
        </AppCard>

        <section class="mt-8">
            <h2 class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.admin.users_in_role') }}</h2>
            <DataTable :columns="[
                    { key: 'name', label: t('auth.fields.name') },
                    { key: 'email', label: t('app.dashboard.email') },
                    { key: 'status', label: t('app.common.status') },
                ]" :rows="users" :empty-text="t('app.admin.no_results')">
                <template #cell-name="{ row }">
                    <Link v-if="canViewUsers" :href="`/admin/users/${row.id}`" class="font-semibold text-royal-800 hover:underline">{{ row.name }}</Link>
                    <span v-else>{{ row.name }}</span>
                </template>
                <template #cell-status="{ row }"><StatusBadge :status="row.status" /></template>
            </DataTable>
        </section>

        <ConfirmDialog :open="deleteOpen" danger :title="t('app.admin.delete_role_title')"
            :body="`${role.name}. ${t('app.admin.delete_role_body')}`"
            :confirm-label="t('app.common.delete')" :cancel-label="t('app.common.cancel')"
            :loading="deleting" @confirm="confirmDelete" @cancel="deleteOpen = false" />
    </AdminLayout>
</template>
