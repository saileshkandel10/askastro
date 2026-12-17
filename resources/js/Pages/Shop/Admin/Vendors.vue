<script setup>
import { Head, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    vendors: { type: Array, default: () => [] },
    pagination: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
});
const { t } = useI18n();
const reasons = reactive({});
const statuses = ['draft', 'submitted', 'under_review', 'needs_correction', 'approved', 'rejected', 'suspended'];

function review(vendor, action) {
    router.post(`/admin/shop/vendors/${vendor.id}/review`, { action, reason: reasons[vendor.id] || null }, { preserveScroll: true });
}
function setCommission(vendor, event) {
    router.put(`/admin/shop/vendors/${vendor.id}/commission`, {
        commission_percent_bps: event.target.value === '' ? null : Number(event.target.value),
    }, { preserveScroll: true });
}
function filterStatus(event) {
    router.get('/admin/shop/vendors', event.target.value ? { status: event.target.value } : {}, { preserveState: true, replace: true });
}
</script>

<template>
    <AdminLayout active="shop-vendors">
        <Head :title="t('app.shop.admin.vendors')" />
        <PageHeader :title="t('app.shop.admin.vendors')" />
        <select :value="filters.status || ''" :class="[inputClass, 'mt-5 max-w-xs']" @change="filterStatus">
            <option value="">{{ t('app.shop.sort_default') }}</option>
            <option v-for="s in statuses" :key="s" :value="s">{{ t(`app.shop.status.${s}`) }}</option>
        </select>
        <div class="mt-6 space-y-3">
            <AppCard v-for="vendor in vendors" :key="vendor.id">
                <div class="flex flex-wrap items-center gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-navy-900">{{ vendor.shop_name || vendor.user?.name }}</p>
                        <p class="text-xs text-navy-500">{{ vendor.user?.email }} · {{ vendor.contact_phone }} · {{ vendor.municipality }}, {{ vendor.district }}, {{ vendor.province }}</p>
                        <p v-if="vendor.payout_details_masked" class="text-xs text-navy-500">{{ vendor.payout_method }} · {{ vendor.payout_details_masked }}</p>
                        <p v-if="vendor.review_reason" class="text-xs text-danger-700">{{ vendor.review_reason }}</p>
                    </div>
                    <AppBadge tone="gold">{{ t(`app.shop.status.${vendor.status}`) }}</AppBadge>
                </div>
                <ul v-if="vendor.documents?.length" class="mt-3 flex flex-wrap gap-2 text-sm">
                    <li v-for="doc in vendor.documents" :key="doc.id">
                        <a :href="`/shop/vendor/apply/documents/${doc.id}/download`" class="rounded-control border border-navy-200 px-3 py-1.5 text-royal-800 underline">
                            {{ doc.type }}: {{ doc.original_name || doc.id }}
                        </a>
                    </li>
                </ul>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <input v-model="reasons[vendor.id]" :class="[inputClass, 'max-w-sm']" :placeholder="t('app.shop.admin.reason')" />
                    <button v-if="vendor.status === 'submitted'" type="button" @click="review(vendor, 'start_review')" class="min-h-11 rounded-control border border-navy-200 px-4 font-medium">{{ t('app.shop.admin.start_review') }}</button>
                    <button v-if="['submitted', 'under_review'].includes(vendor.status)" type="button" @click="review(vendor, 'approve')" class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50">{{ t('app.shop.admin.approve') }}</button>
                    <button v-if="['submitted', 'under_review'].includes(vendor.status)" type="button" @click="review(vendor, 'needs_correction')" class="min-h-11 rounded-control border border-gold-500 px-4 font-medium">{{ t('app.shop.admin.needs_correction') }}</button>
                    <button v-if="['submitted', 'under_review'].includes(vendor.status)" type="button" @click="review(vendor, 'reject')" class="min-h-11 rounded-control border border-danger-300 px-4 font-medium text-danger-700">{{ t('app.shop.admin.reject') }}</button>
                    <button v-if="vendor.status === 'approved'" type="button" @click="review(vendor, 'suspend')" class="min-h-11 rounded-control border border-danger-300 px-4 font-medium text-danger-700">{{ t('app.shop.admin.suspend') }}</button>
                    <button v-if="vendor.status === 'suspended'" type="button" @click="review(vendor, 'reactivate')" class="min-h-11 rounded-control bg-navy-900 px-4 font-semibold text-ivory-50">{{ t('app.shop.admin.reactivate') }}</button>
                    <input type="number" min="0" max="10000" :value="vendor.commission_percent_bps ?? ''"
                        class="min-h-11 w-40 rounded-control border border-navy-200 px-2" :placeholder="t('app.shop.admin.commission_bps')"
                        @change="setCommission(vendor, $event)" />
                </div>
            </AppCard>
        </div>
    </AdminLayout>
</template>
