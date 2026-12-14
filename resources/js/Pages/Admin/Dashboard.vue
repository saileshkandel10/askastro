<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Activity, Flag, Search, Settings, ShieldCheck, Users } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { formatDateTime } from '@/composables/forms';
import { usePermissions } from '@/composables/permissions';

const props = defineProps({
    stats: { type: Object, required: true },
    usersByRole: { type: Array, default: () => [] },
    usersByStatus: { type: Array, default: () => [] },
    featureFlags: { type: Array, default: () => [] },
    recentAudit: { type: Array, default: () => [] },
    recentUsers: { type: Array, default: () => [] },
    search: { type: Object, default: () => ({ query: '', results: null }) },
});

const { t, locale } = useI18n();
const { can } = usePermissions();
const query = ref(props.search.query || '');

function submitSearch() {
    router.get('/admin', query.value ? { q: query.value } : {}, { preserveState: true, preserveScroll: true });
}

const completeness = computed(() => {
    const total = props.stats.settings_total_non_encrypted || 0;
    return total ? Math.round(((props.stats.settings_filled || 0) / total) * 100) : 0;
});

const roleRows = computed(() =>
    props.usersByRole.map((r) => ({ id: r.slug, role: t(`app.roles.${r.slug}`, r.name), users_count: r.users_count })),
);
const statusRows = computed(() =>
    props.usersByStatus.map((s) => ({ id: s.status, status: s.status, users_count: s.users_count })),
);
const auditRows = computed(() =>
    props.recentAudit.map((a) => ({
        id: a.id, action: a.action, actor: a.actor || t('app.admin.system'),
        when: formatDateTime(a.created_at, locale.value),
    })),
);
const flagRows = computed(() =>
    props.featureFlags.map((f) => ({ ...f, rollout: f.rollout_percentage === null ? '100%' : `${f.rollout_percentage}%` })),
);
const linkClass = 'font-semibold text-royal-800 hover:underline';
</script>

