<script setup>
import { ref } from 'vue';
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
import { formatDateTime } from '@/composables/forms';

const props = defineProps({
    user: { type: Object, required: true },
    devices: { type: Array, default: () => [] },
    consents: { type: Array, default: () => [] },
    audit: { type: Array, default: () => [] },
    can: { type: Object, required: true },
    isSelf: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const deleteOpen = ref(false);
const deleting = ref(false);

function confirmDelete() {
    deleting.value = true;
    router.delete(`/admin/users/${props.user.id}`, {
        onFinish: () => { deleting.value = false; deleteOpen.value = false; },
    });
}
const dt = (iso) => (iso ? formatDateTime(iso, locale.value) : t('app.admin.never'));
</script>

<template>
    <AdminLayout active="users">
        <Head :title="user.name" />
        <PageHeader :title="user.name" :subtitle="t('app.admin.user_details')">
            <template #actions>
                <AppButton href="/admin/users" variant="outline">{{ t('app.common.back') }}</AppButton>
                <AppButton v-if="can.update" :href="`/admin/users/${user.id}/edit`" variant="secondary">
                    <Pencil class="h-4 w-4" aria-hidden="true" />{{ t('app.common.edit') }}
                </AppButton>
                <AppButton v-if="can.delete && !isSelf" variant="danger" @click="deleteOpen = true">
                    <Trash2 class="h-4 w-4" aria-hidden="true" />{{ t('app.common.delete') }}
                </AppButton>
            </template>
        </PageHeader>

        <div class="mt-8 grid gap-6 xl:grid-cols-2">
            <AppCard>
                <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.profile.account_details') }}</h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="font-semibold text-navy-500">{{ t('app.dashboard.email') }}</dt><dd>{{ user.email }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="font-semibold text-navy-500">{{ t('app.profile.phone') }}</dt><dd>{{ user.phone || t('app.common.none') }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="font-semibold text-navy-500">{{ t('app.common.status') }}</dt><dd><StatusBadge :status="user.status" /></dd></div>
                    <div class="flex justify-between gap-4">
                        <dt class="font-semibold text-navy-500">{{ t('app.dashboard.your_roles') }}</dt>
                        <dd class="flex flex-wrap justify-end gap-1.5">
                            <AppBadge v-for="role in user.roles" :key="role" tone="royal">{{ t(`app.roles.${role}`, role) }}</AppBadge>
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4"><dt class="font-semibold text-navy-500">{{ t('app.profile.locale') }}</dt><dd>{{ user.locale }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="font-semibold text-navy-500">{{ t('app.admin.email_verified') }}</dt>
                        <dd>{{ user.email_verified_at ? dt(user.email_verified_at) : t('app.admin.not_verified') }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="font-semibold text-navy-500">{{ t('app.admin.phone_verified') }}</dt>
                        <dd>{{ user.phone_verified_at ? dt(user.phone_verified_at) : t('app.admin.not_verified') }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="font-semibold text-navy-500">{{ t('app.admin.last_login') }}</dt><dd>{{ dt(user.last_login_at) }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="font-semibold text-navy-500">{{ t('app.dashboard.member_since') }}</dt><dd>{{ dt(user.created_at) }}</dd></div>
                </dl>

                <template v-if="user.profile">
                    <h3 class="mt-6 font-display text-lg font-semibold text-navy-900">{{ t('app.profile.personal_details') }}</h3>
                    <dl class="mt-3 space-y-3 text-sm">
                        <div v-if="user.profile.display_name" class="flex justify-between gap-4">
                            <dt class="font-semibold text-navy-500">{{ t('app.profile.display_name') }}</dt><dd>{{ user.profile.display_name }}</dd>
                        </div>
                        <div v-if="user.country" class="flex justify-between gap-4">
                            <dt class="font-semibold text-navy-500">{{ t('app.profile.country') }}</dt><dd>{{ user.country }}</dd>
                        </div>
                        <div v-if="user.profile.timezone" class="flex justify-between gap-4">
                            <dt class="font-semibold text-navy-500">{{ t('app.profile.timezone') }}</dt><dd>{{ user.profile.timezone }}</dd>
                        </div>
                        <div v-if="user.profile.bio"><dt class="font-semibold text-navy-500">{{ t('app.profile.bio') }}</dt>
                            <dd class="mt-1 whitespace-pre-line">{{ user.profile.bio }}</dd></div>
                    </dl>
                </template>
            </AppCard>

            <div class="space-y-6">
                <AppCard>
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('auth.devices.title') }}</h2>
                    <ul v-if="devices.length" class="mt-3 divide-y divide-navy-100 text-sm">
                        <li v-for="device in devices" :key="device.id" class="flex justify-between gap-3 py-2.5">
                            <span>{{ device.device_name || t('auth.devices.unknown_device') }}
                                <span class="text-navy-500">· {{ device.ip_address }}</span></span>
                            <span class="text-navy-500">{{ dt(device.last_seen_at) }}</span>
                        </li>
                    </ul>
                    <p v-else class="mt-3 text-sm text-navy-500">{{ t('auth.devices.empty') }}</p>
                </AppCard>

                <AppCard>
                    <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.profile.consents') }}</h2>
                    <ul class="mt-3 divide-y divide-navy-100 text-sm">
                        <li v-for="consent in consents" :key="consent.consent_type" class="flex justify-between gap-3 py-2.5">
                            <span>{{ t(`app.profile.${consent.consent_type}`) }}</span>
                            <AppBadge :tone="consent.granted ? 'success' : 'neutral'">
                                {{ consent.granted ? t('app.profile.consent_granted') : t('app.profile.consent_revoked') }}
                            </AppBadge>
                        </li>
                    </ul>
                </AppCard>
            </div>
        </div>

        <section v-if="can.audit" class="mt-8">
            <h2 class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.admin.recent_activity') }}</h2>
            <DataTable :columns="[
                    { key: 'action', label: t('app.admin.action') },
                    { key: 'actor', label: t('app.admin.actor') },
                    { key: 'when', label: t('app.admin.when'), align: 'right' },
                ]"
                :rows="audit.map((a) => ({ ...a, actor: a.actor || t('app.admin.system'), when: dt(a.created_at) }))"
                :empty-text="t('app.admin.no_activity')">
                <template #cell-action="{ row }">
                    <Link :href="`/admin/audit-logs/${row.id}`" class="font-semibold text-royal-800 hover:underline">{{ row.action }}</Link>
                </template>
            </DataTable>
        </section>

        <ConfirmDialog :open="deleteOpen" danger :title="t('app.admin.delete_user_title')"
            :body="`${user.name} (${user.email}). ${t('app.admin.delete_user_body')}`"
            :confirm-label="t('app.common.delete')" :cancel-label="t('app.common.cancel')"
            :loading="deleting" @confirm="confirmDelete" @cancel="deleteOpen = false" />
    </AdminLayout>
</template>
