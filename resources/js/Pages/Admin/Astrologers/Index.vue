<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import FormField from '@/Components/ui/FormField.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    astrologers: { type: Array, required: true },
    pagination: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    counts: { type: Object, default: () => ({}) },
});
const { t } = useI18n();
const form = ref({ status: '', q: '', ...props.filters });
function apply() {
    router.get('/admin/astrologers', Object.fromEntries(Object.entries(form.value).filter(([, v]) => v !== '')),
        { preserveState: true, preserveScroll: true });
}
const tone = (s) => ({ approved: 'success', pending: 'warning', rejected: 'danger', suspended: 'danger', corrections_requested: 'warning', draft: 'neutral' }[s] ?? 'neutral');
</script>

<template>
    <AdminLayout active="astrologers">
        <Head :title="t('app.astrologer.admin_astrologers')" />
        <PageHeader :title="t('app.astrologer.admin_astrologers')"
            :subtitle="`${t('app.astrologer.pending_applications')}: ${counts.pending ?? 0}`" />
        <form class="mt-6 grid gap-3 rounded-card bg-white p-4 shadow-card ring-1 ring-navy-100 sm:grid-cols-3" @submit.prevent="apply">
            <FormField id="q" :label="t('app.astrologer.search')">
                <input id="q" v-model="form.q" type="search" :class="inputClass" />
            </FormField>
            <FormField id="status" :label="t('app.common.status')">
                <select id="status" v-model="form.status" :class="inputClass">
                    <option value="">{{ t('app.astrologer.all_statuses') }}</option>
                    <option v-for="s in ['draft','pending','corrections_requested','approved','rejected','suspended']" :key="s" :value="s">
                        {{ t(`app.astrologer.status_${s}`) }}
                    </option>
                </select>
            </FormField>
            <div class="self-end"><AppButton type="submit">{{ t('app.astrologer.apply_filters') }}</AppButton></div>
        </form>

        <AppCard class="mt-6 overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead>
                    <tr class="border-b border-navy-100 text-navy-500">
                        <th class="py-2 pr-3">{{ t('app.astrologer.display_name') }}</th>
                        <th class="py-2 pr-3">{{ t('app.dashboard.email') }}</th>
                        <th class="py-2 pr-3">{{ t('app.common.status') }}</th>
                        <th class="py-2 pr-3">{{ t('app.astrologer.completion') }}</th>
                        <th class="py-2">{{ t('app.common.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="a in astrologers" :key="a.id" class="border-b border-navy-50">
                        <td class="py-3 pr-3 font-semibold text-navy-900">{{ a.display_name }}</td>
                        <td class="py-3 pr-3 text-navy-600">{{ a.email }}</td>
                        <td class="py-3 pr-3"><AppBadge :tone="tone(a.status)">{{ t(`app.astrologer.status_${a.status}`) }}</AppBadge></td>
                        <td class="py-3 pr-3">{{ a.profile_completion }}%</td>
                        <td class="py-3">
                            <Link :href="`/admin/astrologers/${a.id}`" class="font-semibold text-royal-800 hover:underline">
                                {{ t('app.astrologer.view_application') }}
                            </Link>
                        </td>
                    </tr>
                </tbody>
            </table>
        </AppCard>
        <div class="mt-6">
            <Pagination :links="pagination.links" :previous-label="t('app.common.previous')" :next-label="t('app.common.next')" :nav-label="t('app.common.pagination')" />
        </div>
    </AdminLayout>
</template>