<template>
    <AdminLayout active="dashboard">
        <Head :title="t('app.admin.dashboard_title')" />
        <PageHeader :title="t('app.admin.dashboard_title')" :subtitle="t('app.admin.dashboard_subtitle')" />

        <form class="mt-6 flex flex-col gap-2 sm:flex-row" role="search" @submit.prevent="submitSearch">
            <label class="sr-only" for="admin-search">{{ t('app.admin.search_label') }}</label>
            <div class="relative flex-1">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-navy-400" aria-hidden="true" />
                <input id="admin-search" v-model="query" type="search" :placeholder="t('app.admin.search_placeholder')"
                    class="min-h-11 w-full rounded-control border border-navy-200 bg-white py-2.5 pl-10 pr-3.5 text-navy-900 placeholder:text-navy-300 focus:border-gold-500 focus:outline-none focus:ring-2 focus:ring-gold-500/40" />
            </div>
            <AppButton type="submit" variant="secondary">{{ t('app.admin.search') }}</AppButton>
        </form>

        <section v-if="search.results" class="mt-8 space-y-6" aria-labelledby="search-results-heading">
            <h2 id="search-results-heading" class="font-display text-2xl font-semibold text-navy-900">{{ t('app.admin.search_results') }}</h2>

            <div v-if="search.results.users">
                <h3 class="mb-2 font-semibold text-navy-800">{{ t('app.admin.users') }}</h3>
                <DataTable :columns="[
                        { key: 'name', label: t('auth.fields.name') },
                        { key: 'email', label: t('app.dashboard.email') },
                        { key: 'roles', label: t('app.dashboard.your_roles') },
                        { key: 'status', label: t('app.common.status') },
                    ]" :rows="search.results.users" :empty-text="t('app.admin.no_results')">
                    <template #cell-name="{ row }"><Link :href="`/admin/users/${row.id}`" :class="linkClass">{{ row.name }}</Link></template>
                    <template #cell-roles="{ row }">
                        <span class="flex flex-wrap gap-1.5">
                            <AppBadge v-for="role in row.roles" :key="role" tone="royal">{{ t(`app.roles.${role}`, role) }}</AppBadge>
                        </span>
                    </template>
                    <template #cell-status="{ row }"><StatusBadge :status="row.status" /></template>
                </DataTable>
            </div>

            <div v-if="search.results.roles">
                <h3 class="mb-2 font-semibold text-navy-800">{{ t('app.admin.search_roles') }}</h3>
                <DataTable :columns="[
                        { key: 'name', label: t('app.admin.field_name') },
                        { key: 'slug', label: t('app.admin.slug') },
                        { key: 'users_count', label: t('app.admin.users_count'), align: 'right' },
                    ]" :rows="search.results.roles" :empty-text="t('app.admin.no_results')">
                    <template #cell-name="{ row }"><Link :href="`/admin/roles/${row.id}`" :class="linkClass">{{ row.name }}</Link></template>
                </DataTable>
            </div>

            <div v-if="search.results.settings">
                <h3 class="mb-2 font-semibold text-navy-800">{{ t('app.admin.total_settings') }}</h3>
                <DataTable :columns="[
                        { key: 'key', label: t('app.admin.key') },
                        { key: 'value', label: t('app.admin.value') },
                    ]" :rows="search.results.settings.map((s) => ({ id: s.key, ...s, value: String(s.value ?? '') }))"
                    :empty-text="t('app.admin.no_results')">
                    <template #cell-key="{ row }"><Link href="/admin/settings" :class="linkClass">{{ row.key }}</Link></template>
                </DataTable>
            </div>

            <div v-for="section in [
                    { key: 'countries', title: t('app.admin.search_countries'), href: '/admin/countries', code: 'iso2' },
                    { key: 'currencies', title: t('app.admin.search_currencies'), href: '/admin/currencies', code: 'code' },
                    { key: 'locales', title: t('app.admin.search_languages'), href: '/admin/locales', code: 'code' },
                ]" :key="section.key">
                <div v-if="search.results[section.key]">
                    <h3 class="mb-2 font-semibold text-navy-800">{{ section.title }}</h3>
                    <DataTable :columns="[
                            { key: 'name', label: t('app.admin.field_name') },
                            { key: section.code, label: t('app.admin.field_code') },
                        ]" :rows="search.results[section.key]" :empty-text="t('app.admin.no_results')">
                        <template #cell-name="{ row }"><Link :href="section.href" :class="linkClass">{{ row.name }}</Link></template>
                    </DataTable>
                </div>
            </div>

            <div v-if="search.results.featureFlags">
                <h3 class="mb-2 font-semibold text-navy-800">{{ t('app.admin.search_feature_flags') }}</h3>
                <DataTable :columns="[
                        { key: 'name', label: t('app.admin.field_name') },
                        { key: 'key', label: t('app.admin.flag_key') },
                        { key: 'is_enabled', label: t('app.admin.state') },
                    ]" :rows="search.results.featureFlags" :empty-text="t('app.admin.no_results')">
                    <template #cell-name="{ row }"><Link href="/admin/feature-flags" :class="linkClass">{{ row.name }}</Link></template>
                    <template #cell-is_enabled="{ row }">
                        <AppBadge :tone="row.is_enabled ? 'success' : 'neutral'">
                            {{ row.is_enabled ? t('app.common.enabled') : t('app.common.disabled') }}
                        </AppBadge>
                    </template>
                </DataTable>
            </div>
        </section>

        <section class="mt-8 grid gap-5 sm:grid-cols-2 xl:grid-cols-4" :aria-label="t('app.admin.overview')">
            <StatCard :label="t('app.admin.total_users')" :value="stats.total_users"
                :hint="`${t('app.admin.active_users')}: ${stats.active_users}`" :icon="Users" />
            <StatCard :label="t('app.admin.total_roles')" :value="stats.total_roles" :icon="ShieldCheck" />
            <StatCard :label="t('app.admin.settings_completeness')" :value="`${completeness}%`"
                :hint="t('app.admin.filled_of', { filled: stats.settings_filled, total: stats.settings_total_non_encrypted })"
                :icon="Settings" />
            <StatCard :label="t('app.admin.total_audit')" :value="stats.total_audit_entries" :icon="Activity" />
            <StatCard :label="t('app.admin.feature_flags')" :value="`${stats.feature_flags_enabled}/${stats.feature_flags_total}`" :icon="Flag" />
            <StatCard :label="t('app.admin.countries')" :value="stats.total_countries" />
            <StatCard :label="t('app.admin.currencies')" :value="stats.total_currencies" />
            <StatCard :label="t('app.admin.languages')" :value="stats.total_locales" />
        </section>

        <div class="mt-8 grid gap-6 xl:grid-cols-2">
            <section aria-labelledby="users-by-role-heading">
                <div class="mb-4 flex items-center justify-between">
                    <h2 id="users-by-role-heading" class="font-display text-2xl font-semibold text-navy-900">{{ t('app.admin.users_by_role') }}</h2>
                    <Link v-if="can('users.view')" href="/admin/users" :class="linkClass">{{ t('app.admin.view_all') }}</Link>
                </div>
                <DataTable :columns="[
                        { key: 'role', label: t('app.admin.role') },
                        { key: 'users_count', label: t('app.admin.users'), align: 'right' },
                    ]" :rows="roleRows" :empty-text="t('app.admin.no_results')" />
                <h3 class="mb-3 mt-6 font-display text-xl font-semibold text-navy-900">{{ t('app.admin.users_by_status') }}</h3>
                <DataTable :columns="[
                        { key: 'status', label: t('app.common.status') },
                        { key: 'users_count', label: t('app.admin.users'), align: 'right' },
                    ]" :rows="statusRows" :empty-text="t('app.admin.no_results')">
                    <template #cell-status="{ row }"><StatusBadge :status="row.status" /></template>
                </DataTable>
            </section>

            <div class="space-y-6">
                <section aria-labelledby="recent-users-heading">
                    <h2 id="recent-users-heading" class="mb-4 font-display text-2xl font-semibold text-navy-900">{{ t('app.admin.recent_users') }}</h2>
                    <DataTable :columns="[
                            { key: 'name', label: t('auth.fields.name') },
                            { key: 'email', label: t('app.dashboard.email') },
                            { key: 'status', label: t('app.common.status') },
                        ]" :rows="recentUsers" :empty-text="t('app.admin.no_results')">
                        <template #cell-name="{ row }">
                            <Link v-if="can('users.view')" :href="`/admin/users/${row.id}`" :class="linkClass">{{ row.name }}</Link>
                            <span v-else>{{ row.name }}</span>
                        </template>
                        <template #cell-status="{ row }"><StatusBadge :status="row.status" /></template>
                    </DataTable>
                </section>

                <section aria-labelledby="flags-heading">
                    <div class="mb-4 flex items-center justify-between">
                        <h2 id="flags-heading" class="font-display text-2xl font-semibold text-navy-900">{{ t('app.admin.feature_flags_state') }}</h2>
                        <Link v-if="can('feature-flags.view')" href="/admin/feature-flags" :class="linkClass">{{ t('app.admin.view_all') }}</Link>
                    </div>
                    <DataTable :columns="[
                            { key: 'name', label: t('app.admin.field_name') },
                            { key: 'rollout', label: t('app.admin.rollout'), align: 'right' },
                            { key: 'is_enabled', label: t('app.admin.state') },
                        ]" :rows="flagRows" :empty-text="t('app.admin.no_results')">
                        <template #cell-is_enabled="{ row }">
                            <AppBadge :tone="row.is_enabled ? 'success' : 'neutral'">
                                {{ row.is_enabled ? t('app.common.enabled') : t('app.common.disabled') }}
                            </AppBadge>
                        </template>
                    </DataTable>
                </section>

                <section aria-labelledby="recent-activity-heading">
                    <div class="mb-4 flex items-center justify-between">
                        <h2 id="recent-activity-heading" class="font-display text-2xl font-semibold text-navy-900">{{ t('app.admin.recent_activity') }}</h2>
                        <Link v-if="can('audit-logs.view')" href="/admin/audit-logs" :class="linkClass">{{ t('app.admin.view_all') }}</Link>
                    </div>
                    <DataTable :columns="[
                            { key: 'action', label: t('app.admin.action') },
                            { key: 'actor', label: t('app.admin.actor') },
                            { key: 'when', label: t('app.admin.when'), align: 'right' },
                        ]" :rows="auditRows" :empty-text="t('app.admin.no_activity')">
                        <template #cell-action="{ row }">
                            <Link v-if="can('audit-logs.view')" :href="`/admin/audit-logs/${row.id}`" :class="linkClass">{{ row.action }}</Link>
                            <span v-else>{{ row.action }}</span>
                        </template>
                    </DataTable>
                </section>
            </div>
        </div>
    </AdminLayout>
</template>
