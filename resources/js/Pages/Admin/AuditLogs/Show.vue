<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatDateTime } from '@/composables/forms';

const props = defineProps({ log: { type: Object, required: true } });
const { t, locale } = useI18n();
const changesJson = computed(() => (props.log.changes ? JSON.stringify(props.log.changes, null, 2) : null));
const contextJson = computed(() => (props.log.context ? JSON.stringify(props.log.context, null, 2) : null));
</script>

<template>
    <AdminLayout active="audit-logs">
        <Head :title="t('app.admin.audit_detail')" />
        <PageHeader :title="log.action" :subtitle="t('app.admin.audit_detail')">
            <template #actions><AppButton href="/admin/audit-logs" variant="outline">{{ t('app.common.back') }}</AppButton></template>
        </PageHeader>

        <AppCard class="mt-8">
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div><dt class="font-semibold text-navy-500">{{ t('app.admin.actor') }}</dt>
                    <dd class="mt-0.5">{{ log.actor || t('app.admin.system') }}<span v-if="log.actor_email" class="text-navy-500"> ({{ log.actor_email }})</span></dd></div>
                <div><dt class="font-semibold text-navy-500">{{ t('app.admin.when') }}</dt>
                    <dd class="mt-0.5">{{ formatDateTime(log.created_at, locale) }}</dd></div>
                <div><dt class="font-semibold text-navy-500">{{ t('app.admin.subject') }}</dt>
                    <dd class="mt-0.5">{{ log.subject_type ? `${log.subject_type} #${log.subject_id}` : t('app.common.none') }}</dd></div>
                <div><dt class="font-semibold text-navy-500">{{ t('app.admin.ip_address') }}</dt>
                    <dd class="mt-0.5">{{ log.ip_address || t('app.common.none') }}</dd></div>
                <div class="sm:col-span-2"><dt class="font-semibold text-navy-500">{{ t('app.admin.user_agent') }}</dt>
                    <dd class="mt-0.5 break-all">{{ log.user_agent || t('app.common.none') }}</dd></div>
            </dl>

            <h2 class="mt-8 font-display text-xl font-semibold text-navy-900">{{ t('app.admin.changes') }}</h2>
            <pre v-if="changesJson" class="mt-3 overflow-x-auto rounded-card bg-navy-950 p-4 text-xs leading-relaxed text-ivory-100">{{ changesJson }}</pre>
            <p v-else class="mt-3 text-sm text-navy-500">{{ t('app.admin.no_changes') }}</p>

            <template v-if="contextJson">
                <h2 class="mt-8 font-display text-xl font-semibold text-navy-900">{{ t('app.admin.context') }}</h2>
                <pre class="mt-3 overflow-x-auto rounded-card bg-navy-950 p-4 text-xs leading-relaxed text-ivory-100">{{ contextJson }}</pre>
            </template>
        </AppCard>
    </AdminLayout>
</template>
