<script setup>
import { reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Users } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { formatDateTime, inputClass } from '@/composables/forms';

defineProps({
    providers: { type: Array, default: () => [] },
    pagination: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const reasons = reactive({});
const actions = ['start_review', 'approve', 'needs_correction', 'reject', 'suspend', 'reactivate'];
const statuses = ['draft', 'submitted', 'under_review', 'needs_correction', 'approved', 'rejected', 'suspended'];
function review(provider, action) {
    router.post(`/admin/puja/providers/${provider.id}/review`, { action, reason: reasons[provider.id] || null }, { preserveScroll: true });
}
function filter(status) { router.get('/admin/puja/providers', status ? { status } : {}, { preserveState: true }); }
</script>

<template>
    <AdminLayout active="puja-providers">
        <Head :title="t('app.puja.admin.providers')" />
        <PageHeader :title="t('app.puja.admin.providers')" :subtitle="t('app.puja.admin.subtitle')">
            <template #actions>
                <Link href="/admin/puja" class="inline-flex min-h-11 items-center rounded-control border border-navy-200 px-4 font-semibold text-navy-900">{{ t('app.puja.admin.bookings') }}</Link>
                <Link href="/admin/puja/catalog" class="inline-flex min-h-11 items-center rounded-control border border-navy-200 px-4 font-semibold text-navy-900">{{ t('app.puja.admin.catalog') }}</Link>
            </template>
        </PageHeader>
        <div class="mt-6 flex flex-wrap gap-2">
            <button type="button" class="rounded-control border border-navy-200 px-3 py-2 text-sm font-medium" @click="filter('')">{{ t('app.common.all') }}</button>
            <button v-for="status in statuses" :key="status" type="button" class="rounded-control border border-navy-200 px-3 py-2 text-sm font-medium" @click="filter(status)">{{ t(`app.puja.provider.status.${status}`) }}</button>
        </div>
        <EmptyState v-if="providers.length === 0" class="mt-6" :icon="Users" :title="t('app.puja.admin.no_providers')" />
        <div v-else class="mt-6 space-y-4">
            <AppCard v-for="provider in providers" :key="provider.id">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="font-display text-lg font-semibold text-navy-900">{{ provider.display_name }}</p>
                        <p class="text-sm text-navy-600">{{ provider.user?.name }} · {{ provider.user?.email }}</p>
                        <p v-if="provider.bio" class="mt-1 text-sm text-navy-700">{{ provider.bio }}</p>
                        <p class="mt-1 text-sm text-navy-600">
                            {{ provider.languages.join(', ') }} · {{ provider.service_areas.join(', ') }} · {{ provider.modes.join(', ') }}
                        </p>
                        <p class="text-sm text-navy-600">{{ provider.payout_method }} · {{ provider.payout_details_masked }}</p>
                        <p v-if="provider.submitted_at" class="text-sm text-navy-500">{{ formatDateTime(provider.submitted_at, locale) }}</p>
                    </div>
                    <AppBadge tone="royal">{{ t(`app.puja.provider.status.${provider.status}`) }}</AppBadge>
                </div>
                <div v-if="provider.documents.length" class="mt-3 text-sm">
                    <span class="font-medium text-navy-800">{{ t('app.puja.admin.documents') }}:</span>
                    <a v-for="doc in provider.documents" :key="doc.id" :href="`/e-puja/provider/apply/documents/${doc.id}/download`" class="ml-2 font-semibold text-royal-700 underline">{{ doc.type }} · {{ doc.original_name }}</a>
                </div>
                <div class="mt-4 flex flex-wrap items-end gap-2 border-t border-navy-100 pt-4">
                    <input v-model="reasons[provider.id]" :placeholder="t('app.puja.admin.reason')" :class="[inputClass, 'max-w-72']" />
                    <button v-for="action in actions" :key="action" type="button" class="min-h-11 rounded-control border border-navy-200 px-3 text-sm font-semibold text-navy-900 hover:bg-ivory-100" @click="review(provider, action)">
                        {{ t(`app.puja.admin.action_${action}`) }}
                    </button>
                </div>
            </AppCard>
        </div>
        <nav v-if="pagination.last_page > 1" class="mt-6 flex items-center justify-between text-sm">
            <Link v-if="pagination.current_page > 1" :href="`/admin/puja/providers?page=${pagination.current_page - 1}`" class="font-semibold text-royal-700">{{ t('app.common.previous') }}</Link><span v-else />
            <span class="text-navy-500">{{ pagination.current_page }} / {{ pagination.last_page }}</span>
            <Link v-if="pagination.current_page < pagination.last_page" :href="`/admin/puja/providers?page=${pagination.current_page + 1}`" class="font-semibold text-royal-700">{{ t('app.common.next') }}</Link><span v-else />
        </nav>
    </AdminLayout>
</template>
